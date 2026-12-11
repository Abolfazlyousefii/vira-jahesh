<?php

namespace Modules\Crm\Actions;

use App\Support\ModuleAccess;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Crm\Models\FollowUp;
use Morilog\Jalali\Jalalian;

final class DailyFollowUpReminder
{
    public function claim(): ?array
    {
        $user = auth()->user();
        if (! $user?->is_active || ! $user->can('panel.access') || ! $user->can('crm.view') || ! app(ModuleAccess::class)->available('Crm')) {
            return null;
        }

        $today = Carbon::now('Asia/Tehran')->startOfDay();
        $todayUtc = $today->copy()->utc();
        $tomorrowUtc = $today->copy()->addDay()->utc();
        $query = FollowUp::visible()->where('assigned_user_id', $user->id)->where('status', 'open')->where('due_at', '<', $tomorrowUtc);
        $overdue = (clone $query)->where('due_at', '<', $todayUtc)->count();
        $todayCount = (clone $query)->where('due_at', '>=', $todayUtc)->count();

        if ($overdue + $todayCount === 0) {
            return null;
        }

        $inserted = DB::table('crm_followup_reminder_views')->insertOrIgnore([
            'user_id' => $user->id,
            'reminder_date' => $today->toDateString(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        if ($inserted !== 1) {
            return null;
        }

        $items = (clone $query)->with('customer')->orderBy('due_at')->orderBy('id')->limit(6)->get()
            ->map(fn (FollowUp $item) => [
                'title' => $item->title,
                'customer' => $item->customer->name,
                'date' => Jalalian::fromCarbon($item->due_at->timezone('Asia/Tehran'))->format('Y/m/d'),
                'is_overdue' => $item->due_at->lt($todayUtc),
            ])->all();

        return ['today_count' => $todayCount, 'overdue_count' => $overdue, 'total_count' => $todayCount + $overdue, 'items' => $items];
    }
}
