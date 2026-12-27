<?php

namespace App\Models;

use App\Models\Concerns\PreservesCustomerRecord;
use Illuminate\Database\Eloquent\Model;

class CustomerPortalInvite extends Model
{
    use PreservesCustomerRecord;

    protected $fillable = ['customer_contact_id', 'customer_id', 'requested_by_membership_id', 'recipient_user_id', 'recipient_name', 'recipient_email', 'token_hash', 'expires_at', 'claimed_at', 'revoked_at', 'claimed_portal_link_id'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['expires_at' => 'immutable_datetime', 'claimed_at' => 'immutable_datetime', 'revoked_at' => 'immutable_datetime'];
    }
}
