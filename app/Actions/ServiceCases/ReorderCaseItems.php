<?php

namespace App\Actions\ServiceCases;

use App\Models\CustomerRequest;
use App\Models\Proposal;
use App\Models\ServiceCase;
use App\Models\User;
use App\Services\Audit\ActivityRecorder;
use App\Services\Authorization\AuthorizationTransaction;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class ReorderCaseItems
{
    public function __construct(private AuthorizationTransaction $transaction, private ActivityRecorder $audit) {}

    public static function allowed(User $actor, CustomerRequest|Proposal $record): bool
    {
        return self::editableCase($actor, $record) !== null;
    }

    private static function editableCase(User $actor, CustomerRequest|Proposal $record, bool $lock = false): ?ServiceCase
    {
        if (! $record->exists || ! $actor->can('update', $record) || ! ServiceCase::navigation()) {
            return null;
        }

        $query = ServiceCase::query()->where('customer_id', $record->customer_id)->whereNull('closed_at');
        if ($record instanceof CustomerRequest) {
            $query->where('customer_request_id', $record->id)->whereNull('proposal_id')->whereNull('work_order_id');
        } else {
            $query->where('proposal_id', $record->id);
        }
        $case = $query->when($lock, fn ($query) => $query->lockForUpdate())->first();

        return $case && $actor->can('view', $case) ? $case : null;
    }

    public function execute(User $actor, CustomerRequest|Proposal $record, int $itemId, int $position, int|string $version): void
    {
        $this->transaction->run(function () use ($actor, $record, $itemId, $position, $version) {
            $record = $record->newQuery()->lockForUpdate()->findOrFail($record->id);
            $case = self::editableCase($actor, $record, lock: true) ?? throw new AuthorizationException;
            $document = $record instanceof Proposal
                ? $record->draftRevision()->where('base_revision_id', $record->current_revision_id)->lockForUpdate()->first() ?? throw new AuthorizationException
                : $record;

            $items = $document->items()->where('customer_id', $case->customer_id)->lockForUpdate()->get();
            $document->setRelation('items', $items);
            $current = $record instanceof Proposal ? $document->fingerprint() : $record->version;
            if ($version !== $current) {
                throw ValidationException::withMessages(['revision' => 'Os serviços mudaram. Atualize o atendimento antes de reorganizá-los.']);
            }

            $before = $items->modelKeys();
            $from = array_search($itemId, $before, true);
            if ($from === false || $position < 0 || $position >= count($before)) {
                throw ValidationException::withMessages(['items' => 'Confira o serviço e a posição escolhida neste atendimento.']);
            }
            if ($from === $position) {
                return;
            }

            $after = $before;
            $moved = array_splice($after, $from, 1);
            array_splice($after, $position, 0, $moved);

            // Clear unique positions inside the transaction before assigning the permutation.
            // FIELD receives only integer keys from the locked rows, never a client-supplied list.
            $rows = $document->items()->getQuery()->reorder()->where('customer_id', $case->customer_id)->whereKey($before);
            (clone $rows)->whereNotNull('sort_order')->update(['sort_order' => null]);
            $written = $rows->update(['sort_order' => DB::raw('FIELD(id, '.implode(',', $after).')')]);
            throw_unless($written === count($before), AuthorizationException::class);

            $context = ['service_case_id' => $case->id, 'item_id' => $itemId];
            if ($record instanceof CustomerRequest) {
                $subject = 'customer_request';
                $record->version++;
                $record->save();
            } else {
                $subject = 'proposal';
                $context['revision_id'] = $document->id;
                $document->touch();
            }
            $this->audit->current($actor, $subject.'.items_reordered', $subject, $record->id,
                ['item_ids' => $before], ['item_ids' => $after], $context, $case->customer_id);
        });
    }
}
