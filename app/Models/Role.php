<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Database\Factories\RoleFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Role extends Model
{
    /** @use HasFactory<RoleFactory> */
    use BelongsToTenant, HasFactory;

    protected $fillable = ['name', 'description', 'active'];

    protected $attributes = ['active' => true];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function permissionAssignments(): HasMany
    {
        return $this->hasMany(RolePermission::class);
    }

    public function membershipAssignments(): HasMany
    {
        return $this->hasMany(TenantUserRole::class);
    }
}
