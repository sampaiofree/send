<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TenantSetting extends Model
{
    use BelongsToTenant;

    protected $fillable = ['allow_message_customization', 'accreditation_profile', 'document_defaults', 'requires_approved_proposal'];

    public function logo(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class, 'logo_file_id');
    }

    protected function casts(): array
    {
        return [
            'accreditation_profile' => 'array',
            'document_defaults' => 'array',
            'allow_message_customization' => 'boolean',
            'requires_approved_proposal' => 'boolean',
        ];
    }
}
