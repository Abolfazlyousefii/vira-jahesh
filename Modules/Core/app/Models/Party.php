<?php

namespace Modules\Core\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class Party extends Model
{
    protected $fillable = ['name', 'kind'];

    public static function supportsProfile(string $table): bool
    {
        return Schema::hasColumn($table, 'party_id');
    }

    public function getCodeAttribute(): string
    {
        return 'P-'.str_pad((string) $this->getKey(), 6, '0', STR_PAD_LEFT);
    }
}
