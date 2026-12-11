@php
    $assignees = app(\Modules\Crm\Actions\FollowUpWorkflow::class)->assignees();
    $selectedAssignee = data_get($this, $model.'.assigned_user_id', auth()->id());
@endphp
<div class="crm-cycle-grid">
    <label class="crm-cycle-field">نوع ارتباط
        <select wire:model="{{ $model }}.kind" aria-label="نوع ارتباط">
            @foreach(\Modules\Crm\Actions\FollowUpWorkflow::KINDS as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
        </select>
        @error($model.'.kind')<small class="crm-cycle-error">{{ $message }}</small>@enderror
    </label>
    <label class="crm-cycle-field">مسئول پیگیری
        <select wire:model="{{ $model }}.assigned_user_id" aria-label="مسئول پیگیری">
            @unless($assignees->contains('id', (int) $selectedAssignee))<option value="{{ $selectedAssignee }}">مسئول فعلی · خارج از گزینه‌های فعال</option>@endunless
            @foreach($assignees as $assignee)<option value="{{ $assignee->id }}">{{ $assignee->name }}{{ $assignee->id === auth()->id() ? ' · من' : '' }}</option>@endforeach
        </select>
        @error($model.'.assigned_user_id')<small class="crm-cycle-error">{{ $message }}</small>@enderror
    </label>
</div>
