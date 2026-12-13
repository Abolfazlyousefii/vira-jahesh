<?php

namespace Modules\Customers\Actions;

use App\Support\ModuleAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Modules\Core\Actions\PartyWorkspaceAccess;
use Modules\Core\Models\Party;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Crm\Actions\CustomerFollowUps;
use Modules\Sales\Actions\CustomerSalesHistory;
use Morilog\Jalali\Jalalian;

final class MyCustomersDirectory
{
    public function canSee(string $module): bool
    {
        return app(ModuleAccess::class)->available($module) && auth()->user()->can(strtolower($module).'.view');
    }

    public function query(array $filters): Builder
    {
        WorkspaceAccess::check('Customers', 'customers.view');
        $canSales = $this->canSee('Sales');
        $canCrm = $this->canSee('Crm');
        $query = app(CustomerDirectory::class)->search($filters['search'] ?? '')->with('assignedEmployee:id,name');
        if (Party::supportsProfile('customers') && app(PartyWorkspaceAccess::class)->ready()) {
            $query->whereNotExists(fn ($q) => $q->selectRaw('1')->from('party_profiles')->whereColumn('party_profiles.party_id', 'customers.party_id')->whereNotNull('archived_at'));
        }

        if (($filters['province'] ?? '') !== '') {
            $query->where('province', ($filters['province'] ?? ''));
        }

        if ($canSales) {
            $sales = app(CustomerSalesHistory::class)->directoryQuery()->whereColumn('sales.customer_id', 'customers.id');
            $query->addSelect(['last_sale_at' => (clone $sales)->select('created_at')->latest('id')->limit(1), 'visible_sale_count' => (clone $sales)->selectRaw('count(*)')]);
            if (($filters['purchase'] ?? 'all') === 'with_sales') {
                $query->whereExists((clone $sales)->selectRaw('1')->toBase());
            } elseif (($filters['purchase'] ?? 'all') === 'without_sales') {
                $query->whereNotExists((clone $sales)->selectRaw('1')->toBase());
            }
            if (($filters['from'] ?? '') !== '' || ($filters['to'] ?? '') !== '') {
                $from = ($filters['from'] ?? '') !== '' ? $this->date(($filters['from'] ?? ''), 'purchaseFrom')->utc() : null;
                $to = ($filters['to'] ?? '') !== '' ? $this->date(($filters['to'] ?? ''), 'purchaseTo')->addDay()->utc() : null;
                $query->whereExists((clone $sales)->selectRaw('1')
                    ->when($from, fn ($q) => $q->where('created_at', '>=', $from))
                    ->when($to, fn ($q) => $q->where('created_at', '<', $to))->toBase());
            }
        }
        if ($canCrm) {
            $open = app(CustomerFollowUps::class)->directoryQuery()->whereColumn('follow_ups.customer_id', 'customers.id')->where('status', 'open');
            $query->addSelect([
                'next_follow_up_at' => (clone $open)->select('due_at')->orderBy('due_at')->orderBy('id')->limit(1),
                'next_follow_up_title' => (clone $open)->select('title')->orderBy('due_at')->orderBy('id')->limit(1),
            ]);
            if (($filters['followup'] ?? 'all') !== 'all') {
                $todayStart = now('Asia/Tehran')->startOfDay()->utc();
                $tomorrowStart = $todayStart->copy()->addDay();
                $overdue = (clone $open)->selectRaw('1')->where('due_at', '<', $todayStart)->toBase();
                $today = (clone $open)->selectRaw('1')->where('due_at', '>=', $todayStart)->where('due_at', '<', $tomorrowStart)->toBase();
                $future = (clone $open)->selectRaw('1')->where('due_at', '>=', $tomorrowStart)->toBase();
                match (($filters['followup'] ?? 'all')) {
                    'overdue' => $query->whereExists($overdue),
                    'today' => $query->whereNotExists($overdue)->whereExists($today),
                    'upcoming' => $query->whereNotExists($overdue)->whereNotExists($today)->whereExists($future),
                    'none' => $query->whereNotExists((clone $open)->selectRaw('1')->toBase()),
                    default => null,
                };
            }
        }

        return $query;
    }

    public function date(string $date, string $field): Carbon
    {
        $date = WorkspaceAccess::digits($date);

        try {
            $jalali = Jalalian::fromFormat('Y/m/d', $date);

            if ($jalali->format('Y/m/d') !== $date) {
                throw new \InvalidArgumentException;
            }
        } catch (\Throwable) {
            throw ValidationException::withMessages([$field => 'تاریخ شمسی معتبر وارد کنید.']);
        }

        return Carbon::createFromFormat('!Y-m-d', $jalali->toCarbon()->format('Y-m-d'), 'Asia/Tehran');
    }
}
