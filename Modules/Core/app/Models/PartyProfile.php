<?php

namespace Modules\Core\Models;

use Illuminate\Database\Eloquent\Model;

class PartyProfile extends Model
{
    public $timestamps = false;

    protected $primaryKey = 'party_id';

    public $incrementing = false;

    protected $guarded = [];

    protected $hidden = ['identity', 'contacts', 'addresses', 'related', 'customer', 'supplier', 'bank', 'official', 'notes', 'search_text'];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'archived_at' => 'datetime',
            'identity' => 'encrypted:array',
            'contacts' => 'encrypted:array',
            'addresses' => 'encrypted:array',
            'related' => 'encrypted:array',
            'customer' => 'encrypted:array',
            'supplier' => 'encrypted:array',
            'bank' => 'encrypted:array',
            'official' => 'encrypted:array',
            'notes' => 'encrypted:array',
        ];
    }
}
