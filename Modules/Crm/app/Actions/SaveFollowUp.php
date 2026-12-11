<?php

namespace Modules\Crm\Actions;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Crm\Models\FollowUp;
use Modules\Customers\Actions\CustomerDirectory;
use Modules\Customers\Models\Customer;

final class SaveFollowUp
{
    public function handle(array $form, ?int $id = null): FollowUp
    {
        WorkspaceAccess::check('Crm', 'crm.manage');
        WorkspaceAccess::check('Crm', 'crm.view');
        $existing = $id ? FollowUp::visible()->findOrFail($id) : null;
        if ($existing && (int) ($form['customer_id'] ?? 0) !== (int) $existing->customer_id) {
            throw ValidationException::withMessages(['form.customer_id' => 'مشتری پیگیری ثبت‌شده قابل تغییر نیست؛ پیگیری تازه ثبت کنید.']);
        }
        $form['title'] = is_string($form['title'] ?? null) ? trim($form['title']) : ($form['title'] ?? null);
        $form['kind'] ??= $existing?->kind ?? 'task';
        $form['assigned_user_id'] ??= $existing?->assigned_user_id ?? auth()->id();
        $data = Validator::make(['form' => $form], [
            'form.customer_id' => 'required|integer', 'form.title' => 'required|string|max:160',
            'form.due_date' => 'required|string|max:10', 'form.note' => 'nullable|string|max:3000',
            'form.kind' => ['required', Rule::in(array_keys(FollowUpWorkflow::KINDS))],
            'form.assigned_user_id' => 'required|integer|min:1',
            'form.request_token' => $id ? 'nullable|uuid' : 'required|uuid',
            'form.version' => $id ? 'required|integer|min:1' : 'nullable|integer',
        ], [], ['form.customer_id' => 'مشتری', 'form.title' => 'موضوع پیگیری', 'form.due_date' => 'موعد پیگیری', 'form.note' => 'یادداشت', 'form.kind' => 'نوع ارتباط', 'form.assigned_user_id' => 'مسئول پیگیری', 'form.request_token' => 'شناسه درخواست', 'form.version' => 'نسخه پیگیری'])->validate()['form'];
        $workflow = app(FollowUpWorkflow::class);
        $dueAt = $workflow->dueAt($data['due_date'], 'form.due_date');
        $data['customer_id'] = (int) $data['customer_id'];
        $data['assigned_user_id'] = (int) $data['assigned_user_id'];
        // Unchanged historical assignees are not silently replaced by the editor.
        if (! $existing || $data['assigned_user_id'] !== $existing->assigned_user_id) {
            $workflow->assignee($data['assigned_user_id']);
        }
        $payload = ['customer_id' => $data['customer_id'], 'title' => $data['title'], 'note' => $data['note'] ?? null,
            'kind' => $data['kind'], 'assigned_user_id' => $data['assigned_user_id'], 'due_at' => $dueAt];
        $hash = hash('sha256', json_encode($payload));
        $token = $data['request_token'] ?? null;
        if (! $id && ($repeated = FollowUp::where('request_token', $token)->first())) {
            return $this->repeated($repeated, $hash);
        }
        try {
            return DB::transaction(function () use ($id, $data, $payload, $hash, $token, $workflow): FollowUp {
                // CRM writers lock customer before task, matching transfer lock order.
                Customer::whereKey($data['customer_id'])->lockForUpdate()->firstOrFail();
                $task = $id ? FollowUp::visible()->lockForUpdate()->findOrFail($id) : new FollowUp(['user_id' => auth()->id(), 'request_token' => $token, 'request_hash' => $hash]);
                if (! $task->exists || (int) $task->customer_id !== $data['customer_id'] || ! $task->retained_access) {
                    app(CustomerDirectory::class)->find($data['customer_id']);
                }
                if ($task->exists && $task->status !== 'open') {
                    throw ValidationException::withMessages(['form.title' => 'پیگیری انجام‌شده قابل بازنویسی نیست؛ پیگیری تازه ثبت کنید.']);
                }
                if ($task->exists && $task->version !== (int) $data['version']) {
                    throw ValidationException::withMessages(['form.title' => 'پیگیری تغییر کرده است؛ پنجره را ببندید و دوباره باز کنید.']);
                }
                $before = $task->exists ? $workflow->snapshot($task) : null;
                $reassigned = ! $task->exists || $task->assigned_user_id !== $payload['assigned_user_id'];
                $task->fill($payload);
                if ($reassigned) {
                    $task->retained_access = $task->assigned_user_id !== (int) auth()->id();
                }
                if ($task->exists) {
                    $task->version++;
                }
                $task->save();
                $workflow->log($task, $before === null ? 'created' : 'updated', $before);

                return $task->refresh();
            }, 3);
        } catch (UniqueConstraintViolationException $exception) {
            if ($id || ! ($task = FollowUp::where('request_token', $token)->first())) {
                throw $exception;
            }

            return $this->repeated($task, $hash);
        }
    }

    private function repeated(FollowUp $task, string $hash): FollowUp
    {
        abort_unless((int) $task->user_id === (int) auth()->id() && FollowUp::visible()->whereKey($task->id)->exists(), 403);
        if (! hash_equals($task->request_hash, $hash)) {
            throw ValidationException::withMessages(['form.title' => 'این درخواست قبلاً با اطلاعات دیگری ثبت شده است؛ فرم تازه باز کنید.']);
        }

        return $task;
    }
}
