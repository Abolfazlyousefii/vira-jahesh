<div class="commerce-surface v-workspace v-unified-workspace v-guided-operations v-crm-followups">
    <x-commerce.heading :title="\Modules\Crm\Livewire\FollowUpsPage::TITLE" description="کارهای امروز و پیگیری‌های بعدی مشتریان را یک‌جا مدیریت کنید." icon="calendar-days" focus-ref="operationsHeading">
        @can('crm.manage')<button type="button" class="s-btn s-mainbtn" wire:click="create"><i data-lucide="plus"></i> پیگیری جدید</button>@endcan
    </x-commerce.heading>
    <x-workspace.feedback :notice="$notice" />
    <x-commerce.loading target="search,setScope,selectBucket,changeCalendarMonth,selectDate,clearDateSelection,filter,scope,bucket" />

    @if($showForm)
        <div x-data="{ opener: document.activeElement, destroy() { if(this.opener?.isConnected) this.opener.focus(); } }" x-init="$nextTick(() => $refs.followup.showModal())">
            <dialog data-commerce-dialog class="crm-followup-modal" wire:ignore.self x-ref="followup" aria-labelledby="crm-followup-modal-title" @close="$wire.closeForm(); if(opener?.isConnected) opener.focus()" @click="if ($event.target === $el) $el.close()" wire:key="followup-modal-{{ $editingId ?? 'new' }}">
                <header class="crm-followup-modal-head">
                    <span class="crm-followup-modal-icon"><i data-lucide="{{ $editingId ? 'pencil' : 'plus' }}"></i></span>
                    <div class="crm-followup-modal-heading">
                        <h2 id="crm-followup-modal-title">{{ $editingId ? 'ویرایش پیگیری' : 'ثبت پیگیری جدید' }}</h2>
                        <p>مشتری را پیدا کنید و جزئیات پیگیری را وارد کنید.</p>
                    </div>
                    <button type="button" class="crm-followup-modal-close" @click="$refs.followup.close()" aria-label="بستن پنجره"><i data-lucide="x"></i></button>
                </header>

                <form wire:submit="save" class="crm-followup-modal-form">
                    <div class="crm-followup-modal-body">
                    @if($errors->any())<p class="crm-cycle-error" data-commerce-dialog-error tabindex="-1" role="alert">{{ $errors->first() }}</p>@endif
                        <div class="crm-followup-field">
                            <label for="crm-customer-search">مشتری <em>*</em></label>
                            @if($selectedCustomer)
                                <div class="crm-selected-customer">
                                    <span class="crm-selected-customer-icon"><i data-lucide="user-round"></i></span>
                                    <span class="crm-selected-customer-copy">
                                        <strong>{{ $selectedCustomer->name }}</strong>
                                        <small><bdi>{{ $selectedCustomer->mobile }}</bdi> <span>·</span> شناسه {{ number_format($selectedCustomer->id) }}</small>
                                    </span>
                                    @unless($editingId)<button type="button" wire:click="clearSelectedCustomer">تغییر مشتری</button>@endunless
                                </div>
                            @else
                                <div class="crm-customer-picker">
                                    <div class="crm-customer-search-wrap">
                                        <i class="crm-customer-search-icon" data-lucide="search" aria-hidden="true"></i>
                                        <input
                                            id="crm-customer-search"
                                            type="text"
                                            wire:model.live.debounce.300ms="customerSearch"
                                            placeholder="جست‌وجوی نام، شماره موبایل یا شناسه مشتری"
                                            autocomplete="off"
                                            maxlength="120"
                                            role="combobox"
                                            aria-autocomplete="list"
                                            aria-controls="crm-customer-search-results"
                                            aria-expanded="{{ $canSearchCustomers && !$selectedCustomer ? 'true' : 'false' }}"
                                            x-init="$nextTick(() => $el.focus())"
                                        >
                                        @if($customerSearch !== '')
                                            <button type="button" class="crm-customer-search-clear" wire:click="clearCustomerSearch" aria-label="پاک کردن جست‌وجو"><i data-lucide="x"></i></button>
                                        @endif
                                        <span class="crm-customer-search-loading" wire:loading wire:target="customerSearch"><i data-lucide="loader-circle"></i></span>
                                    </div>
                                    @if($canSearchCustomers)
                                        <div class="crm-customer-search-results" id="crm-customer-search-results" role="listbox" aria-label="نتایج جست‌وجوی مشتری">
                                            @forelse($customerOptions as $customer)
                                                <button type="button" class="crm-customer-option" wire:key="crm-customer-option-{{ $customer->id }}" wire:click="selectCustomer({{ $customer->id }})" role="option">
                                                    <span class="crm-customer-option-icon"><i data-lucide="user-round"></i></span>
                                                    <span class="crm-customer-option-copy">
                                                        <strong>{{ $customer->name }}</strong>
                                                        <small><bdi>{{ $customer->mobile }}</bdi></small>
                                                    </span>
                                                    <span class="crm-customer-option-code">شناسه {{ number_format($customer->id) }}</span>
                                                </button>
                                            @empty
                                                <div class="crm-customer-search-empty"><i data-lucide="search-x"></i><span>مشتری‌ای با این مشخصات پیدا نشد.</span></div>
                                            @endforelse
                                        </div>
                                    @endif
                                </div>
                                @if(!$canSearchCustomers)
                                    <small class="crm-followup-field-hint">برای جست‌وجو، حداقل دو حرف یا رقم وارد کنید.</small>
                                @endif
                            @endif
                            @error('form.customer_id')<span class="crm-followup-field-error">{{ $message }}</span>@enderror
                        </div>

                        @include('crm::components.responsibility-fields', ['model' => 'form'])
                        <div class="crm-followup-form-grid">
                            <div class="crm-followup-field">
                                <label for="crm-followup-title">موضوع پیگیری <em>*</em></label>
                                <input id="crm-followup-title" type="text" wire:model="form.title" maxlength="160" placeholder="مثلاً تماس درباره سفارش جدید" required>
                                @error('form.title')<span class="crm-followup-field-error">{{ $message }}</span>@enderror
                            </div>
                            <div class="crm-followup-field">
                                <label for="crm-followup-date">تاریخ پیگیری — شمسی <em>*</em></label>
                                <input id="crm-followup-date" type="text" wire:model="form.due_date" dir="ltr" maxlength="10" placeholder="۱۴۰۵/۰۹/۰۸" required>
                                <small class="crm-followup-field-hint">سال/ماه/روز؛ مثال: ۱۴۰۵/۰۸/۲۰</small>
                                @error('form.due_date')<span class="crm-followup-field-error">{{ $message }}</span>@enderror
                            </div>
                        </div>

                        <div class="crm-followup-field">
                            <label for="crm-followup-note">یادداشت <span>اختیاری</span></label>
                            <textarea id="crm-followup-note" wire:model="form.note" rows="3" maxlength="3000" placeholder="جزئیات یا نکته‌ای که باید به خاطر داشته باشید..."></textarea>
                            @error('form.note')<span class="crm-followup-field-error">{{ $message }}</span>@enderror
                        </div>
                    </div>

                    <footer class="crm-followup-modal-footer">
                        <span class="crm-followup-modal-safe"><i data-lucide="shield-check"></i> سوابق و اطلاعات قبلی مشتری حفظ می‌شوند.</span>
                        <div>
                            <button type="button" class="s-btn" @click="$refs.followup.close()">انصراف</button>
                            <button type="submit" class="s-btn s-mainbtn" wire:loading.attr="disabled" wire:target="save">
                                <span wire:loading.remove wire:target="save">ذخیره پیگیری</span>
                                <span wire:loading wire:target="save">در حال ذخیره…</span>
                                <i data-lucide="check"></i>
                            </button>
                        </div>
                    </footer>
                </form>
            </dialog>
        </div>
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
                                    @elseif(auth()->user()->can('crm.manage'))<button type="button" class="crm-complete-mark" wire:click="beginCompletion({{ $followup->id }})" wire:loading.attr="disabled" aria-label="تکمیل پیگیری {{ $followup->title }}" title="ثبت نتیجه پیگیری"><i data-lucide="check"></i></button>
                                    @else<span class="crm-complete-mark is-readonly" aria-hidden="true"><i data-lucide="clock"></i></span>@endif
                                </div>
                                <div class="crm-followup-copy"><h3>{{ $followup->title }}</h3><span class="crm-followup-state">{{ \Modules\Crm\Actions\FollowUpWorkflow::KINDS[$followup->kind] ?? 'کار' }}</span><div class="crm-followup-meta"><span><i data-lucide="user-round" aria-hidden="true"></i>{{ $followup->customer->name }}</span>@if($followup->customer->mobile)<bdi>{{ $followup->customer->mobile }}</bdi>@endif @if($followup->assignee)<span class="crm-followup-owner">مسئول: {{ $followup->assignee->name }}</span>@endif</div>@if($followup->note)<p class="crm-followup-note">{{ $followup->note }}</p>@endif</div>
                                <div class="crm-followup-actions">
                                    @if($followup->status === 'done')<span class="crm-followup-state is-done">انجام‌شده</span>@elseif($isOverdue)<span class="crm-followup-state is-overdue">عقب‌افتاده</span>@else<span class="crm-followup-state">باز</span>@endif
                                    <button type="button" class="crm-edit-followup" wire:click="showActivity({{ $followup->id }})" aria-label="سابقه پیگیری {{ $followup->title }}"><i data-lucide="history"></i></button>
                                    @if($followup->status === 'open')@can('crm.manage')<button type="button" class="crm-edit-followup" wire:click="edit({{ $followup->id }})" aria-label="ویرایش پیگیری {{ $followup->title }}" title="ویرایش"><i data-lucide="pencil"></i></button>@endcan @endif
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
    @include('crm::components.activity-dialogs')
</div>
