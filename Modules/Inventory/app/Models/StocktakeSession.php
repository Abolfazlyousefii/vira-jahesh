<?php

namespace Modules\Inventory\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StocktakeSession extends Model
{
    public const ACTIVE = ['counting', 'review', 'recount'];

    public const STATUSES = [
        'counting' => 'شمارش اول', 'review' => 'بررسی مغایرت', 'recount' => 'بازشماری',
        'closed' => 'قطعی‌شده', 'canceled' => 'لغوشده',
    ];

    public const SCOPES = ['warehouse' => 'کل انبار', 'category' => 'دستهٔ کالا', 'group' => 'همهٔ تنوع‌های کالا', 'sku' => 'یک کالا یا تنوع'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['counter_id' => 'integer', 'recount_id' => 'integer', 'created_by' => 'integer', 'warehouse_id' => 'integer'];
    }

    public function getNumberAttribute(): string
    {
        return 'IC-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereIn('status', self::ACTIVE);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(StocktakeLine::class);
    }

    public function exceptions(): HasMany
    {
        return $this->hasMany(StocktakeException::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(StocktakeEvent::class);
    }

    public function counter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'counter_id');
    }

    public function recountCounter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recount_id');
    }
}
