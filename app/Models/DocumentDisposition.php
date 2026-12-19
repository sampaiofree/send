<?php

namespace App\Models;

use App\Models\Concerns\RecordsFinalDisposition;
use Illuminate\Database\Eloquent\Model;

class DocumentDisposition extends Model
{
    use RecordsFinalDisposition;

    protected $fillable = ['customer_id', 'work_order_id', 'execution_item_id', 'disposition', 'authorization_id', 'actor_membership_id', 'reason', 'reverses_disposition_id'];
}
