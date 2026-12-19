<?php

namespace App\Models;

use App\Models\Builders\CertificateTemplateVersionBuilder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;

class CertificateTemplateVersion extends Model
{
    protected $guarded = ['*'];

    public function newEloquentBuilder($query): CertificateTemplateVersionBuilder
    {
        return new CertificateTemplateVersionBuilder($query);
    }

    protected function casts(): array
    {
        return ['field_schema' => 'array', 'version_no' => 'integer', 'active' => 'boolean'];
    }

    protected function setKeysForSaveQuery($query)
    {
        throw new AuthorizationException;
    }

    public function delete()
    {
        throw new AuthorizationException;
    }
}
