<?php

namespace App\Models;

use App\Models\Builders\ActivityLogBuilder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;

/** Read-only audit projection. Writes go through ActivityRecorder. */
class ActivityLog extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'before_data' => 'array',
            'after_data' => 'array',
            'context' => 'array',
            'occurred_at' => 'immutable_datetime',
        ];
    }

    public function newEloquentBuilder($query): ActivityLogBuilder
    {
        return new ActivityLogBuilder($query);
    }

    public function save(array $options = [])
    {
        throw new AuthorizationException;
    }

    public function delete()
    {
        throw new AuthorizationException;
    }
}
