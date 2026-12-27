<?php

namespace App\Models;

use App\Models\Builders\CertificateBuilder;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Certificate extends Model
{
    use BelongsToTenant;

    protected $fillable = ['customer_id', 'execution_item_id', 'document_kind', 'created_by_membership_id'];

    public function newEloquentBuilder($query): CertificateBuilder
    {
        return new CertificateBuilder($query);
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(CustomerLocation::class, 'customer_location_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(ServiceExecutionItem::class, 'execution_item_id');
    }

    public function number(): BelongsTo
    {
        return $this->belongsTo(DocumentNumber::class, 'document_number_id');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(CertificateRevision::class);
    }

    public function workingRevision(): HasOne
    {
        return $this->hasOne(CertificateRevision::class)->ofMany('revision_no', 'max');
    }

    public function publishedRevision(): BelongsTo
    {
        return $this->belongsTo(CertificateRevision::class, 'current_published_revision_id');
    }

    public function draft(): HasOne
    {
        return $this->hasOne(CertificateRevision::class)->where('status', 'draft');
    }
}
