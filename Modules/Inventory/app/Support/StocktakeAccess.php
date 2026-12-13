<?php

namespace Modules\Inventory\Support;

use App\Models\User;
use App\Support\ModuleAccess;
use Illuminate\Database\Eloquent\Builder;
use Modules\Inventory\Models\StocktakeSession;

final class StocktakeAccess
{
    public const SECTIONS = [
        'stocktake-session' => 'مدیریت جلسات انبارگردانی',
        'stocktake-count' => 'شمارش انبار',
        'stocktake-review' => 'بررسی و تأیید انبارگردانی',
    ];

    public static function available(): bool
    {
        return config('vira.stocktake.enabled') && app(ModuleAccess::class)->available('Inventory');
    }

    public static function allows(string $area, bool $write = false, ?User $user = null): bool
    {
        $user ??= auth()->user();

        return self::available() && $user?->is_active && $user->can('panel.access')
            && $user->can('stocktake-'.$area.'.view') && (! $write || $user->can('stocktake-'.$area.'.manage'));
    }

    public static function canEnter(): bool
    {
        return self::allows('session') || self::allows('count') || self::allows('review');
    }

    public static function check(?string $area = null, bool $write = false): void
    {
        abort_unless(self::available(), 404);
        abort_unless($area ? self::allows($area, $write) : self::canEnter(), 403);
    }

    public static function sessions(): Builder
    {
        self::check();

        return StocktakeSession::query()->unless(self::allows('session') || self::allows('review'), function (Builder $query): void {
            $query->where(fn (Builder $query) => $query->where('counter_id', auth()->id())->orWhere('recount_id', auth()->id()));
        });
    }

    public static function mayReview(StocktakeSession $session): bool
    {
        return self::allows('review') && ! in_array(auth()->id(), [$session->counter_id, $session->recount_id], true);
    }

    public static function round(StocktakeSession $session): ?int
    {
        return match (true) {
            $session->status === 'counting' && $session->counter_id === auth()->id() => 1,
            $session->status === 'recount' && $session->recount_id === auth()->id() => 2,
            default => null,
        };
    }

    public static function counters(): Builder
    {
        return User::query()->where('is_active', true)->permission('panel.access')
            ->whereIn('id', User::query()->permission('stocktake-count.view')->select('id'))
            ->whereIn('id', User::query()->permission('stocktake-count.manage')->select('id'));
    }
}
