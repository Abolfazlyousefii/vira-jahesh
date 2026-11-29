<?php

namespace Modules\Sales\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Core\Models\Employee;
use Modules\Customers\Models\Customer;

class TransferDocumentCustomer extends Model
{
    protected $fillable = [
        'customer_id',
        'from_employee_id',
        'from_employee_name',
    ];

    public function document(): BelongsTo
    {
        return $this->belongsTo(TransferDocument::class, 'transfer_document_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function fromEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'from_employee_id');
    }
}
