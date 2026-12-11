<?php

namespace Modules\Crm\Actions;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Modules\Core\Models\Employee;
use Modules\Core\Support\SalesResponsibilityAccess;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Crm\Models\FollowUp;
use Morilog\Jalali\Jalalian;

final class FollowUpWorkflow
{
    public const KINDS = ['task' => 'کار', 'call' => 'تماس', 'meeting' => 'مراجعه / جلسه', 'message' => 'پیام'];

    public const OUTCOMES = ['completed' => 'انجام شد', 'not_reached' => 'پاسخی دریافت نشد', 'not_interested' => 'عدم تمایل مشتری', 'other' => 'سایر'];

    public function dueAt(string $date, string $field): Carbon
    {
        $date = WorkspaceAccess::digits($date);
        try {
            if (! preg_match('/^1[34][0-9]{2}\/[0-9]{2}\/[0-9]{2}$/', $date)) {
                throw new \InvalidArgumentException;
            }
            $jalali = Jalalian::fromFormat('Y/m/d', $date);
            if ($jalali->format('Y/m/d') !== $date) {
                throw new \InvalidArgumentException;
            }

            return Carbon::createFromFormat('!Y-m-d', $jalali->toCarbon()->format('Y-m-d'), 'Asia/Tehran')->utc();
        } catch (\Throwable) {
            throw ValidationException::withMessages([$field => 'تاریخ شمسی معتبر مانند ۱۴۰۵/۰۹/۲۰ وارد کنید.']);
        }
    }

    public function canReceive(?User $user): bool
    {
        return $user && $user->is_active && $user->can('panel.access') && $user->can('crm.view')
            && ! Employee::where('user_id', $user->id)->where('is_active', false)->exists();
    }

    public function assignee(int $id): User
    {
        $ids = app(SalesResponsibilityAccess::class)->userIds();
        abort_unless($ids === null || in_array($id, $ids, true), 403);
        $user = User::find($id);
        if (! $this->canReceive($user)) {
            throw ValidationException::withMessages(['form.assigned_user_id' => 'مسئول باید فعال و دارای دسترسی به پیگیری‌ها باشد.']);
        }

        return $user;
    }

    public function assignees(): Collection
    {
        $ids = app(SalesResponsibilityAccess::class)->userIds();

        return User::where('is_active', true)->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))
            ->with(['roles', 'permissions'])->orderBy('name')->get()->filter(fn ($user) => $this->canReceive($user))->values();
    }

    public function snapshot(FollowUp $task): array
    {
        return [...$task->only(['title', 'note', 'kind', 'assigned_user_id', 'status', 'outcome', 'result_note', 'retained_access']),
            'due_at' => $task->due_at->copy()->utc()->toIso8601String(),
            'assignee_name' => User::whereKey($task->assigned_user_id)->value('name'),
        ];
    }

    public function log(FollowUp $task, string $event, ?array $before = null, array $extra = []): void
    {
        $task->activities()->create(['actor_id' => auth()->id(), 'actor_name' => auth()->user()->name, 'event' => $event,
            'before' => $before, 'after' => [...$this->snapshot($task), ...$extra], 'created_at' => now()]);
    }
}
