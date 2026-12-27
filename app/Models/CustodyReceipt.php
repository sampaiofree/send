<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class CustodyReceipt extends Model
{
    use BelongsToTenant;

    protected $fillable = ['customer_id', 'service_case_id', 'registration_key', 'snapshot'];

    protected $hidden = ['registration_key', 'snapshot'];

    protected static function booted(): void
    {
        self::updating(function (self $receipt) {
            throw_if($receipt->getRawOriginal('stored_file_id')
                || array_diff(array_keys($receipt->getDirty()), ['stored_file_id', 'issued_at', 'updated_at']),
                AuthorizationException::class);
        });
        self::deleting(fn () => throw new AuthorizationException);
    }

    protected function casts(): array
    {
        return ['issued_at' => 'immutable_datetime', 'snapshot' => 'array'];
    }

    public function getDateFormat(): string
    {
        return 'Y-m-d H:i:s.u';
    }

    public function serviceCase(): BelongsTo
    {
        return $this->belongsTo(ServiceCase::class);
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'stored_file_id');
    }
}
