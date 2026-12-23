<?php

namespace App\Models;

use App\Models\Builders\ExecutionRecordBuilder;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceDueRecord extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $fillable = ['customer_id', 'execution_item_id', 'asset_id', 'service_id', 'certificate_revision_id', 'technical_record_id', 'next_due_date', 'source', 'recurrence_value', 'recurrence_unit', 'notes', 'confirmed_by_membership_id', 'confirmed_at'];

    protected function casts(): array
    {
        return ['next_due_date' => 'immutable_date', 'confirmed_at' => 'immutable_datetime'];
    }

    public function getDateFormat(): string
    {
        return 'Y-m-d H:i:s.u';
    }

    public function newEloquentBuilder($query): ExecutionRecordBuilder
    {
        return new ExecutionRecordBuilder($query);
    }

    public function definition(): array
    {
        return array_filter([
            'next_due_date' => $this->next_due_date?->toDateString(), 'source' => $this->source,
            'recurrence_value' => $this->recurrence_value, 'recurrence_unit' => $this->recurrence_unit,
            'notes' => $this->notes,
        ], fn ($value) => filled($value));
    }

    public function revision(): BelongsTo
    {
        return $this->belongsTo(CertificateRevision::class, 'certificate_revision_id');
    }

    public function technicalRecord(): BelongsTo
    {
        return $this->belongsTo(TechnicalRecord::class);
    }

    public function confirmationLabel(): string
    {
        return $this->technical_record_id ? 'Confirmado na execução' : 'Confirmado pelo documento publicado';
    }
}
