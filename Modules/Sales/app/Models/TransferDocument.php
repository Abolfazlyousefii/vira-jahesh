<?php

namespace Modules\Sales\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Core\Models\Employee;

class TransferDocument extends Model
{
    public const TYPE_CUSTOMERS = 'customers';

    public const TYPE_SALES = 'sales';

    protected $fillable = [
        'document_number',
        'type',
        'to_employee_id',
        'to_employee_name',
        'created_by',
        'reason',
    ];

    public function targetEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'to_employee_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function customers(): HasMany
    {
        return $this->hasMany(TransferDocumentCustomer::class);
    }

    public function sales(): HasMany
    {
        return $this->hasMany(TransferDocumentSale::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(TransferDocumentAttachment::class);
    }
}
