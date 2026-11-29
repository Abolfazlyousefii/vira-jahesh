<?php

namespace Modules\Customers\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Core\Models\Employee;

class Customer extends Model
{
    protected $fillable = [
        'name',
        'mobile',
        'email',
        'customer_type',
        'province',
        'city',
        'address',
        'note',
        'assigned_employee_id',
    ];

    protected function casts(): array
    {
        return [
            'assigned_employee_id' => 'integer',
        ];
    }

    public function assignedEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'assigned_employee_id');
    }

    public function phoneNumbers(): HasMany
    {
        return $this->hasMany(CustomerPhoneNumber::class)->orderBy('id');
    }
}
