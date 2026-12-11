<?php

namespace Modules\Crm\Actions;

use App\Support\ModuleAccess;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Modules\Core\Models\Employee;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Crm\Models\FollowUp;
use Modules\Customers\Actions\CustomerDirectory;

final class TransferCustomerFollowUps
{
    public function preview(array $customerIds): array
    {
        WorkspaceAccess::check('Customers', 'customers.manage');
        if ($customerIds === [] || ! Schema::hasTable('follow_ups')) {
            return ['count' => 0, 'blocked' => null];
        }
        abort_unless(app(CustomerDirectory::class)->visible()->whereKey($customerIds)->count() === count($customerIds), 404);
        $count = FollowUp::whereIn('customer_id', $customerIds)->where('status', 'open')->count();
        if ($count === 0) {
            return ['count' => 0, 'blocked' => null];
        }
        if (! app(ModuleAccess::class)->available('Crm') || ! auth()->user()->can('crm.view') || ! auth()->user()->can('crm.manage')) {
            return ['count' => null, 'blocked' => 'برای تعیین تکلیف پیگیری‌های باز، ماژول ارتباطات و مجوز مدیریت پیگیری لازم است.'];
        }
        if (FollowUp::visible()->whereIn('customer_id', $customerIds)->where('status', 'open')->count() !== $count) {
            return ['count' => null, 'blocked' => 'برخی پیگیری‌ها خارج از محدودهٔ مسئولیت شماست؛ انتقال باید توسط مدیر مجاز انجام شود.'];
        }

        return ['count' => $count, 'blocked' => null];
    }

    /** Caller holds all customer locks inside the same transaction. No customer or Sales data is changed here. */
    public function apply(array $customerIds, Employee $target, ?string $policy, int $documentId): int
    {
        WorkspaceAccess::check('Customers', 'customers.manage');
        if (! Schema::hasTable('follow_ups')) {
            return 0;
        }
        // A locking/current read is essential here: an earlier UI or repeatable-read snapshot
        // can miss a task committed while this transfer was waiting for its customer lock.
        $tasks = FollowUp::whereIn('customer_id', $customerIds)->where('status', 'open')->orderBy('id')->lockForUpdate()->get();
        if ($tasks->isEmpty()) {
            return 0;
        }
        if (! app(ModuleAccess::class)->available('Crm') || ! auth()->user()->can('crm.view') || ! auth()->user()->can('crm.manage')) {
            throw ValidationException::withMessages(['followUpPolicy' => 'برای تعیین تکلیف پیگیری‌های باز، ماژول ارتباطات و مجوز مدیریت پیگیری لازم است.']);
        }
        if (FollowUp::visible()->whereKey($tasks->modelKeys())->lockForUpdate()->get(['id'])->count() !== $tasks->count()) {
            throw ValidationException::withMessages(['followUpPolicy' => 'برخی پیگیری‌ها خارج از محدودهٔ مسئولیت شماست؛ انتقال باید توسط مدیر مجاز انجام شود.']);
        }
        if (! in_array($policy, ['transfer', 'retain'], true)) {
            throw ValidationException::withMessages(['followUpPolicy' => 'تکلیف پیگیری‌های باز را صریحاً انتخاب کنید.']);
        }
        WorkspaceAccess::check('Crm', 'crm.manage');
        $workflow = app(FollowUpWorkflow::class);
        if ($policy === 'transfer' && ! $workflow->canReceive($target->user)) {
            throw ValidationException::withMessages(['followUpPolicy' => 'مسئول مقصد باید حساب فعال و دسترسی پیگیری داشته باشد.']);
        }
        foreach ($tasks as $task) {
            if ($policy === 'retain' && ! $workflow->canReceive($task->assignee)) {
                throw ValidationException::withMessages(['followUpPolicy' => 'یکی از مسئولان فعلی دسترسی فعال ندارد؛ واگذاری به مسئول جدید را انتخاب کنید.']);
            }
            $before = $workflow->snapshot($task);
            $task->assigned_user_id = $policy === 'transfer' ? $target->user_id : $task->assigned_user_id;
            $task->retained_access = $policy === 'retain';
            $task->version++;
            $task->save();
            $workflow->log($task, 'customer_transfer', $before, ['transfer_document_id' => $documentId, 'policy' => $policy]);
        }

        return $tasks->count();
    }
}
