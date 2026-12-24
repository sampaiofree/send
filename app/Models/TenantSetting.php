<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TenantSetting extends Model
{
    use BelongsToTenant;

    protected $fillable = ['allow_message_customization', 'accreditation_profile', 'document_defaults'];

    public static function proposalDefaults(): array
    {
        $defaults = self::query()->first(['document_defaults'])?->document_defaults ?? [];

        return [
            'technical_scope' => $defaults['technical_scope'] ?? null,
            'general_conditions' => $defaults['conditions'] ?? null,
        ];
    }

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
        ];
    }
}
