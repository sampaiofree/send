<?php

namespace App\Actions\Proposals;

use App\Enums\FilePurpose;
use App\Models\Proposal;
use App\Models\ProposalDecision;
use App\Models\ProposalRevision;
use App\Models\StoredFile;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Files\PrivateFileContents;
use App\Services\Files\PrivateFiles;
use App\Services\Proposals\ProposalSnapshot;
use App\Services\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final readonly class RecordProposalDecision
{
    public const METHODS = ['email' => 'E-mail', 'purchase_order' => 'Pedido do cliente', 'written' => 'Autorização escrita', 'phone' => 'Telefone', 'other' => 'Outro'];

    public function __construct(private AuthorizationTransaction $transaction, private TenantContext $context, private ActivityRecorder $audit, private PrivateFiles $files, private PrivateFileContents $contents, private CreateWorkOrderFromProposal $conversion) {}

    public function execute(User $actor, Proposal $record, int $revisionId, string $expectedHash, array $input, ?UploadedFile $evidence = null): ProposalDecision
    {
        Gate::forUser($actor)->authorize('recordDecision', $record);
        $data = Validator::make($input, [
            'tenant_id' => 'missing', 'customer_id' => 'missing', 'proposal_id' => 'missing', 'evidence_file_id' => 'missing',
            'decision' => 'required|in:approved,rejected',
            'decided_at' => 'required|date_format:Y-m-d H:i:s',
            'method' => ['required', Rule::in(array_keys(self::METHODS))],
            'authorized_by_name' => 'required|string|max:255',
            'reference' => [$evidence ? 'nullable' : 'required', 'string', 'max:255'],
            'notes' => 'nullable|string|max:10000',
        ])->validate();
        $occurred = CarbonImmutable::createFromFormat('Y-m-d H:i:s', $data['decided_at'], $this->context->tenant()->timezone);
        if (! $occurred || $occurred->isFuture() || $occurred->format('Y-m-d H:i:s') !== $data['decided_at'] || $occurred->utc()->year < 1000) {
            $this->invalid('decided_at', 'Informe a data e a hora em que o cliente respondeu.');
        }
        $data['decided_at'] = $occurred->utc();
        $revision = ProposalRevision::query()->where('proposal_id', $record->id)->with(['decision.evidence', 'pdfFile', 'proposal'])->findOrFail($revisionId);
        Gate::forUser($actor)->authorize('recordDecision', $revision->proposal);
        $this->assertContent($revision, $expectedHash);
        if ($revision->decision) {
            return $this->existing($revision->decision, $data, $evidence);
        }
        // Avoid staging evidence for a blocked acceptance. The transaction rechecks under the proposal lock.
        if ($evidence) {
            $this->assertEligible($revision->proposal, $revision, $data);
        }
        $file = $revision->pdfFile;
        $this->contents->read($file->tenant_id, $file->identifier, $file->disk, $file->storage_key, $file->size_bytes, $file->sha256);

        try {
            if ($evidence) {
                $decision = null;
                $this->files->recordProposalDecisionEvidence($actor, $revision, $evidence, function (ProposalRevision $locked, StoredFile $stored) use ($actor, $record, $expectedHash, $data, &$decision) {
                    $decision = $this->record($actor, $record, $locked->id, $expectedHash, $data, $stored);
                });

                return $decision;
            }

            return $this->transaction->run(fn () => $this->record($actor, $record, $revisionId, $expectedHash, $data));
        } catch (ValidationException $failure) {
            $existing = ProposalDecision::query()->where('proposal_id', $record->id)->where('proposal_revision_id', $revisionId)->with('evidence')->first();
            if ($existing && $existing->content_hash === $expectedHash) {
                return $this->existing($existing, $data, $evidence);
            }
            throw $failure;
        }
    }

    private function record(User $actor, Proposal $record, int $revisionId, string $expectedHash, array $data, ?StoredFile $evidence = null): ProposalDecision
    {
        $proposal = Proposal::query()->lockForUpdate()->findOrFail($record->id);
        Gate::forUser($actor)->authorize('recordDecision', $proposal);
        $revision = $proposal->revisions()->with('pdfFile')->lockForUpdate()->findOrFail($revisionId);
        $this->assertContent($revision, $expectedHash);
        $this->assertEligible($proposal, $revision, $data);
        $decision = ProposalDecision::query()->create($data + [
            'customer_id' => $proposal->customer_id, 'proposal_id' => $proposal->id, 'proposal_revision_id' => $revision->id,
            'recorded_by_membership_id' => $this->context->membership()->id, 'content_hash' => $revision->content_hash,
            'pdf_sha256' => $revision->pdfFile->sha256, 'evidence_file_id' => $evidence?->id,
        ]);
        throw_unless(ProposalRevision::query()->recordDecision($decision) === 1, AuthorizationException::class);
        if ($decision->decision === 'approved') {
            $this->conversion->execute($actor, $decision);
        }
        $this->audit->current($actor, 'proposal.decision_recorded', 'proposal', $proposal->id, ['status' => 'awaiting_approval'],
            ['revision_id' => $revision->id, 'decision_id' => $decision->id, 'decision' => $decision->decision, 'content_hash' => $decision->content_hash, 'pdf_sha256' => $decision->pdf_sha256], customerId: $proposal->customer_id);

        return $decision;
    }

    private function assertEligible(Proposal $proposal, ProposalRevision $revision, array $data): void
    {
        if ($revision->status !== 'awaiting_approval' || $proposal->current_revision_id !== $revision->id) {
            $this->invalid('decision', 'Registre a resposta do cliente sobre a revisão comercial vigente que aguarda aprovação.');
        }
        if ($data['decided_at']->format('Y-m-d H:i:s') < $revision->formalized_at->format('Y-m-d H:i:s')) {
            $this->invalid('decided_at', 'A resposta precisa ocorrer após a emissão da revisão informada.');
        }
        if ($data['decision'] === 'approved') {
            $timezone = $this->context->tenant()->timezone;
            if ($data['decided_at']->setTimezone($timezone)->toDateString() > $revision->valid_until->toDateString() || now($timezone)->toDateString() > $revision->valid_until->toDateString()) {
                $this->invalid('decided_at', 'A validade da proposta terminou. Emita uma nova revisão antes de registrar o aceite.');
            }
            if ($proposal->draftBlocksApproval()) {
                $this->invalid('decision', Proposal::DRAFT_APPROVAL_BLOCKER);
            }
        }
    }

    private function assertContent(ProposalRevision $revision, string $expectedHash): void
    {
        $file = $revision->pdfFile;
        if (! $revision->content_hash || ! hash_equals($revision->content_hash, $expectedHash)
            || ! $revision->snapshot || ! hash_equals($revision->content_hash, ProposalSnapshot::hash($revision->snapshot))
            || ! $file || $file->purpose !== FilePurpose::ProposalPdf || $file->status !== 'ready' || $file->customer_id !== $revision->customer_id) {
            $this->invalid('decision', 'Confira o conteúdo e o PDF exatos da revisão emitida.');
        }
    }

    private function existing(ProposalDecision $existing, array $data, ?UploadedFile $evidence): ProposalDecision
    {
        if ($existing->decision !== $data['decision'] || $existing->decided_at->format('Y-m-d H:i:s') !== $data['decided_at']->format('Y-m-d H:i:s')
            || $existing->method !== $data['method'] || $existing->authorized_by_name !== $data['authorized_by_name']
            || $existing->reference !== ($data['reference'] ?? null) || $existing->notes !== ($data['notes'] ?? null)
            || $existing->evidence?->sha256 !== ($evidence ? hash('sha256', $evidence->get()) : null)) {
            $this->invalid('decision', 'Esta revisão já possui uma resposta registrada. Consulte o histórico comercial.');
        }

        return $existing;
    }

    private function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
