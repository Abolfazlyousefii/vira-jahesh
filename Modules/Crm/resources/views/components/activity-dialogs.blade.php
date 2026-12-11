@if($this->completionTask)
    <div wire:key="crm-completion-{{ $completingFollowUpId }}" x-data="{ opener: document.activeElement, destroy() { if(this.opener?.isConnected) this.opener.focus(); } }" x-init="$nextTick(() => $refs.completion.showModal())">
        <dialog data-commerce-dialog class="crm-cycle-dialog" wire:ignore.self x-ref="completion" aria-labelledby="crm-completion-title" @close="$wire.closeCompletion(); if(opener?.isConnected) opener.focus()" @click="if ($event.target === $el) $el.close()">
            <header class="crm-cycle-head"><div><span class="crm-cycle-eyebrow">پایان کار و قدم بعد</span><h2 id="crm-completion-title">ثبت نتیجه پیگیری</h2></div><button type="button" class="crm-cycle-close" @click="$refs.completion.close()" aria-label="بستن ثبت نتیجه"><i data-lucide="x"></i></button></header>
            <form wire:submit="submitCompletion">
                <div class="crm-cycle-body">
                    @if($errors->any())<p class="crm-cycle-error" data-commerce-dialog-error tabindex="-1" role="alert">{{ $errors->first() }}</p>@endif
                    <div class="crm-cycle-context"><strong>{{ $this->completionTask->title }}</strong><span>مسئول: {{ $this->completionTask->assignee?->name ?? 'تعیین نشده' }}</span></div>
                    <label class="crm-cycle-field">نتیجه پیگیری
                        <select wire:model="completionForm.outcome" autofocus>@foreach(\Modules\Crm\Actions\FollowUpWorkflow::OUTCOMES as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select>
                        @error('completionForm.outcome')<small class="crm-cycle-error">{{ $message }}</small>@enderror
                    </label>
                    <label class="crm-cycle-field">توضیح نتیجه <small>اختیاری</small><textarea wire:model="completionForm.result_note" rows="3" maxlength="3000" placeholder="چه اتفاقی افتاد؟"></textarea>@error('completionForm.result_note')<small class="crm-cycle-error">{{ $message }}</small>@enderror</label>
                    <fieldset class="crm-cycle-next"><legend>اقدام بعدی <small>اختیاری</small></legend><p>با همین مسئول و برای همین مشتری، در صف کار ثبت می‌شود.</p>
                        <label class="crm-cycle-field">موضوع اقدام بعدی<input wire:model="completionForm.next_title" maxlength="160" placeholder="مثلاً ارسال پیشنهاد قیمت">@error('completionForm.next_title')<small class="crm-cycle-error">{{ $message }}</small>@enderror</label>
                        <label class="crm-cycle-field">موعد بعدی — شمسی<input wire:model="completionForm.next_due_date" dir="ltr" inputmode="numeric" maxlength="10" placeholder="سال/ماه/روز">@error('completionForm.next_due_date')<small class="crm-cycle-error">{{ $message }}</small>@enderror</label>
                    </fieldset>
                </div>
                <footer class="crm-cycle-footer"><button type="button" class="s-btn" @click="$refs.completion.close()">انصراف</button><button type="submit" class="s-btn s-mainbtn" wire:loading.attr="disabled" wire:target="submitCompletion"><span wire:loading.remove wire:target="submitCompletion">ثبت نتیجه</span><span wire:loading wire:target="submitCompletion">در حال ثبت…</span></button></footer>
            </form>
        </dialog>
    </div>
@endif
@if($this->activityTask)
    @php($activityTask = $this->activityTask)
    <div wire:key="crm-activity-{{ $activityFollowUpId }}" x-data="{ opener: document.activeElement, destroy() { if(this.opener?.isConnected) this.opener.focus(); } }" x-init="$nextTick(() => $refs.activity.showModal())">
        <dialog data-commerce-dialog class="crm-cycle-dialog" wire:ignore.self x-ref="activity" aria-labelledby="crm-activity-title" @close="$wire.closeActivity(); if(opener?.isConnected) opener.focus()" @click="if ($event.target === $el) $el.close()">
            <header class="crm-cycle-head"><div><span class="crm-cycle-eyebrow">{{ $activityTask->title }}</span><h2 id="crm-activity-title">سابقه و نتیجه پیگیری</h2></div><button type="button" class="crm-cycle-close" @click="$refs.activity.close()" aria-label="بستن سوابق"><i data-lucide="x"></i></button></header>
            <div class="crm-cycle-body">
                    @if($errors->any())<p class="crm-cycle-error" data-commerce-dialog-error tabindex="-1" role="alert">{{ $errors->first() }}</p>@endif
                <dl class="crm-cycle-summary"><div><dt>ثبت‌کننده</dt><dd>{{ $activityTask->user?->name }}</dd></div><div><dt>مسئول فعلی</dt><dd>{{ $activityTask->assignee?->name }}</dd></div><div><dt>نتیجه</dt><dd>{{ \Modules\Crm\Actions\FollowUpWorkflow::OUTCOMES[$activityTask->outcome] ?? ($activityTask->status === 'done' ? 'انجام‌شده · سابقه قدیمی' : 'در انتظار انجام') }}</dd></div></dl>
                @if($activityTask->result_note)<p class="crm-cycle-context">{{ $activityTask->result_note }}</p>@endif
                @if($activityTask->nextFollowUp)<button type="button" class="s-btn" wire:click="showActivity({{ $activityTask->nextFollowUp->id }})">اقدام بعدی: {{ $activityTask->nextFollowUp->title }}</button>@endif
                <ol class="crm-cycle-timeline">
                    @forelse($activityTask->activities as $activity)
                        <li wire:key="crm-activity-row-{{ $activity->id }}"><div><strong>{{ ['created' => 'ثبت پیگیری', 'updated' => 'ویرایش پیگیری', 'completed' => 'ثبت نتیجه', 'customer_transfer' => 'تعیین مسئول در انتقال مشتری'][$activity->event] ?? 'تغییر پیگیری' }}</strong><time dir="ltr">{{ \Morilog\Jalali\Jalalian::fromCarbon($activity->created_at->copy()->timezone('Asia/Tehran'))->format('Y/m/d H:i') }}</time></div><p>{{ $activity->actor_name }}</p>
                            @if($activity->event === 'customer_transfer')<p>{{ ($activity->after['policy'] ?? '') === 'transfer' ? 'واگذاری پیگیری به مسئول جدید مشتری' : 'ادامه با مسئول قبلی؛ دسترسی محدود به همین پیگیری' }}</p>@endif
                            @if($activity->before && ($activity->before['assignee_name'] ?? null) !== ($activity->after['assignee_name'] ?? null))<p>مسئول: {{ $activity->before['assignee_name'] ?? '—' }} ← {{ $activity->after['assignee_name'] ?? '—' }}</p>@endif
                            @if($activity->before && ($activity->before['due_at'] ?? '') !== ($activity->after['due_at'] ?? ''))<p>موعد: <bdi>{{ \Morilog\Jalali\Jalalian::fromCarbon(\Illuminate\Support\Carbon::parse($activity->before['due_at'])->timezone('Asia/Tehran'))->format('Y/m/d') }}</bdi> ← <bdi>{{ \Morilog\Jalali\Jalalian::fromCarbon(\Illuminate\Support\Carbon::parse($activity->after['due_at'])->timezone('Asia/Tehran'))->format('Y/m/d') }}</bdi></p>@endif
                            @if($activity->before && ($activity->before['title'] ?? '') !== ($activity->after['title'] ?? ''))<p>موضوع: {{ $activity->before['title'] }} ← {{ $activity->after['title'] }}</p>@endif
                            @if($activity->before && ($activity->before['note'] ?? '') !== ($activity->after['note'] ?? ''))<details><summary>تغییر یادداشت</summary><p>قبل: {{ $activity->before['note'] ?: '—' }}</p><p>بعد: {{ $activity->after['note'] ?: '—' }}</p></details>@endif
                            @if($activity->event === 'completed')<p>{{ \Modules\Crm\Actions\FollowUpWorkflow::OUTCOMES[$activity->after['outcome'] ?? ''] ?? 'انجام شد' }}@if($activity->after['next_follow_up_id'] ?? null) · اقدام بعدی ثبت شد@endif</p>@endif
                        </li>
                    @empty<li>برای سوابق قدیمی، تاریخچهٔ تغییرات ثبت نشده است.</li>@endforelse
                </ol>
                @if($activityTask->activities_count > $activityLimit)<button type="button" class="s-btn" wire:click="loadMoreActivity" wire:loading.attr="disabled">سوابق قدیمی‌تر</button>@endif
            </div>
            <footer class="crm-cycle-footer"><button type="button" class="s-btn" @click="$refs.activity.close()">بستن</button></footer>
        </dialog>
    </div>
@endif
