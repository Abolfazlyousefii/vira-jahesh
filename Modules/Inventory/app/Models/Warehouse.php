<?php

namespace Modules\Inventory\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Warehouse extends Model
{
    public const PURPOSES = ['central' => 'مرکزی', 'returns' => 'مرجوعی', 'waste' => 'ضایعات'];

    protected $fillable = ['name', 'location', 'custodian', 'purpose'];

    public static function central(): Builder
    {
        return static::where('purpose', 'central');
    }
}
