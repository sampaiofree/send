<?php

namespace App\Models\Builders;

use App\Models\CustomerRequest;
use App\Models\CustomerRequestItem;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Str;

final class CustomerRequestBuilder extends TenantBuilder
{
    protected function assertMutableColumns(array $columns): void
    {
        parent::assertMutableColumns($columns);
        $columns = array_map(fn ($column) => Str::afterLast($column, '.'), $columns);
        throw_if(array_intersect($columns, ['id', 'created_at', 'created_by_membership_id', 'customer_id', 'customer_request_id']), AuthorizationException::class);
        // Even stale models and bulk updates must preserve the submitted item list.
        $this->callScope(function () use ($columns) {
            if ($this->model instanceof CustomerRequestItem) {
                return $this->whereIn('customer_request_id', CustomerRequest::query()->select('id')->where('status', 'draft'));
            }
            $transition = in_array('status', $columns, true) && ! array_diff($columns, ['status', 'cancellation_reason', 'version', 'updated_at']);

            return $this->whereIn('status', $transition ? ['draft', 'awaiting_proposal'] : ['draft']);
        });
    }

    public function insertGetId(array $values, $sequence = null)
    {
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
