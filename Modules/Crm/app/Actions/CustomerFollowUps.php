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

        return $this->directoryQuery()->where('customer_id', $customerId);
    }

    public function directoryQuery()
    {
        WorkspaceAccess::check('Crm', 'crm.view');

        return FollowUp::visible();
    }

    public function find(int $customerId, int $id): FollowUp
    {
        return $this->query($customerId)->with(['user:id,name', 'assignee:id,name'])->findOrFail($id);
    }

    public function summary(int $customerId): array
    {
        $open = $this->query($customerId)->where('status', 'open');
        $today = Carbon::now('Asia/Tehran')->startOfDay()->utc();
        $tomorrow = $today->copy()->addDay();

        return [
            'open' => (clone $open)->count(),
            'overdue' => (clone $open)->where('due_at', '<', $today)->count(),
            'today' => (clone $open)->where('due_at', '>=', $today)->where('due_at', '<', $tomorrow)->count(),
            'upcoming' => (clone $open)->where('due_at', '>=', $tomorrow)->count(),
        ];
    }

    public function paginate(int $customerId, string $filter)
    {
        Validator::make(compact('filter'), ['filter' => 'required|in:all,open,done,overdue,today,upcoming'])->validate();

        $today = Carbon::now('Asia/Tehran')->startOfDay()->utc();
        $tomorrow = $today->copy()->addDay();

        return $this->query($customerId)
            ->when($filter === 'open' || in_array($filter, ['overdue', 'today', 'upcoming'], true), fn ($query) => $query->where('status', 'open'))
            ->when($filter === 'done', fn ($query) => $query->where('status', 'done'))
            ->when($filter === 'overdue', fn ($query) => $query->where('due_at', '<', $today))
            ->when($filter === 'today', fn ($query) => $query->where('due_at', '>=', $today)->where('due_at', '<', $tomorrow))
            ->when($filter === 'upcoming', fn ($query) => $query->where('due_at', '>=', $tomorrow))
            ->orderBy('due_at')
            ->orderBy('id')
            ->paginate(10, ['*'], 'followUpsPage');
    }

    public function recent(int $customerId, int $limit = 5)
    {
        return $this->query($customerId)
            ->with(['user:id,name', 'assignee:id,name'])
            ->latest('updated_at')
            ->latest('id')
            ->limit(max(1, min($limit, 10)))
            ->get();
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
