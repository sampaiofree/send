<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Database\Factories\TenantUserRoleFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TenantUserRole extends Model
{
    /** @use HasFactory<TenantUserRoleFactory> */
    use BelongsToTenant, HasFactory;

    protected $table = 'tenant_user_role';

    protected $fillable = ['tenant_user_id', 'role_id'];

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function membership(): BelongsTo
    {
        return $this->belongsTo(TenantMembership::class, 'tenant_user_id');
    }
}
