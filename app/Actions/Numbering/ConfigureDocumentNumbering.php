<?php

namespace App\Actions\Numbering;

use App\Enums\DocumentType;
use App\Enums\IssuanceScope;
use App\Models\DocumentSequence;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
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

    public function create(User $actor, array $data): DocumentSequence
    {
        return $this->transaction->run(function () use ($actor, $data) {
            unset($data['series_key']);
            $sequence = $this->save->execute($actor, null, $data);
            if ($sequence->active && ! DocumentSequence::query()->where('document_type', $sequence->document_type)
                ->whereKeyNot($sequence->id)->lockForUpdate()->first()) {
                $this->setScope($actor, $sequence, IssuanceScope::Shared);
            }

            return $sequence;
        });
    }

    public function execute(User $actor, DocumentType $type, array $data): void
    {
        $this->transaction->run(function () use ($actor, $type, $data) {
            Gate::forUser($actor)->authorize('viewAny', DocumentSequence::class);
            Validator::make($data, ['split' => ['sometimes', 'boolean']])->validate();
            $split = (bool) ($data['split'] ?? false);
            if ($split && $type !== DocumentType::Certificate) {
                throw ValidationException::withMessages(['split' => 'A separação por acreditação só está disponível para certificados.']);
            }

            $sequences = DocumentSequence::query()->where('document_type', $type)->lockForUpdate()->get()->keyBy('id');
            $selected = [];
            foreach (IssuanceScope::forMode($split) as $scope) {
                $key = $scope->value;
                Validator::make($data, [$key => ['required', 'array'], "$key.sequence_id" => ['nullable', 'integer', 'min:1']])->validate();
                $input = $data[$key];
                $id = $input['sequence_id'] ?? null;
                $record = $id ? $sequences->get((int) $id) : null;
                if ($id && (! $record?->active || isset($selected[$record->id]))) {
                    throw ValidationException::withMessages(["$key.sequence_id" => 'Escolha uma sequência ativa e distinta para este documento.']);
                }

                $format = Arr::only($input, ['prefix', 'suffix', 'padding', 'year_format', 'reset_annually', 'initial_counter']);
                if ($record) {
                    $format['initial_counter'] = $record->initial_counter;
                }
                try {
                    $sequence = $this->save->execute($actor, $record, [
                        'document_type' => $type->value,
                        'active' => true,
                    ] + $format + ($record?->attributesToArray() ?? []));
                } catch (ValidationException $failure) {
                    throw ValidationException::withMessages(collect($failure->errors())
                        ->mapWithKeys(fn ($messages, $field) => ["$key.$field" => $messages])->all());
                }
                $selected[$sequence->id] = $scope;
                $sequences->put($sequence->id, $sequence);
            }

            // Release previous assignments before switching the two unique slots.
            foreach ($sequences as $sequence) {
                if ($sequence->issuance_scope && $sequence->issuance_scope !== ($selected[$sequence->id] ?? null)) {
                    $remember = ! isset($selected[$sequence->id]) && ! in_array($sequence->issuance_scope, $selected, true);
                    $this->setScope($actor, $sequence, $remember ? $sequence->issuance_scope : null, $remember);
                }
            }
            foreach ($selected as $id => $scope) {
                $this->setScope($actor, $sequences[$id], $scope);
            }
        });
    }

    private function setScope(User $actor, DocumentSequence $sequence, ?IssuanceScope $scope, bool $paused = false): void
    {
        Gate::forUser($actor)->authorize('update', $sequence);
        $before = ['issuance_scope' => $sequence->issuance_scope?->value, 'issuance_paused' => (bool) $sequence->issuance_paused];
        $after = ['issuance_scope' => $scope?->value, 'issuance_paused' => $paused];
        if ($before === $after) {
            return;
        }
        $sequence->issuance_scope = $scope;
        $sequence->issuance_paused = $paused;
        $sequence->save();
        $this->audit->current($actor, 'document_sequence.issuance_changed', 'document_sequence', $sequence->id, $before, $after);
    }
}
