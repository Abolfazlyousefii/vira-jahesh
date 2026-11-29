<?php

namespace Modules\Sales\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Core\Models\Employee;
use Modules\Core\Support\SalesResponsibilityAccess;

class Sale extends Model
{
    protected $fillable = [
        'request_token',
        'request_hash',
        'customer_id',
        'customer_name',
        'warehouse_id',
        'user_id',
        'channel',
        'payment_method',
        'total_toman',
    ];

    protected function casts(): array
    {
        return [
            'assigned_employee_id' => 'integer',
            'total_toman' => 'integer',
        ];
    }

    public function scopeVisible(Builder $query): Builder
    {
        return app(SalesResponsibilityAccess::class)->scope($query);
    }

    public function assignedEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'assigned_employee_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }
}
