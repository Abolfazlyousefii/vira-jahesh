<?php

namespace Modules\Inventory\Models;

use Illuminate\Database\Eloquent\Model;

class WarehouseDocument extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['lines' => 'array', 'version' => 'integer', 'posted_at' => 'datetime'];
    }

    public function getNumberAttribute(): string
    {
        return 'WH-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }
}
