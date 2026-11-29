<?php

namespace Modules\Sales\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Core\Models\Employee;

class TransferDocumentSale extends Model
{
    protected $fillable = [
        'sale_id',
        'from_employee_id',
        'from_employee_name',
    ];

    public function document(): BelongsTo
    {
        return $this->belongsTo(TransferDocument::class, 'transfer_document_id');
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function fromEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'from_employee_id');
    }
}
