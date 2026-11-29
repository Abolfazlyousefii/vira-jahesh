<div class="v-workspace v-unified-workspace v-guided-operations v-crm-followups">
    <div class="s-heading crm-followups-heading">
        <div><span class="v-eyebrow">هیچ ارتباطی فراموش نشود</span><h1 tabindex="-1" x-ref="operationsHeading">پیگیری مشتریان</h1><p class="s-muted">کارهای امروز و پیگیری‌های بعدی مشتریان را یک‌جا مدیریت کنید.</p></div>
        @can('crm.manage')<button class="s-btn s-mainbtn" wire:click="create"><i data-lucide="plus"></i> پیگیری جدید</button>@endcan
    </div>
    <x-workspace.feedback :notice="$notice" />
        @if($showForm)
        <form wire:submit="save" class="s-panel v-form-panel" wire:key="followup-form-{{ $editingId ?? 'new' }}">
            <div class="s-panelhead"><h2 tabindex="-1" x-init="$nextTick(() => $el.focus())">{{ $editingId ? 'ویرایش پیگیری' : 'افزودن پیگیری' }}</h2><button type="button" class="s-btn" wire:click="$set('showForm', false)" @click="$refs.operationsHeading.focus()">بستن فرم</button></div>
            <x-workspace.field label="جست‌وجوی مشتری"><input wire:model.live.debounce.300ms="customerSearch" placeholder="نام یا شمارهٔ موبایل…" maxlength="120"></x-workspace.field>
            <div class="v-form-grid">
                <x-workspace.field label="مشتری *" name="form.customer_id"><select wire:model="form.customer_id" required><option value="">انتخاب مشتری — تا ۵۰ نتیجهٔ جست‌وجو</option>@foreach($customers as $customer)<option value="{{ $customer->id }}">{{ $customer->name }} · {{ $customer->mobile }}</option>@endforeach</select></x-workspace.field>
                <x-workspace.field label="تاریخ پیگیری — شمسی *" name="form.due_date" hint="سال/ماه/روز؛ مثال: ۱۴۰۵/۰۸/۲۰"><input wire:model="form.due_date" dir="ltr" maxlength="10" required></x-workspace.field>
            </div>
            <x-workspace.field label="چه کاری باید انجام شود؟ *" name="form.title"><input wire:model="form.title" maxlength="160" placeholder="مثلاً تماس دربارهٔ سفارش جدید" required></x-workspace.field>
            <x-workspace.field label="یادداشت" name="form.note"><textarea wire:model="form.note" rows="3" maxlength="3000"></textarea></x-workspace.field>
            <div class="v-form-footer"><button class="s-btn s-mainbtn" wire:loading.attr="disabled" wire:target="save"><span wire:loading.remove wire:target="save">ذخیرهٔ پیگیری</span><span wire:loading wire:target="save">در حال ذخیره…</span></button><button type="button" class="s-btn" wire:click="$set('showForm', false)" @click="$refs.operationsHeading.focus()">انصراف</button></div>
        </form>
    @endif
    <section class="crm-followup-metrics" aria-label="خلاصه پیگیری‌ها">
        <button type="button" class="crm-metric crm-metric-overdue {{ $bucket === 'overdue' ? 'active' : '' }}" wire:click="selectBucket('overdue')" aria-pressed="{{ $bucket === 'overdue' ? 'true' : 'false' }}"><span class="crm-metric-icon"><i data-lucide="clock-alert"></i></span><span class="crm-metric-copy"><span>عقب‌افتاده</span><strong>{{ number_format($metrics['overdue']) }}</strong></span></button>
        <button type="button" class="crm-metric crm-metric-today {{ $bucket === 'today' ? 'active' : '' }}" wire:click="selectBucket('today')" aria-pressed="{{ $bucket === 'today' ? 'true' : 'false' }}"><span class="crm-metric-icon"><i data-lucide="calendar-days"></i></span><span class="crm-metric-copy"><span>پیگیری امروز</span><strong>{{ number_format($metrics['today']) }}</strong></span></button>
        <button type="button" class="crm-metric crm-metric-future {{ $bucket === 'future' ? 'active' : '' }}" wire:click="selectBucket('future')" aria-pressed="{{ $bucket === 'future' ? 'true' : 'false' }}"><span class="crm-metric-icon"><i data-lucide="calendar-days"></i></span><span class="crm-metric-copy"><span>روزهای آینده</span><strong>{{ number_format($metrics['future']) }}</strong></span></button>
    </section>
    <div class="crm-followups-layout">
        <aside class="s-panel crm-followups-calendar" aria-label="تقویم پیگیری‌ها">
            <div class="crm-calendar-heading"><div><h2>تقویم</h2><span class="s-muted">روزهای دارای پیگیری مشخص‌اند</span></div><div class="crm-calendar-nav">
                <button type="button" class="s-btn s-iconbtn" wire:click="changeCalendarMonth(-1)" aria-label="ماه قبل"><i data-lucide="chevron-right"></i></button>
                <button type="button" class="s-btn s-iconbtn" wire:click="changeCalendarMonth(1)" aria-label="ماه بعد"><i data-lucide="chevron-left"></i></button>
            </div></div>
            <div class="crm-calendar-month">{{ $calendarLabel }}</div>
            <div class="crm-calendar-grid crm-calendar-weekdays" aria-hidden="true">@foreach($calendarWeekdays as $weekday)<span>{{ $weekday }}</span>@endforeach</div>
            <div class="crm-calendar-grid crm-calendar-days">
                @foreach($calendarDays as $cell)
                    @if($cell === null)<span class="crm-calendar-blank" aria-hidden="true"></span>
                    @else
                        <button type="button" class="crm-calendar-day {{ $cell['selected'] ? 'selected' : '' }} {{ $cell['today'] ? 'is-today' : '' }}" wire:key="crm-calendar-{{ $cell['date'] }}" wire:click="selectDate('{{ $cell['date'] }}')" aria-label="انتخاب {{ $cell['date'] }}، {{ $cell['count'] }} پیگیری" aria-pressed="{{ $cell['selected'] ? 'true' : 'false' }}"><span>{{ $cell['day'] }}</span>@if($cell['count'] > 0)<i aria-hidden="true"></i>@endif</button>
                    @endif
                @endforeach
            </div>
            <div class="crm-calendar-footer"><span class="s-muted">@if($selectedDate) تاریخ: <bdi>{{ $selectedDate }}</bdi> @else برای فیلتر یک روز را انتخاب کنید @endif</span><button type="button" class="crm-text-button" wire:click="clearDateSelection">همه تاریخ‌ها</button></div>
        </aside>
        <section class="s-panel crm-followups-list" aria-label="فهرست پیگیری‌ها">
            <div class="crm-list-toolbar">
                <div class="crm-toolbar-top">
                    <div class="crm-scope-tabs" role="group" aria-label="محدوده پیگیری‌ها">
                        @foreach($availableScopes as $availableScope)<button type="button" class="{{ $scope === $availableScope ? 'active' : '' }}" wire:click="setScope('{{ $availableScope }}')" aria-pressed="{{ $scope === $availableScope ? 'true' : 'false' }}">{{ ['mine' => 'من', 'team' => 'تیم من', 'all' => 'همه'][$availableScope] }}</button>@endforeach
                    </div>
                    <div class="crm-status-tabs" role="group" aria-label="وضعیت پیگیری">
                        <button type="button" class="{{ $filter === 'open' ? 'active' : '' }}" wire:click="$set('filter', 'open')" aria-pressed="{{ $filter === 'open' ? 'true' : 'false' }}">باز</button>
                        <button type="button" class="{{ $filter === 'done' ? 'active' : '' }}" wire:click="$set('filter', 'done')" aria-pressed="{{ $filter === 'done' ? 'true' : 'false' }}">انجام‌شده</button>
                        <button type="button" class="{{ $filter === 'all' ? 'active' : '' }}" wire:click="$set('filter', 'all')" aria-pressed="{{ $filter === 'all' ? 'true' : 'false' }}">همه</button>
                    </div>
                </div>
                <label class="crm-followup-search"><i data-lucide="search" aria-hidden="true"></i><span class="v-sr-only">جست‌وجوی پیگیری</span><input wire:model.live.debounce.300ms="search" placeholder="جست‌وجوی عنوان، نام یا شماره مشتری…" type="search" maxlength="160">@if($search !== '')<button type="button" wire:click="$set('search', '')" aria-label="پاک کردن جست‌وجو"><i data-lucide="x"></i></button>@endif</label>
            </div>
            <div class="crm-list-summary"><span>{{ number_format($followups->total()) }} پیگیری</span>@if($selectedDate)<span class="crm-filter-chip">{{ $selectedDate }}</span>@elseif($bucket !== 'all')<span class="crm-filter-chip">{{ ['overdue' => 'عقب‌افتاده', 'today' => 'امروز', 'future' => 'روزهای آینده'][$bucket] }}</span>@endif</div>
            <div class="crm-followup-groups">
                @forelse($followupGroups as $date => $items)
                    <section class="crm-followup-date-group" wire:key="followup-group-{{ $date }}">
                        <div class="crm-date-group-heading"><h3>{{ $groupLabels[$date] ?? $date }}</h3><span>{{ number_format($items->count()) }} مورد</span></div>
                        @foreach($items as $followup)
                            @php $isOverdue = $followup->status === 'open' && $followup->due_at->lt(now('Asia/Tehran')->startOfDay()->utc()); @endphp
                            <article class="crm-followup-row" wire:key="followup-{{ $followup->id }}">
                                <div class="crm-followup-complete">
                                    @if($followup->status === 'done')<span class="crm-complete-mark is-done" aria-label="انجام‌شده"><i data-lucide="check-check"></i></span>
                                    @elseif(auth()->user()->can('crm.manage'))<button type="button" class="crm-complete-mark" wire:click="complete({{ $followup->id }})" wire:loading.attr="disabled" aria-label="تکمیل پیگیری {{ $followup->title }}" title="علامت‌گذاری به‌عنوان انجام‌شده"><i data-lucide="check"></i></button>
                                    @else<span class="crm-complete-mark is-readonly" aria-hidden="true"><i data-lucide="clock"></i></span>@endif
                                </div>
                                <div class="crm-followup-copy"><h3>{{ $followup->title }}</h3><div class="crm-followup-meta"><span><i data-lucide="user-round" aria-hidden="true"></i>{{ $followup->customer->name }}</span>@if($followup->customer->mobile)<bdi>{{ $followup->customer->mobile }}</bdi>@endif @if($scope !== 'mine' && $followup->user)<span class="crm-followup-owner">مسئول: {{ $followup->user->name }}</span>@endif</div>@if($followup->note)<p class="crm-followup-note">{{ $followup->note }}</p>@endif</div>
                                <div class="crm-followup-actions">
                                    @if($followup->status === 'done')<span class="crm-followup-state is-done">انجام‌شده</span>@elseif($isOverdue)<span class="crm-followup-state is-overdue">عقب‌افتاده</span>@else<span class="crm-followup-state">باز</span>@endif
                                    @can('crm.manage')<button type="button" class="crm-edit-followup" wire:click="edit({{ $followup->id }})" aria-label="ویرایش پیگیری {{ $followup->title }}" title="ویرایش"><i data-lucide="pencil"></i></button>@endcan
                                </div>
                            </article>
                        @endforeach
                    </section>
                @empty
                    <x-workspace.empty title="پیگیری‌ای در این فهرست نیست" description="برای مشتری، یک کار و تاریخ مشخص ثبت کنید." icon="contact-round" />
                @endforelse
            </div>
            <div class="crm-followup-pagination">{{ $followups->links() }}</div>
        </section>
    </div>
</div>