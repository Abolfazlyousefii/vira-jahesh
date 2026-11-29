<?php

namespace Modules\Core\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Customers\Models\Customer;
use Modules\Sales\Models\Sale;

class Employee extends Model
{
    protected $fillable = [
        'user_id',
        'organization_unit_id',
        'manager_id',
        'name',
        'phone',
        'position_title',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'organization_unit_id' => 'integer',
            'manager_id' => 'integer',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function organizationUnit(): BelongsTo
    {
        return $this->belongsTo(OrganizationUnit::class);
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(self::class, 'manager_id');
    }

    public function directReports(): HasMany
    {
        return $this->hasMany(self::class, 'manager_id');
    }

    public function managedUnits(): HasMany
    {
        return $this->hasMany(OrganizationUnit::class, 'manager_employee_id');
    }

    public function assignedCustomers(): HasMany
    {
        return $this->hasMany(Customer::class, 'assigned_employee_id');
    }

    public function assignedSales(): HasMany
    {
        return $this->hasMany(Sale::class, 'assigned_employee_id');
    }
}
