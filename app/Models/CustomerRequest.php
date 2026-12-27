<?php

namespace App\Models;

use App\Enums\CustomerRequestStatus;
use App\Models\Builders\CustomerRequestBuilder;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CustomerRequest extends Model
{
    use BelongsToTenant;

    public function newEloquentBuilder($query): CustomerRequestBuilder
    {
        return new CustomerRequestBuilder($query);
    }

    public const FIELDS = ['default_mode', 'customer_id', 'customer_contact_id', 'customer_location_id', 'desired_date', 'notes'];

    protected $fillable = self::FIELDS;

    protected $hidden = ['registration_key'];

    protected $attributes = ['status' => 'draft', 'version' => 1];

    protected function casts(): array
    {
        return ['status' => CustomerRequestStatus::class, 'desired_date' => 'immutable_date:Y-m-d'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $request) {
            throw_if($request->isDirty(['customer_id', 'created_by_membership_id', 'created_at']) || in_array($request->getRawOriginal('status'), ['completed', 'converted', 'linked', 'cancelled'], true), AuthorizationException::class);
        });
        static::deleting(fn () => throw new AuthorizationException);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(CustomerContact::class, 'customer_contact_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(CustomerLocation::class, 'customer_location_id');
    }

    public function attendant(): BelongsTo
    {
        return $this->belongsTo(TenantMembership::class, 'created_by_membership_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(CustomerRequestItem::class)
            ->orderByRaw('customer_request_items.sort_order IS NULL')->orderBy('sort_order')->orderBy('id');
    }

    public function files(): BelongsToMany
    {
        return $this->belongsToMany(StoredFile::class, 'customer_request_files');
    }

    public function proposals(): BelongsToMany
    {
        return $this->belongsToMany(Proposal::class, 'customer_request_conversions');
    }

    public function custodyEvents(): HasMany
    {
        return $this->hasMany(CustodyHistory::class, 'related_request_id');
    }

    public function awaitingProposal(): bool
    {
        return in_array($this->status, [CustomerRequestStatus::Completed, CustomerRequestStatus::AwaitingProposal], true)
            && ! $this->proposals()->exists();
    }

    public function scopeWaitingForProposal(Builder $query): Builder
    {
        return $query->whereIn('status', [CustomerRequestStatus::Completed, CustomerRequestStatus::AwaitingProposal])
            ->whereDoesntHave('proposals');
    }

    public function scopeAwaitingReceipt(Builder $query): Builder
    {
        return $query->where(fn ($requests) => $requests->where('status', CustomerRequestStatus::Draft)
            ->orWhere(fn ($waiting) => $waiting->waitingForProposal())
            ->orWhere(fn ($linked) => $linked->whereIn('status', [CustomerRequestStatus::Completed, CustomerRequestStatus::Converted, CustomerRequestStatus::Linked])
                ->whereHas('proposals', fn ($proposals) => $proposals->select('proposals.id')->pendingFirstAcceptance())));
    }

    public function draftData(bool $includePrices = false): array
    {
        return $this->requestData($includePrices ? ['classification_hint', ...CustomerRequestItem::PRICES] : []);
    }

    public function auditData(): array
    {
        return $this->requestData(['tag', 'classification_hint', ...CustomerRequestItem::PRICES]);
    }

    private function requestData(array $additionalItemFields): array
    {
        return ['desired_date' => $this->desired_date?->toDateString()] + $this->only(self::FIELDS) + [
            'items' => $this->items->map(fn ($item) => $item->only(['id', ...CustomerRequestItem::FIELDS, ...$additionalItemFields]))->all(),
        ];
    }
}
