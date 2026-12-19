<?php

namespace App\Models\Concerns;

use App\Models\Builders\ExecutionRecordBuilder;
use App\Models\OperationalAuthorization;
use App\Models\TenantMembership;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait RecordsFinalDisposition
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    public function newEloquentBuilder($query): ExecutionRecordBuilder
    {
        return new ExecutionRecordBuilder($query);
    }

    public function authorization(): BelongsTo
    {
        return $this->belongsTo(OperationalAuthorization::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(TenantMembership::class, 'actor_membership_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        $table = $this->getTable();

        return $query->whereNull('reverses_disposition_id')->whereNotExists(fn ($later) => $later->selectRaw('1')->from($table.' as reversed')
            ->whereColumn('reversed.tenant_id', $table.'.tenant_id')->whereColumn('reversed.reverses_disposition_id', $table.'.id'));
    }

    public function label(): string
    {
        return match ($this->disposition) {
            'waived' => 'Dispensado',
            'substituted' => 'Substituído',
            'not_performed' => 'Não realizado',
            'not_publish' => 'Não publicar',
        };
    }
}
