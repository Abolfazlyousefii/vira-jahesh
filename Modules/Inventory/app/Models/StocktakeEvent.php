<?php

namespace Modules\Inventory\Models;

use Illuminate\Database\Eloquent\Model;

class StocktakeEvent extends Model
{
    const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['details' => 'array'];
    }
}
