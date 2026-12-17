<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class TenantSetting extends Model
{
    use BelongsToTenant;

    protected $fillable = ['accreditation_profile', 'document_defaults'];

    protected function casts(): array
    {
        return [
            'accreditation_profile' => 'array',
            'document_defaults' => 'array',
        ];
    }
}
