<?php

namespace App\Models\Builders;

use App\Enums\CustomerRequestStatus;
use App\Models\CustomerRequest;
use App\Models\CustomerRequestItem;
use App\Models\Proposal;
use App\Services\Tenancy\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

final class CustomerRequestBuilder extends TenantBuilder
{
    protected function assertMutableColumns(array $columns): void
    {
        parent::assertMutableColumns($columns);
        $columns = array_map(fn ($column) => Str::afterLast($column, '.'), $columns);
        throw_if(array_intersect($columns, ['id', 'registration_key', 'created_at', 'created_by_membership_id', 'customer_id', 'customer_request_id']), AuthorizationException::class);
        // Even stale models and bulk updates must preserve the submitted item list.
        $this->callScope(function () use ($columns) {
            if ($this->model instanceof CustomerRequestItem) {
                return $this->whereIn('customer_request_id', CustomerRequest::query()->select('id')->where('status', 'draft'));
            }
            $transition = in_array('status', $columns, true) && ! array_diff($columns, ['status', 'cancellation_reason', 'version', 'updated_at']);
            $versionOnly = in_array('version', $columns, true) && ! array_diff($columns, ['version', 'updated_at']);

            return $this->whereIn('status', ($transition || $versionOnly) ? ['draft', 'awaiting_proposal'] : ['draft']);
        });
    }

    /** Only the case amendment action can replace validated rows on a locked submitted request. */
    public function amendSubmittedItems(CustomerRequest $request, array $items): void
    {
        throw_unless($this->model instanceof CustomerRequestItem && $this->getConnection()->transactionLevel() > 0
            && app(TenantContext::class)->actor()->can('amend', $request)
            && CustomerRequest::whereKey($request->id)->where('customer_id', $request->customer_id)
                ->where('status', 'awaiting_proposal')->where('version', $request->version)->lockForUpdate()->first(), AuthorizationException::class);

        $rows = $this->where('customer_request_id', $request->id)->where('customer_id', $request->customer_id);
        $existing = $request->items->keyBy('id');
        $new = [];
        foreach ($items as $data) {
            $id = $data['id'] ?? null;
            $data = Arr::only($data, ['equipment_label', ...CustomerRequestItem::FIELDS, ...CustomerRequestItem::PRICES]);
            if ($id) {
                $item = $existing->pull($id) ?? throw new AuthorizationException;
                $item->fill($data);
                if ($item->isDirty()) {
                    (clone $rows)->whereKey($id)->toBase()->update($item->getDirty());
                }
            } else {
                $new[] = ['customer_request_id' => $request->id]
                    + (new CustomerRequestItem(['customer_id' => $request->customer_id] + $data))->getAttributes();
            }
        }
        if ($new) {
            parent::insert($new);
        }
        if ($existing->isNotEmpty()) {
            $rows->whereKey($existing->modelKeys())->toBase()->delete();
        }
    }

    public function priceSubmittedItems(CustomerRequest $request, array $items): void
    {
        throw_unless($this->model instanceof CustomerRequestItem && $this->getConnection()->transactionLevel() > 0
            && app(TenantContext::class)->actor()->can('convert', $request), AuthorizationException::class);
        $query = $this->where('customer_id', $request->customer_id)
            ->whereIn('customer_request_id', CustomerRequest::query()->select('id')->whereKey($request->id)->where('status', 'awaiting_proposal'));
        $previous = $request->items->keyBy('id');
        foreach ($items as $row) {
            $values = array_intersect_key($row, array_flip(['service_id', 'planned_mode', ...CustomerRequestItem::PRICES]));
            if ($previous->get($row['id'])?->only(array_keys($values)) !== $values) {
                (clone $query)->whereKey($row['id'])->toBase()->update($values);
            }
        }
    }

    public function linkReceipt(CustomerRequest $request, Proposal $proposal): void
    {
        $actor = app(TenantContext::class)->actor();
        throw_unless($this->model instanceof CustomerRequest && $this->getConnection()->transactionLevel() > 0
            && $actor->can('recordCustody', $request) && $actor->can('update', $request)
            && $actor->can('view', $proposal) && $request->customer_id === $proposal->customer_id
            && $proposal->requestLinks()->wherePivot('link_type', 'receipt')->whereKey($request->id)->exists(), AuthorizationException::class);
        throw_unless($this->whereKey($request->id)->where('status', 'draft')->where('customer_id', $proposal->customer_id)
            ->toBase()->update(['status' => 'linked', 'updated_at' => now()]) === 1, AuthorizationException::class);
    }

    public function update(array $values)
    {
        throw_if($this->model instanceof CustomerRequest && in_array($values['status'] ?? null, ['linked', CustomerRequestStatus::Linked], true), AuthorizationException::class);

        return parent::update($values);
    }

    public function insertGetId(array $values, $sequence = null)
    {
        throw_if($this->model instanceof CustomerRequest && ($values['status'] ?? 'draft') !== 'draft', AuthorizationException::class);
        if ($this->model instanceof CustomerRequestItem) {
            throw_unless(CustomerRequest::query()->where('status', 'draft')->lockForUpdate()->find($values['customer_request_id'] ?? null), AuthorizationException::class);
        }

        return parent::insertGetId($values, $sequence);
    }

    public function insert(array $values): bool
    {
        if ($values === []) {
            return true;
        }

        throw_unless($this->model instanceof CustomerRequestItem && array_is_list($values), AuthorizationException::class);
        $ids = collect($values)->pluck('customer_request_id')->unique()->values();
        throw_unless($ids->count() === 1 && CustomerRequest::query()->where('status', 'draft')->lockForUpdate()->find($ids->first()), AuthorizationException::class);

        return parent::insert($values);
    }

    public function delete()
    {
        throw_unless($this->model instanceof CustomerRequestItem, AuthorizationException::class);
        $this->assertMutableColumns([]);

        return parent::delete();
    }

    public function forceDelete()
    {
        throw new AuthorizationException;
    }
}
