<?php

namespace Modules\Sales\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Core\Support\SalesResponsibilityAccess;

class Proforma extends Model
{
    protected $table = 'sales_proformas';

    protected $guarded = ['id'];

    public const EDITABLE = ['draft', 'returned', 'expired'];

    public const LABELS = [
        'draft' => 'پیش‌نویس', 'pending' => 'در انتظار مالی', 'returned' => 'برگشت برای اصلاح',
        'approved' => 'تبدیل به فاکتور', 'rejected' => 'ردشده', 'canceled' => 'لغوشده', 'expired' => 'رزرو منقضی',
    ];

    protected function casts(): array
    {
        return [
            'version' => 'integer', 'total_toman' => 'integer', 'lines' => 'array',
            'details' => 'array', 'attribution' => 'array', 'history' => 'array', 'expires_at' => 'datetime',
        ];
    }

    public function scopeVisible(Builder $query): Builder
    {
        return app(SalesResponsibilityAccess::class)->scope($query);
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function getNumberAttribute(): string
    {
        return self::numberFor($this->id);
    }

    public static function numberFor(int $id): string
    {
        return 'PF-'.str_pad((string) $id, 5, '0', STR_PAD_LEFT);
    }

    public function getCurrentStatusAttribute(): string
    {
        return $this->status === 'pending' && $this->expires_at->lte(now()) ? 'expired' : $this->status;
    }

    public function getPaymentLabelAttribute(): string
    {
        return match ($this->payment_method) {
            'cash' => 'نقدی', 'card' => 'کارت‌خوان', 'terms' => 'شرایطی',
        };
    }
}
