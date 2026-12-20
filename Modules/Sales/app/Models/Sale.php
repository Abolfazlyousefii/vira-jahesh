<?php

namespace Modules\Sales\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Validation\ValidationException;
use Modules\Core\Models\Employee;
use Modules\Core\Support\SalesResponsibilityAccess;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Inventory\Models\Warehouse;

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
        'invoice_note',
        'visit_location',
        'received_toman',
        'payment_terms_note',
    ];

    protected function casts(): array
    {
        return [
            'issuance_attribution' => 'array',
            'assigned_employee_id' => 'integer',
            'total_toman' => 'integer',
            'visit_location' => 'array',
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

    public function fulfillmentOrder(): HasOne
    {
        return $this->hasOne(FulfillmentOrder::class);
    }

    public function proforma(): HasOne
    {
        return $this->hasOne(Proforma::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function returns(): HasManyThrough
    {
        return $this->hasManyThrough(SaleReturn::class, SaleItem::class);
    }

    public function getInvoiceNumberAttribute(): string
    {
        return self::invoiceNumberFor($this->id);
    }

    public static function invoiceNumberFor(int $id): string
    {
        return str_pad((string) $id, 5, '0', STR_PAD_LEFT);
    }

    public static function idForInvoiceNumber(string $number): ?int
    {
        $number = ltrim(WorkspaceAccess::digits($number), '#');
        if (! ctype_digit($number) || strlen($number) > 18 || (int) $number < 1) {
            return null;
        }

        // The old four-digit numbers remain searchable. Five or more digits are canonical.
        return strlen($number) === 4 && (int) $number >= 4001 ? (int) $number - 4000 : (int) $number;
    }

    public function getIssuanceSellerNameAttribute(): string
    {
        return $this->issuance_attribution === null ? 'ثبت نشده' : ($this->issuance_attribution['employee_name'] ?? 'بدون پروفایل پرسنلی');
    }

    protected static function booted(): void
    {
        static::updating(function (Sale $sale) {
            if ($sale->isDirty('issuance_attribution') || $sale->isDirty('user_id')) {
                throw ValidationException::withMessages(['invoice' => 'انتساب زمان صدور و ثبت‌کنندهٔ فاکتور قابل تغییر نیست.']);
            }
        });
    }

    public function getReceivedTomanAttribute($value): int
    {
        return $value === null ? ($this->payment_method === 'terms' ? 0 : $this->total_toman) : (int) $value;
    }

    public function getBalanceTomanAttribute(): int
    {
        return max(0, $this->total_toman - $this->received_toman);
    }

    public function getPaymentLabelAttribute(): string
    {
        return match ($this->payment_method) {
            'terms' => 'شرایطی · بدون دریافت اولیه', 'card' => 'کارت‌خوان · ثبت دستی', default => 'دریافت نقدی'
        };
    }

    public function getPaymentStatusAttribute(): string
    {
        return $this->balance_toman > 0 ? 'قطعی · شرایطی' : 'قطعی · تسویه‌شده';
    }
}
