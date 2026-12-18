<?php

namespace App\Actions\Numbering;

use App\Enums\DocumentType;
use App\Enums\IssuanceScope;
use App\Models\DocumentSequence;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use App\Services\Numbering\NumberingDefaults;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final readonly class ConfigureDocumentNumbering
{
    public function __construct(
        private AuthorizationTransaction $transaction,
        private SaveDocumentSequence $save,
        private ActivityRecorder $audit,
    ) {}

    // Only the initial reconciliation of existing records supplies bindings.
    // Settings and automatic reservations always resolve the scope on the server.
    public function execute(User $actor, DocumentType $type, array $data, array $bindings = []): void
    {
        $this->transaction->run(function () use ($actor, $type, $data, $bindings) {
            Gate::forUser($actor)->authorize('viewAny', DocumentSequence::class);
            Validator::make($data, ['split' => ['sometimes', 'boolean']])->validate();
            $split = (bool) ($data['split'] ?? false);
            if (! isset(NumberingDefaults::TYPES[$type->value]) || ($split && $type !== DocumentType::Certificate)) {
                throw ValidationException::withMessages(['split' => 'Configuração indisponível para este tipo de documento.']);
            }

            $sequences = DocumentSequence::query()->where('document_type', $type)->lockForUpdate()->get()->keyBy('id');
            $configured = $sequences->whereNotNull('issuance_scope')->keyBy(fn ($record) => $record->issuance_scope->value);
            $scopes = IssuanceScope::forMode($split);
            if ($bindings && $configured->isNotEmpty()) {
                throw ValidationException::withMessages(['sequence' => 'A numeração deste documento já está vinculada.']);
            }

            foreach ($scopes as $scope) {
                $key = $scope->value;
                $record = $configured->get($key);
                if ($bindings) {
                    $record = $sequences->get($bindings[$key] ?? null);
                    if (! $record?->active || $record->issuance_scope !== null) {
                        throw ValidationException::withMessages([$key => 'Vínculo de numeração inválido.']);
                    }
                } elseif ($sequences->isNotEmpty() && $configured->isEmpty()) {
                    throw ValidationException::withMessages(["$key.prefix" => 'A numeração anterior precisa de conferência antes da edição.']);
                }
                if ($record && ! $record->active) {
                    throw ValidationException::withMessages(["$key.prefix" => 'Esta numeração está inativa. Solicite a conferência da configuração.']);
                }

                if (! $bindings) {
                    Validator::make($data, [$key => ['required', 'array'], "$key.sequence_id" => ['missing']])->validate();
                }
                $input = $data[$key] ?? [];
                $defaults = NumberingDefaults::format($type, $scope);
                $format = Arr::only($input, array_keys($defaults));
                if ($record) {
                    $format['initial_counter'] = $record->initial_counter;
                }
                try {
                    $sequence = $this->save->execute($actor, $record, [
                        'document_type' => $type->value,
                        'active' => true,
                    ] + $format + ($record?->attributesToArray() ?? $defaults));
                } catch (ValidationException $failure) {
                    throw ValidationException::withMessages(collect($failure->errors())
                        ->mapWithKeys(fn ($messages, $field) => ["$key.$field" => $messages])->all());
                }
                $this->setScope($actor, $sequence, $scope, false);
                if ($bindings) {
                    $sequences->forget($sequence->id);
                }
            }

            foreach ($configured as $sequence) {
                if (! in_array($sequence->issuance_scope, $scopes, true)) {
                    $this->setScope($actor, $sequence, $sequence->issuance_scope, true);
                }
            }
        });
    }

    public function adjustCounter(User $actor, DocumentType $type, IssuanceScope $scope, array $data): void
    {
        $this->transaction->run(function () use ($actor, $type, $scope, $data) {
            Gate::forUser($actor)->authorize('viewAny', DocumentSequence::class);
            $sequence = DocumentSequence::query()->where('document_type', $type)->where('issuance_scope', $scope)
                ->where('active', true)->where('issuance_paused', false)->lockForUpdate()->first();
            if (! isset(NumberingDefaults::TYPES[$type->value]) || ! $sequence) {
                throw ValidationException::withMessages(['next_counter' => 'Numeração indisponível. Reabra a configuração para conferir o modo em uso.']);
            }
            $this->save->adjustCounter($actor, $sequence, $data);
        });
    }

    private function setScope(User $actor, DocumentSequence $sequence, IssuanceScope $scope, bool $paused): void
    {
        Gate::forUser($actor)->authorize('update', $sequence);
        $before = ['issuance_scope' => $sequence->issuance_scope?->value, 'issuance_paused' => (bool) $sequence->issuance_paused];
        $after = ['issuance_scope' => $scope->value, 'issuance_paused' => $paused];
        if ($before === $after) {
            return;
        }
        $sequence->issuance_scope = $scope;
        $sequence->issuance_paused = $paused;
        $sequence->save();
        $this->audit->current($actor, 'document_sequence.issuance_changed', 'document_sequence', $sequence->id, $before, $after);
    }
}
