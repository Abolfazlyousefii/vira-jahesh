<?php

namespace Modules\Crm\Models;

use Illuminate\Database\Eloquent\Model;

class FollowUpActivity extends Model
{
    public $timestamps = false;

    protected $fillable = ['actor_id', 'actor_name', 'event', 'before', 'after', 'created_at'];

    protected function casts(): array
    {
        return ['before' => 'array', 'after' => 'array', 'created_at' => 'datetime'];
    }
}
