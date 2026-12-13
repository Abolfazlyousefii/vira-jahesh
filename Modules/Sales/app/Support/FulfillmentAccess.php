<?php

namespace Modules\Sales\Support;

use App\Support\ModuleAccess;
use Modules\Core\Support\WorkspaceAccess;

final class FulfillmentAccess
{
    public const DISPATCH = ['title' => 'ارسال و بسته‌بندی فاکتور', 'label' => 'ارسال و بسته‌بندی', 'icon' => 'truck'];

    public const DESKS = [
        'finance' => ['title' => 'بررسی مالی فاکتورها', 'label' => 'بررسی مالی', 'icon' => 'wallet-cards', 'states' => ['finance', 'stopped']],
        'picking' => ['title' => 'جمع‌آوری فاکتور', 'label' => 'جمع‌آوری', 'icon' => 'clipboard-list', 'states' => ['ready', 'collecting']],
        'packing' => ['title' => 'بسته‌بندی فاکتورها', 'label' => 'بسته‌بندی', 'icon' => 'package-open', 'states' => ['packing']],
        'shipping' => ['title' => 'ارسال فاکتورها', 'label' => 'ارسال', 'icon' => 'truck', 'states' => ['shipping', 'shipped']],
    ];

    public static function available(): bool
    {
        return config('vira.fulfillment.enabled') && app(ModuleAccess::class)->available('Sales');
    }

    public static function canView(string $desk): bool
    {
        return self::available() && auth()->user()?->is_active && auth()->user()->can('panel.access')
            && auth()->user()->can('fulfillment-'.$desk.'.view');
    }

    public static function check(string $desk, bool $write = false): void
    {
        abort_unless(isset(self::DESKS[$desk]) && self::available(), 404);
        WorkspaceAccess::check('Sales', 'fulfillment-'.$desk.'.view');
        if ($write) {
            WorkspaceAccess::check('Sales', 'fulfillment-'.$desk.'.manage');
        }
    }

    public static function dispatchStages(): array
    {
        return array_filter([
            'packing' => self::DESKS['packing']['label'],
            'shipping' => self::DESKS['shipping']['label'],
        ], fn ($desk) => self::canView($desk), ARRAY_FILTER_USE_KEY);
    }

    public static function warehouseNavigation(): array
    {
        return [
            ...(self::canView('picking') ? ['picking' => self::DESKS['picking']] : []),
            ...(self::dispatchStages() !== [] ? ['dispatch' => self::DISPATCH] : []),
        ];
    }
}
