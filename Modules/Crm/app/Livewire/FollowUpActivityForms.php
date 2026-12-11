<?php

namespace Modules\Crm\Livewire;

use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Crm\Actions\CompleteFollowUp;
use Modules\Crm\Actions\CustomerFollowUps;
use Modules\Crm\Models\FollowUp;

trait FollowUpActivityForms
{
    #[Locked]
    public ?int $completingFollowUpId = null;

    #[Locked]
    public ?int $completionVersion = null;

    #[Locked]
    public ?int $activityFollowUpId = null;

    #[Locked]
    public int $activityLimit = 20;

    public array $completionForm = ['outcome' => 'completed', 'result_note' => '', 'next_title' => '', 'next_due_date' => ''];

    private function activityRecord(int $id): FollowUp
    {
        $this->guard();
        WorkspaceAccess::check('Crm', 'crm.view');

        return isset($this->customerId)
            ? app(CustomerFollowUps::class)->find($this->customerId, $id)
            : FollowUp::visible()->findOrFail($id);
    }

    public function beginCompletion(int $id): void
    {
        WorkspaceAccess::check('Crm', 'crm.manage');
        $task = $this->activityRecord($id);
        abort_unless($task->status === 'open', 422);
        $this->completionVersion = $task->version;
        $this->completionForm = ['outcome' => 'completed', 'result_note' => '', 'next_title' => '', 'next_due_date' => ''];
        $this->completingFollowUpId = $task->id;
        $this->resetValidation();
        if (property_exists($this, 'showFollowUpDetailModal')) {
            $this->showFollowUpDetailModal = false;
        }
    }

    public function closeCompletion(): void
    {
        $this->completingFollowUpId = null;
        $this->resetValidation();
    }

    public function submitCompletion(): void
    {
        $task = $this->activityRecord($this->completingFollowUpId ?? 0);
        try {
            app(CompleteFollowUp::class)->handle($task->id, isset($this->customerId) ? $this->customerId : null, [...$this->completionForm, 'version' => $this->completionVersion]);
        } catch (ValidationException $exception) {
            $errors = [];
            foreach ($exception->errors() as $key => $messages) {
                $errors['completionForm.'.$key] = $messages;
            }
            throw ValidationException::withMessages($errors);
        }
        $this->completingFollowUpId = null;
        $this->resetValidation();
        $this->notice = 'نتیجه پیگیری ثبت شد.'.(trim($this->completionForm['next_title'] ?? '') !== '' ? ' اقدام بعدی در صف مسئول قرار گرفت.' : '');
    }

    public function showActivity(int $id): void
    {
        $this->activityRecord($id);
        $this->activityFollowUpId = $id;
        $this->activityLimit = 20;
        if (property_exists($this, 'showFollowUpDetailModal')) {
            $this->showFollowUpDetailModal = false;
        }
    }

    public function closeActivity(): void
    {
        $this->activityFollowUpId = null;
    }

    public function loadMoreActivity(): void
    {
        $this->activityRecord($this->activityFollowUpId ?? 0);
        $this->activityLimit += 20;
    }

    #[Computed]
    public function completionTask(): ?FollowUp
    {
        return $this->completingFollowUpId ? $this->activityRecord($this->completingFollowUpId)->load('assignee:id,name') : null;
    }

    #[Computed]
    public function activityTask(): ?FollowUp
    {
        if (! $this->activityFollowUpId) {
            return null;
        }

        return $this->activityRecord($this->activityFollowUpId)->load(['assignee:id,name', 'user:id,name', 'nextFollowUp' => fn ($q) => $q->whereIn('id', FollowUp::visible()->select('id')), 'activities' => fn ($q) => $q->latest('id')->limit($this->activityLimit)])->loadCount('activities');
    }
}
