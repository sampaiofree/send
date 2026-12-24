<?php

namespace App\Actions\Proposals;

use App\Models\Proposal;
use App\Models\ProposalItem;
use App\Models\ProposalRevision;
use App\Models\StoredFile;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Documents\PdfRenderer;
use App\Services\Files\PrivateFiles;
use App\Services\Numbering\DocumentNumberAllocator;
use App\Services\Proposals\ProposalSnapshot;
use App\Services\Tenancy\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final readonly class IssueProposalRevision
{
    public function __construct(
        private AuthorizationTransaction $transaction,
        private TenantContext $context,
        private ActivityRecorder $audit,
        private ResolveProposalDraft $resolver,
        private ProposalSnapshot $snapshots,
        private DocumentNumberAllocator $allocator,
        private PdfRenderer $renderer,
        private PrivateFiles $files,
    ) {}

    public function execute(User $actor, Proposal $record, int $revisionId, string $fingerprint): ProposalRevision
    {
        [$revision, $number, $snapshot] = $this->transaction->run(function () use ($actor, $record, $revisionId, $fingerprint) {
            $proposal = Proposal::query()->lockForUpdate()->findOrFail($record->id);
            Gate::forUser($actor)->authorize('issue', $proposal);
            $revision = $proposal->revisions()->lockForUpdate()->findOrFail($revisionId);
            $revision->setRelation('proposal', $proposal);
            $this->assertFingerprint($revision, $fingerprint);
            if ($revision->status !== 'draft') {
                return [$revision, null, null];
            }
            $this->assertReady($proposal, $revision);
            $number = $this->allocator->reserveForProposal($actor, $proposal);

            return [$revision, $number, $this->snapshots->capture($revision, $number)];
        });

        if ($snapshot === null) {
            return $revision;
        }
        $hash = ProposalSnapshot::hash($snapshot);
        // Rendering and writing bytes are outside the tenant/order lock.
        $bytes = $this->renderer->renderProposal($snapshot, false);
        try {
            $this->files->storeProposalPdf($actor, $revision, $bytes, function (ProposalRevision $locked, StoredFile $file) use ($actor, $number, $snapshot, $hash, $fingerprint) {
                $proposal = $locked->proposal;
                $this->assertFingerprint($locked, $fingerprint);
                $this->assertReady($proposal, $locked);
                $actual = $this->snapshots->capture($locked, $number);
                if (! hash_equals($hash, ProposalSnapshot::hash($actual))) {
                    $this->invalid('revision', 'Os dados da proposta ou do cadastro mudaram durante a geração. Confira e tente novamente.');
                }
                foreach ($snapshot['items'] as $item) {
                    throw_unless(ProposalItem::query()->whereKey($item['id'])->freezeItem($locked, $item) === 1, AuthorizationException::class);
                }
                $assigned = $this->allocator->assignToProposal($actor, $proposal, $number);
                throw_unless(ProposalRevision::query()->whereKey($locked->id)->formalize($file, $snapshot, $hash, $this->context->membership()->id) === 1, AuthorizationException::class);
                $locked->refresh();
                throw_unless(Proposal::query()->whereKey($proposal->id)->adoptRevision($locked, $assigned, $proposal->current_revision_id) === 1, AuthorizationException::class);
                if ($proposal->current_revision_id) {
                    app(ShareProposal::class)->supersede($actor, $proposal);
                }
                $this->audit->current($actor, 'proposal.revision_formalized', 'proposal', $proposal->id, ['current_revision_id' => $proposal->current_revision_id], [
                    'revision_id' => $locked->id, 'revision_no' => $locked->revision_no, 'number' => $assigned->display_number,
                    'content_hash' => $hash, 'pdf_file_id' => $file->id, 'pdf_sha256' => $file->sha256,
                ], customerId: $proposal->customer_id);
            });
        } catch (ValidationException $failure) {
            // A concurrent retry may have committed the exact same revision first.
            $issued = ProposalRevision::query()->where('proposal_id', $record->id)->findOrFail($revisionId);
            if ($issued->status !== 'draft' && $issued->content_hash === $hash && $issued->fingerprint() === $fingerprint) {
                Gate::forUser($actor)->authorize('view', $issued->proposal);

                return $issued;
            }
            throw $failure;
        }

        return $revision->refresh();
    }

    public function preview(User $actor, Proposal $record, int $revisionId): string
    {
        $snapshot = $this->transaction->run(function () use ($actor, $record, $revisionId) {
            $proposal = Proposal::query()->lockForUpdate()->findOrFail($record->id);
            Gate::forUser($actor)->authorize('view', $proposal);
            $revision = $proposal->revisions()->where('status', 'draft')->lockForUpdate()->findOrFail($revisionId);
            $this->assertReviewed($revision);

            return $this->snapshots->capture($revision, $proposal->number);
        });

        return $this->renderer->renderProposal($snapshot, true);
    }

    private function assertReviewed(ProposalRevision $revision): void
    {
        if ($warning = $revision->reviewWarning()) {
            $this->invalid('revision', $warning);
        }
    }

    private function assertFingerprint(ProposalRevision $revision, string $fingerprint): void
    {
        $revision->setRelation('items', $revision->items()->lockForUpdate()->get());
        if (! hash_equals($revision->fingerprint(), $fingerprint)) {
            $this->invalid('revision', 'O rascunho mudou. Reabra a proposta para conferir a versão atual.');
        }
    }

    private function assertReady(Proposal $proposal, ProposalRevision $revision): void
    {
        if ($revision->status !== 'draft' || $revision->base_revision_id !== $proposal->current_revision_id) {
            $this->invalid('revision', 'Esta revisão já foi emitida ou não pertence mais ao planejamento comercial vigente.');
        }
        $this->assertReviewed($revision);
        $data = $revision->formData();
        self::termsValidator($data)->validate();
        $plan = $this->resolver->execute(['customer_id' => $proposal->customer_id] + $data, confirmedItems: $data['items']);
        foreach (['subtotal', 'discount_total', 'grand_total'] as $field) {
            if ($plan['revision'][$field] !== $revision->$field) {
                $this->invalid('revision', 'Confira e salve novamente os valores da proposta.');
            }
        }
    }

    public static function termsValidator(array $data): \Illuminate\Contracts\Validation\Validator
    {
        $today = now(app(TenantContext::class)->tenant()->timezone)->toDateString();

        return Validator::make($data, [
            'issue_date' => 'required|date_format:Y-m-d|before_or_equal:'.$today,
            'valid_until' => 'required|date_format:Y-m-d|after_or_equal:'.$today,
            'technical_scope' => 'required|string',
            'general_conditions' => 'required|string',
            'payment_terms' => 'required|string',
            'delivery_terms' => 'required|string',
        ], [
            'issue_date.required' => 'Informe a data da proposta.', 'issue_date.before_or_equal' => 'A data da proposta não pode ser futura.',
            'valid_until.required' => 'Preencha “Válida até” para gerar a proposta.', 'valid_until.after_or_equal' => 'A validade precisa estar vigente na emissão.',
            'technical_scope.required' => 'Informe as condições técnicas para realização dos serviços.',
            'general_conditions.required' => 'Informe as condições gerais.',
            'payment_terms.required' => 'Informe as condições de pagamento.',
            'delivery_terms.required' => 'Informe o prazo de execução ou entrega.',
        ]);
    }

    private function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
