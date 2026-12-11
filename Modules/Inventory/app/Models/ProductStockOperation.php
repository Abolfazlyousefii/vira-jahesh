<?php

namespace Modules\Inventory\Models;

use Illuminate\Database\Eloquent\Model;

class ProductStockOperation extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['lines' => 'array'];
    }
}
