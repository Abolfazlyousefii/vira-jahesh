<?php

namespace Modules\Core\Models;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

#[Hidden(['credentials'])]
class SmsSetting extends Model
{
    public $incrementing = false;

    protected $fillable = [
        'id',
        'provider',
        'is_enabled',
        'pattern_code',
        'credentials',
    ];

    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'credentials' => 'encrypted:array',
        ];
    }
}
