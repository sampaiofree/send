<?php

namespace App\Models;

use App\Enums\FilePurpose;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class StoredFile extends Model
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    protected $fillable = ['identifier', 'purpose', 'disk', 'storage_key', 'original_name', 'mime_type', 'size_bytes', 'sha256', 'status', 'uploaded_by_membership_id'];

    protected $hidden = ['disk', 'storage_key'];

    protected function casts(): array
    {
        return ['purpose' => FilePurpose::class];
    }

    public function expectedKey(): string
    {
        return "tenants/{$this->tenant_id}/{$this->identifier}";
    }
}
