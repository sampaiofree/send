<?php

namespace App\Services\Numbering;

use App\Actions\Numbering\ConfigureDocumentNumbering;
use App\Enums\DocumentNumberSource;
use App\Enums\DocumentNumberState;
use App\Enums\DocumentType;
use App\Enums\IssuanceScope;
use App\Enums\TechnicalClassification;
use App\Enums\WorkOrderStatus;
use App\Models\Certificate;
use App\Models\DocumentNumber;
use App\Models\DocumentSequence;
use App\Models\OperationalAuthorization;
use App\Models\Proposal;
use App\Models\ServiceCase;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Tenancy\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class DocumentNumberAllocator
{
    public function __construct(
        private AuthorizationTransaction $transaction,
        private SequenceCounters $counters,
        private ArchiveNumbers $archive,
        private NumberConflicts $conflicts,
        private TenantContext $context,
        private ActivityRecorder $audit,
        private ConfigureDocumentNumbering $configure,
    ) {}

    public function reserveForIssuance(User $actor, DocumentType $type, string $requestKey, ?TechnicalClassification $classification = null): DocumentNumber
    {
        return $this->transaction->run(function () use ($actor, $type, $requestKey, $classification) {
            Gate::forUser($actor)->authorize('viewAny', DocumentSequence::class);
            $this->validateKey($requestKey);
            if (($type === DocumentType::Certificate) !== ($classification !== null)) {
                throw ValidationException::withMessages(['classification' => 'Informe a classificação técnica confirmada apenas para certificados.']);
            }

            // A retry belongs to its original configuration even after a change of mode.
            $existing = DocumentNumber::query()->where('request_key', $requestKey)->lockForUpdate()->first();
            if ($existing) {
                Gate::forUser($actor)->authorize('update', $existing->sequence);
                if ($existing->document_type !== $type || $existing->source !== DocumentNumberSource::Generated
                    || ! isset($existing->format_snapshot['issuance_scope'])
                    || $existing->format_snapshot['classification'] !== $classification?->value) {
                    throw ValidationException::withMessages(['request_key' => 'A solicitação já foi usada em outro contexto de emissão.']);
                }

                return $existing;
            }

            // Materialize a fresh tenant's default only on the first actual reservation.
            // Never infer a route from existing, possibly historical, independent sequences.
            $sequences = DocumentSequence::query()->where('document_type', $type);
            if (isset(NumberingDefaults::TYPES[$type->value]) && ! (clone $sequences)->lockForUpdate()->first()) {
                $this->configure->execute($actor, $type, ['default' => NumberingDefaults::format($type)]);
            }
            $sequence = $this->configuredSequence($type, $classification);
            Gate::forUser($actor)->authorize('update', $sequence);

            return $this->generate($actor, $sequence, $requestKey, [
                'issuance_scope' => $sequence->issuance_scope->value,
                'classification' => $classification?->value,
            ]);
        });
    }

    public function assignToCertificate(User $actor, Certificate $record): DocumentNumber
    {
        throw_unless(DB::transactionLevel() > 0, AuthorizationException::class);
        $certificate = Certificate::query()->lockForUpdate()->findOrFail($record->id);
        Gate::forUser($actor)->authorize('submit', $certificate);
        $revision = $certificate->draft()->firstOrFail();
        throw_unless($certificate->item->classification === $revision->classification, AuthorizationException::class);
        $classification = TechnicalClassification::from($revision->classification);
        $documentType = DocumentType::from($certificate->document_kind);
        $key = "certificate.{$certificate->id}.issuance";
        if ($certificate->document_number_id) {
            $number = $certificate->number;
            throw_unless($number->request_key === $key && $number->document_type === $documentType
                && $number->state === DocumentNumberState::Assigned && ($number->format_snapshot['certificate_id'] ?? null) === $certificate->id
                && ($number->format_snapshot['classification'] ?? null) === $classification->value, AuthorizationException::class);

            return $number;
        }
        if (DocumentNumber::query()->where('request_key', $key)->lockForUpdate()->exists()) {
            throw ValidationException::withMessages(['sequence' => 'A numeração deste certificado já está vinculada. Confira o histórico.']);
        }
        $sequence = $this->configuredSequence($documentType, $documentType === DocumentType::Certificate ? $classification : null);
        $number = $this->generate($actor, $sequence, $key, ['issuance_scope' => $sequence->issuance_scope->value, 'classification' => $classification->value, 'certificate_id' => $certificate->id]);
        $number = $this->applyTransition($actor, $number, DocumentNumberState::Assigned, $documentType);
        throw_unless(Certificate::query()->whereKey($certificate->id)->attachNumber($number->id) === 1, AuthorizationException::class);

        return $number;
    }

    private function configuredSequence(DocumentType $type, ?TechnicalClassification $classification): DocumentSequence
    {
        $configured = DocumentSequence::query()->where('document_type', $type)->whereNotNull('issuance_scope')
            ->where('issuance_paused', false)->lockForUpdate()->get()->keyBy(fn ($sequence) => $sequence->issuance_scope->value);
        $shared = $configured->get(IssuanceScope::Shared->value);
        $sequence = match (true) {
            $configured->count() === 1 && $shared !== null => $shared,
            $configured->count() === 2 && ! $shared && $classification !== null => $configured->get($classification->value),
            default => null,
        };
        if (! $sequence) {
            throw ValidationException::withMessages(['sequence' => 'Confirme a configuração da sequência de numeração antes da emissão.']);
        }

        return $sequence;
    }

    public function reserveForProposal(User $actor, Proposal $record): DocumentNumber
    {
        throw_unless(DB::transactionLevel() > 0, AuthorizationException::class);
        $proposal = Proposal::query()->lockForUpdate()->findOrFail($record->id);
        Gate::forUser($actor)->authorize('issue', $proposal);
        if ($proposal->document_number_id) {
            $number = $proposal->number;
            $this->assertProposalNumber($proposal, $number);
            throw_unless($number->state === DocumentNumberState::Assigned, AuthorizationException::class);

            return $number;
        }

        $key = "proposal.{$proposal->id}.issuance";
        while ($existing = DocumentNumber::query()->where('request_key', $key)->lockForUpdate()->first()) {
            $this->assertProposalNumber($proposal, $existing);
            if ($existing->state === DocumentNumberState::Reserved) {
                return $existing;
            }
            throw_unless($existing->state === DocumentNumberState::Abandoned, AuthorizationException::class);
            $key = "proposal.{$proposal->id}.issuance.after.{$existing->id}";
        }
        $sequence = $this->sharedOrDefaultSequence($actor, DocumentType::Proposal);

        return $this->document($actor, $sequence, $key, 'proposal_id', $proposal->id);
    }

    public function assignToProposal(User $actor, Proposal $record, DocumentNumber $reserved): DocumentNumber
    {
        throw_unless(DB::transactionLevel() > 0, AuthorizationException::class);
        $proposal = Proposal::query()->lockForUpdate()->findOrFail($record->id);
        Gate::forUser($actor)->authorize('issue', $proposal);
        $number = DocumentNumber::query()->lockForUpdate()->findOrFail($reserved->id);
        $this->assertProposalNumber($proposal, $number);
        throw_unless(! $proposal->document_number_id || $proposal->document_number_id === $number->id, AuthorizationException::class);

        return $this->applyTransition($actor, $number, DocumentNumberState::Assigned, DocumentType::Proposal);
    }

    private function document(User $actor, DocumentSequence $sequence, string $key, string $field, int $id): DocumentNumber
    {
        $meta = ['issuance_scope' => IssuanceScope::Shared->value, 'classification' => null, $field => $id];
        if (! ServiceCase::enabled()) {
            return $this->generate($actor, $sequence, $key, $meta);
        }
        $case = ServiceCase::query()->where($field, $id)->lockForUpdate()->firstOrFail();
        if (! $sequence->active || DocumentNumber::query()->where('document_type', $sequence->document_type)->where('normalized_number', $case->normalized_number)->exists()) {
            throw ValidationException::withMessages(['sequence' => 'Confira a série e a identificação do atendimento.']);
        }
        $timezone = $this->counters->timezone();

        return $this->persist($actor, $sequence, $this->counters->year(), null, $case->display_number, DocumentNumberSource::Inherited, $key, $timezone, $meta + ['service_case_id' => $case->id]);
    }

    private function assertProposalNumber(Proposal $proposal, DocumentNumber $number): void
    {
        throw_unless($number->document_type === DocumentType::Proposal && ($number->source === DocumentNumberSource::Generated ||
            ($number->source === DocumentNumberSource::Inherited && ServiceCase::query()->whereKey($number->format_snapshot['service_case_id'])->where('proposal_id', $proposal->id)->where('normalized_number', $number->normalized_number)->exists()))
            && ($number->format_snapshot['proposal_id'] ?? null) === $proposal->id
            && $number->tenant_id === $proposal->tenant_id, AuthorizationException::class);
    }

    private function sharedOrDefaultSequence(User $actor, DocumentType $type): DocumentSequence
    {
        $routes = DocumentSequence::query()->where('document_type', $type)->lockForUpdate()->get();
        if ($routes->isEmpty()) {
            $sequence = new DocumentSequence(NumberingDefaults::format($type) + ['document_type' => $type, 'series_key' => (string) Str::uuid(), 'active' => true]);
            $sequence->issuance_scope = IssuanceScope::Shared;
            $sequence->save();
            $this->audit->current($actor, 'document_sequence.created', 'document_sequence', $sequence->id, after: $sequence->attributesToArray());

            return $sequence;
        }
        $sequence = $routes->firstWhere('issuance_scope', IssuanceScope::Shared);
        if (! $sequence || $sequence->issuance_paused) {
            throw ValidationException::withMessages(['sequence' => $type === DocumentType::WorkOrder
                ? 'Solicite a conferência da numeração de ordens de serviço.'
                : 'Solicite a conferência da numeração de propostas.']);
        }

        return $sequence;
    }

    // A release can consume only its own fixed route, never edit settings or
    // choose a sequence, a number, or a request key from the browser.
    public function assignToWorkOrder(User $actor, WorkOrder $order): DocumentNumber
    {
        throw_unless(DB::transactionLevel() > 0, AuthorizationException::class);
        $order = WorkOrder::query()->lockForUpdate()->findOrFail($order->id);
        Gate::forUser($actor)->authorize('release', $order);
        throw_unless($order->operational_status === WorkOrderStatus::Planning && $order->origin === 'proposal' &&
            OperationalAuthorization::query()->where('work_order_id', $order->id)->where('kind', 'proposal_acceptance')
                ->where('decision', 'authorized')->where('recorded_by_membership_id', $this->context->membership()->id)->exists(), AuthorizationException::class);
        $key = "work-order.{$order->id}.release.0";
        if (DocumentNumber::query()->where('request_key', $key)->lockForUpdate()->first()) {
            throw ValidationException::withMessages(['sequence' => 'A solicitação de numeração já está vinculada. Confira o histórico.']);
        }
        $type = DocumentType::WorkOrder;
        $sequence = $this->sharedOrDefaultSequence($actor, $type);
        $number = $this->document($actor, $sequence, $key, 'work_order_id', $order->id);

        return $this->applyTransition($actor, $number, DocumentNumberState::Assigned, $type);
    }

    public function reserve(User $actor, DocumentSequence $record, string $requestKey): DocumentNumber
    {
        return $this->transaction->run(function () use ($actor, $record, $requestKey) {
            $sequence = $this->authorizedSequence($actor, $record);
            $this->validateKey($requestKey);
            $existing = $this->existing($sequence, $requestKey, DocumentNumberSource::Generated);
            if ($existing !== null) {
                return $existing;
            }

            return $this->generate($actor, $sequence, $requestKey);
        });
    }

    private function generate(User $actor, DocumentSequence $sequence, string $requestKey, array $context = []): DocumentNumber
    {
        if (! $sequence->active) {
            throw ValidationException::withMessages(['sequence' => 'A sequência está inativa.']);
        }

        $timezone = $this->counters->timezone(lock: true);
        $year = $this->counters->year($timezone);
        $counter = $this->counters->lock($sequence, $year);
        $next = $this->counters->nextAfter($sequence, $counter->last_allocated);
        $display = NumberFormat::display($sequence, $next, $year);
        $this->conflicts->ensureAvailable($sequence, $display);
        $number = $this->persist($actor, $sequence, $year, $next, $display, DocumentNumberSource::Generated, $requestKey, $timezone, $context);
        $counter->last_allocated = $next;
        $counter->save();

        return $number;
    }

    public function recordArchive(User $actor, array $data): DocumentNumber
    {
        [$sequence, $year, $counter, $display] = $this->archive->resolve($actor, $data);
        $number = $this->persist($actor, $sequence, $year, $counter, $display, DocumentNumberSource::Imported,
            'archive.'.Str::uuid(), $this->counters->timezone(), ['origin' => 'archive', 'classification' => $data['classification']]);

        return $this->applyTransition($actor, $number, DocumentNumberState::Assigned, DocumentType::Certificate);
    }

    // Historical year and exact displayed identification come from the import
    // source. No document is created and no legacy identifier is reformatted.
    public function import(User $actor, DocumentSequence $record, string $requestKey, string $displayNumber, int $calendarYear): DocumentNumber
    {
        return $this->transaction->run(function () use ($actor, $record, $requestKey, $displayNumber, $calendarYear) {
            $sequence = $this->authorizedSequence($actor, $record);
            $this->validateKey($requestKey);
            Validator::make(['display_number' => $displayNumber, 'calendar_year' => $calendarYear], [
                'display_number' => ['required', 'string', 'max:160', 'not_regex:/[\p{C}<>]/u'],
                'calendar_year' => ['required', 'integer', 'between:1,9999'],
            ])->validate();
            if (! mb_check_encoding($displayNumber, 'UTF-8') || mb_strlen(NumberFormat::normalize($displayNumber)) > 160 || NumberFormat::normalize($displayNumber) === '') {
                throw ValidationException::withMessages(['display_number' => 'Identificação externa inválida.']);
            }
            $existing = $this->existing($sequence, $requestKey, DocumentNumberSource::Imported);
            if ($existing !== null) {
                if ($existing->display_number !== $displayNumber || $existing->format_snapshot['calendar_year'] !== $calendarYear) {
                    throw ValidationException::withMessages(['request_key' => 'A solicitação já está vinculada a outro número externo.']);
                }

                return $existing;
            }
            $this->conflicts->ensureAvailable($sequence, $displayNumber, 'display_number');
            $value = NumberFormat::counterFor($sequence, $displayNumber, $calendarYear);
            $period = NumberFormat::period($sequence, $calendarYear);
            $previousCounter = null;
            if ($value !== null) {
                $counter = $this->counters->lock($sequence, $calendarYear);
                if ($sequence->numbers()->where('period_key', $period)->where('counter_value', $value)->lockForUpdate()->first()) {
                    throw ValidationException::withMessages(['display_number' => 'O contador informado já foi reservado neste período.']);
                }
                if ($value > $counter->last_allocated) {
                    $previousCounter = $counter->last_allocated;
                    $counter->last_allocated = $value;
                    $counter->save();
                }
            }

            $number = $this->persist($actor, $sequence, $calendarYear, $value, $displayNumber, DocumentNumberSource::Imported, $requestKey, $this->counters->timezone(lock: true));
            if ($previousCounter !== null) {
                $this->audit->current($actor, 'document_sequence.legacy_counter_advanced', 'document_sequence', $sequence->id,
                    ['period_key' => $period, 'last_allocated' => $previousCounter],
                    ['period_key' => $period, 'last_allocated' => $value],
                    ['document_number_id' => $number->id]);
            }

            return $number;
        });
    }

    public function assign(User $actor, DocumentNumber $record, DocumentType $expectedType): DocumentNumber
    {
        return $this->transition($actor, $record, DocumentNumberState::Assigned, $expectedType);
    }

    public function abandon(User $actor, DocumentNumber $record, string $reason): DocumentNumber
    {
        Validator::make(['reason' => $reason], ['reason' => ['required', 'string', 'max:1000', 'not_regex:/[<>]/']])->validate();

        return $this->transition($actor, $record, DocumentNumberState::Abandoned, null, $reason);
    }

    private function transition(User $actor, DocumentNumber $record, DocumentNumberState $state, ?DocumentType $expectedType, ?string $reason = null): DocumentNumber
    {
        return $this->transaction->run(function () use ($actor, $record, $state, $expectedType, $reason) {
            $number = DocumentNumber::query()->lockForUpdate()->findOrFail($record->id);
            Gate::forUser($actor)->authorize('update', $number->sequence);
            throw_if($number->source === DocumentNumberSource::Inherited, AuthorizationException::class);

            return $this->applyTransition($actor, $number, $state, $expectedType, $reason);
        });
    }

    private function applyTransition(User $actor, DocumentNumber $number, DocumentNumberState $state, ?DocumentType $expectedType, ?string $reason = null): DocumentNumber
    {
        if ($expectedType !== null && $number->document_type !== $expectedType) {
            throw ValidationException::withMessages(['document_type' => 'O número pertence a outro tipo documental.']);
        }
        if ($number->state === $state) {
            return $number;
        }
        if ($number->state !== DocumentNumberState::Reserved) {
            throw ValidationException::withMessages(['state' => 'A reserva já foi atribuída ou abandonada.']);
        }
        $number->state = $state;
        $number->save();
        $this->audit->current($actor, 'document_number.'.$state->value, 'document_number', $number->id,
            ['state' => 'reserved'], ['state' => $state->value], $reason === null ? [] : ['reason' => $reason]);

        return $number;
    }

    private function authorizedSequence(User $actor, DocumentSequence $record): DocumentSequence
    {
        $sequence = DocumentSequence::query()->lockForUpdate()->findOrFail($record->id);
        Gate::forUser($actor)->authorize('update', $sequence);

        return $sequence;
    }

    private function validateKey(string $key): void
    {
        Validator::make(['request_key' => $key], ['request_key' => ['required', 'string', 'max:128', 'regex:/^[a-zA-Z0-9_.:-]+$/D']])->validate();
    }

    private function existing(DocumentSequence $sequence, string $key, DocumentNumberSource $source): ?DocumentNumber
    {
        $existing = DocumentNumber::query()->where('request_key', $key)->lockForUpdate()->first();
        if ($existing !== null && ($existing->sequence_id !== $sequence->id || $existing->source !== $source)) {
            throw ValidationException::withMessages(['request_key' => 'A solicitação já está vinculada a outra sequência ou origem.']);
        }

        return $existing;
    }

    private function persist(User $actor, DocumentSequence $sequence, int $year, ?int $counter, string $display, DocumentNumberSource $source, string $requestKey, string $timezone, array $context = []): DocumentNumber
    {
        $number = $sequence->numbers()->create([
            'document_type' => $sequence->document_type,
            'period_key' => NumberFormat::period($sequence, $year),
            'counter_value' => $counter,
            'display_number' => $display,
            'normalized_number' => NumberFormat::normalize($display),
            'format_snapshot' => NumberFormat::snapshot($sequence, $year, $timezone) + $context,
            'source' => $source,
            'reserved_by_membership_id' => $this->context->membership()->id,
            'reserved_at' => now('UTC'),
            'state' => DocumentNumberState::Reserved,
            'request_key' => $requestKey,
        ]);
        $this->audit->current($actor, $source === DocumentNumberSource::Imported ? 'document_number.imported' : 'document_number.reserved',
            'document_number', $number->id, after: $number->attributesToArray());

        return $number;
    }
}
