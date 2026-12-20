<?php

namespace Modules\Accounting\Providers;

use App\Support\ModuleServiceProvider;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Actions\ChequeBook;
use Modules\Accounting\Actions\Ledger;
use Modules\Accounting\Support\AccountingAccess;
use Modules\Core\Dashboard\WidgetRegistry;

final class AccountingServiceProvider extends ModuleServiceProvider
{
    protected string $module = 'Accounting';

    public function boot(): void
    {
        parent::boot();
        $this->callAfterResolving(WidgetRegistry::class, function (WidgetRegistry $registry): void {
            $registry->register(
                'accounting.drafts', 'اسناد در انتظار ثبت', 'Accounting', 'accounting.view',
                'core::dashboard.widgets.metric', function (): array {
                    AccountingAccess::check();
                    $today = now('Asia/Tehran')->toDateString();
                    $year = DB::table('accounting_years')->where('book_id', 1)
                        ->where('starts_on', '<=', $today)->where('ends_on', '>=', $today)->first();
                    if (! $year) {
                        return ['value' => null, 'description' => 'سال مالی جاری تعریف نشده است.'];
                    }

                    return [
                        'value' => app(Ledger::class)->journals($year->id)->where('status', 'draft')->count(),
                        'unit' => 'سند', 'description' => 'پیش‌نویس‌های دفتر · '.$year->name,
                        'route' => 'panel.accounting.journals', 'parameters' => ['year' => $year->id, 'status' => 'draft'],
                        'label' => 'مشاهدهٔ پیش‌نویس‌ها',
                    ];
                }, priority: 200, defaultVisible: false
            );
            $registry->register(
                'accounting.due', 'چک‌های سررسیدشده', 'Accounting', ['accounting.view', 'accounting-cheques.view'],
                'core::dashboard.widgets.metric', fn (): array => [
                    'value' => app(ChequeBook::class)->query()->whereIn('c.state', ChequeBook::OPEN)
                        ->where('c.due', '<=', now('Asia/Tehran')->toDateString())->count(),
                    'unit' => 'چک', 'description' => 'چک‌های باز با سررسید امروز و روزهای قبل',
                    'route' => 'panel.accounting.cheques', 'parameters' => ['due' => 'today'],
                    'label' => 'مشاهدهٔ چک‌ها',
                ], priority: 210, defaultVisible: false
            );
        });
    }
}
