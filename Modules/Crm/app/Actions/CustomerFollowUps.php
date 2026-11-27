<?php

namespace Modules\Crm\Actions;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Crm\Models\FollowUp;
use Modules\Customers\Actions\CustomerDirectory;
use Morilog\Jalali\Jalalian;

final class CustomerFollowUps
{
    private function query(int $customerId)
    {
        WorkspaceAccess::check('Customers', 'customers.view');
        WorkspaceAccess::check('Crm', 'crm.view');
        app(CustomerDirectory::class)->find($customerId);

        return FollowUp::where('customer_id', $customerId);
    }

    public function summary(int $customerId): array
    {
        $query = $this->query($customerId)->where('status', 'open');

        return ['open' => (clone $query)->count(), 'overdue' => $query->where('due_at', '<', now('Asia/Tehran')->startOfDay()->utc())->count()];
    }

    public function paginate(int $customerId, string $filter)
    {
        Validator::make(compact('filter'), ['filter' => 'required|in:all,open,done'])->validate();

        return $this->query($customerId)->when($filter !== 'all', fn ($q) => $q->where('status', $filter))->orderBy('due_at')->orderBy('id')->paginate(10, ['*'], 'followUpsPage');
    }

    public function calendar(int $customerId, int $year, int $month, int $day, string $filter): array
    {
        Validator::make(compact('year', 'month', 'day', 'filter'), ['year' => 'integer|between:1300,1499', 'month' => 'integer|between:1,12', 'day' => 'integer|between:1,31', 'filter' => 'in:all,open,done'])->validate();
        $date = Jalalian::fromFormat('Y/m/d', sprintf('%04d/%02d/01', $year, $month))->toCarbon();
        $start = Carbon::createFromFormat('!Y-m-d', $date->format('Y-m-d'), 'Asia/Tehran');
        $next = Jalalian::fromFormat('Y/m/d', sprintf('%04d/%02d/01', $month === 12 ? $year + 1 : $year, $month === 12 ? 1 : $month + 1))->toCarbon();
        $end = Carbon::createFromFormat('!Y-m-d', $next->format('Y-m-d'), 'Asia/Tehran');
        $days = (int) $start->diffInDays($end);
        $day = min($day, $days);
        $query = $this->query($customerId)->when($filter !== 'all', fn ($q) => $q->where('status', $filter));
        $countsQuery = (clone $query)->where('due_at', '>=', $start->copy()->utc())->where('due_at', '<', $end->copy()->utc());
        for ($d = 1; $d <= $days; $d++) {
            $from = $start->copy()->addDays($d - 1)->utc();
            $to = $start->copy()->addDays($d)->utc();
            $countsQuery->selectRaw('COUNT(CASE WHEN due_at >= ? AND due_at < ? THEN 1 END) AS day_'.$d, [$from, $to]);
        }
        $counts = $countsQuery->first()->getAttributes();
        $items = $query->where('due_at', '>=', $start->copy()->addDays($day - 1)->utc())->where('due_at', '<', $start->copy()->addDays($day)->utc())->orderBy('due_at')->orderBy('id')->paginate(8, ['*'], 'calendarPage');

        return ['days' => $days, 'offset' => ($start->dayOfWeek + 1) % 7, 'counts' => $counts, 'items' => $items, 'day' => $day];
    }
}
