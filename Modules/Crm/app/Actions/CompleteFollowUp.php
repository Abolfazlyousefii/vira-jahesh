<?php

namespace Modules\Crm\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Crm\Models\FollowUp;
use Modules\Customers\Models\Customer;

final class CompleteFollowUp
{
    public function handle(int $id, ?int $customerId = null, array $result = []): FollowUp
    {
        WorkspaceAccess::check('Crm', 'crm.manage');
        WorkspaceAccess::check('Crm', 'crm.view');
        $visible = FollowUp::visible()->when($customerId !== null, fn ($q) => $q->where('customer_id', $customerId))->findOrFail($id);
        $data = Validator::make($result, [
            'version' => 'nullable|integer|min:1',
            'outcome' => ['sometimes', 'required', Rule::in(array_keys(FollowUpWorkflow::OUTCOMES))], 'result_note' => 'nullable|string|max:3000',
            'next_title' => 'required_with:next_due_date|nullable|string|max:160', 'next_due_date' => 'required_with:next_title|nullable|string|max:10',
        ], [], ['outcome' => 'نتیجه پیگیری', 'result_note' => 'توضیح نتیجه', 'next_title' => 'اقدام بعدی', 'next_due_date' => 'موعد اقدام بعدی'])->validate();
        $data = ['outcome' => $data['outcome'] ?? 'completed', 'result_note' => trim($data['result_note'] ?? ''), 'next_title' => trim($data['next_title'] ?? ''), 'next_due_date' => WorkspaceAccess::digits($data['next_due_date'] ?? '')];
        $workflow = app(FollowUpWorkflow::class);
        $nextDueAt = $data['next_due_date'] !== '' ? $workflow->dueAt($data['next_due_date'], 'next_due_date') : null;
        $hash = hash('sha256', json_encode($data));

        return DB::transaction(function () use ($visible, $id, $customerId, $data, $nextDueAt, $hash, $workflow, $result): FollowUp {
            Customer::whereKey($visible->customer_id)->lockForUpdate()->firstOrFail();
            $task = FollowUp::visible()->when($customerId !== null, fn ($q) => $q->where('customer_id', $customerId))->lockForUpdate()->findOrFail($id);
            if ($task->status === 'done') {
                if ($task->completion_hash !== null && ! hash_equals($task->completion_hash, $hash)) {
                    throw ValidationException::withMessages(['outcome' => 'نتیجه این پیگیری قبلاً ثبت شده است؛ سوابق را تازه کنید.']);
                }

                return $task;
            }
            if (isset($result['version']) && $task->version !== (int) $result['version']) {
                throw ValidationException::withMessages(['outcome' => 'پیگیری تغییر کرده است؛ پنجره نتیجه را دوباره باز کنید.']);
            }
            $before = $workflow->snapshot($task);
            $task->fill(['status' => 'done', 'completed_at' => now(), 'outcome' => $data['outcome'], 'result_note' => $data['result_note'] ?: null, 'completion_hash' => $hash]);
            $task->version++;
            $task->save();
            $next = null;
            if ($nextDueAt !== null) {
                if (! $workflow->canReceive($task->assignee)) {
                    throw ValidationException::withMessages(['next_title' => 'مسئول فعلی فعال نیست؛ ابتدا مسئول پیگیری را اصلاح کنید.']);
                }
                $next = FollowUp::create(['customer_id' => $task->customer_id, 'user_id' => auth()->id(), 'assigned_user_id' => $task->assigned_user_id,
                    'retained_access' => $task->retained_access, 'kind' => $task->kind, 'title' => $data['next_title'], 'due_at' => $nextDueAt, 'parent_follow_up_id' => $task->id]);
                $workflow->log($next->refresh(), 'created', null, ['parent_follow_up_id' => $task->id]);
            }
            $workflow->log($task, 'completed', $before, ['next_follow_up_id' => $next?->id]);

            return $task;
        }, 3);
    }
}
