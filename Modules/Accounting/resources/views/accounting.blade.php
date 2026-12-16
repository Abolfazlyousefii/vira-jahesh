<div @class(['v-workspace v-unified-workspace acct', 'acct-journals-page' => $tab === 'journals'])>
    @use('Modules\Accounting\Actions\JournalArchive')
    @php
        $dates = fn ($date) => \Modules\Accounting\Actions\Ledger::jalali($date);
        $canConfigure = auth()->user()->can('accounting-settings.manage');
        $canWrite = auth()->user()->can('accounting.manage');
        $link = fn ($target, $params = []) => $target === 'journals'
            ? route('panel.accounting.journals', ['year' => $year?->id, ...$params])
            : route('panel.accounting', ['tab' => $target, 'year' => $year?->id, ...$params]);
    @endphp
    <header class="acct-hero">
        <div class="acct-title">
            <span class="acct-icon"><i data-lucide="{{ $tab === 'journals' ? 'files' : 'calculator' }}" aria-hidden="true"></i></span>
            <div>
                <h1>{{ $tab === 'journals' ? 'اسناد حسابداری' : 'دفتر حسابداری' }}</h1>
                <p>{{ $tab === 'journals' ? 'آرشیو سندهای قطعی و پیش‌نویس‌ها' : 'اسناد، گردش حساب‌ها و تراز مالی مجموعه' }}</p>
            </div>
        </div>
        <div class="acct-actions">
            @if($year)
                <label class="acct-year">
                    <span>سال مالی</span>
                    <select wire:model.live="yearId">
                        @foreach($years as $item)
                            <option value="{{ $item->id }}">{{ $item->name }}{{ $item->closed_at ? ' · بسته' : '' }}</option>
                        @endforeach
                    </select>
                </label>
                @if($tab === 'journals' && ! $rangeError)
                    @php($outputQuery = array_diff_key($archiveQuery, ['page' => true]))
                    <a class="acct-button" href="{{ route('panel.accounting.journals.output', ['format' => 'print'] + $outputQuery) }}">
                        <i data-lucide="printer" aria-hidden="true"></i> چاپ فهرست
                    </a>
                    <a class="acct-button" href="{{ route('panel.accounting.journals.output', ['format' => 'xlsx'] + $outputQuery) }}">
                        <i data-lucide="file-spreadsheet" aria-hidden="true"></i> خروجی اکسل
                    </a>
                @endif
                @if($canWrite && ! $year->closed_at)
                    <a class="acct-button acct-primary" href="{{ route('panel.accounting.create', ['year' => $year->id, 'archive' => $archiveQuery]) }}">
                        <i data-lucide="plus" aria-hidden="true"></i> سند دستی جدید
                    </a>
                @endif
            @endif
        </div>
    </header>

    @if($notice)<p class="acct-feedback acct-success" role="status">{{ $notice }}</p>@endif
    @error('account')<p class="acct-feedback acct-error" role="alert">{{ $message }}</p>@enderror

    @if(! $year)
        <div class="acct-setup">
            <section class="acct-card acct-setup-copy">
                <span class="acct-icon"><i data-lucide="book-open-check" aria-hidden="true"></i></span>
                <h2>راه‌اندازی حسابداری</h2>
                <p>برای شروع، بازهٔ سال مالی را وارد کنید. حساب‌های پرکاربرد یک کسب‌وکار بازرگانی برایتان آماده می‌شود.</p>
                <ul>
                    <li><i data-lucide="check" aria-hidden="true"></i> صندوق، بانک، مطالبات و بدهی‌ها</li>
                    <li><i data-lucide="check" aria-hidden="true"></i> درآمد، سرمایه و هزینه‌های روزمره</li>
                    <li><i data-lucide="check" aria-hidden="true"></i> ثبت اسناد و پیگیری ماندهٔ حساب‌ها</li>
                </ul>
            </section>
            <section class="acct-card acct-setup-form">
                @if($canConfigure)
                    <h2>اولین سال مالی</h2>
                    @include('accounting::year-form')
                @else
                    <h2>دفتر در انتظار راه‌اندازی است</h2>
                    <p>مدیر مجاز مجموعه می‌تواند سال مالی را تعریف کند.</p>
                @endif
            </section>
        </div>
    @else
        @unless($tab === 'journals')
        <nav class="acct-tabs" aria-label="بخش‌های دفتر حسابداری">
            @foreach($tabs as $key => [$title, $icon])
                <a href="{{ $link($key) }}" @if($tab === $key) aria-current="page" @endif>
                    <i data-lucide="{{ $icon }}" aria-hidden="true"></i>{{ $title }}
                </a>
            @endforeach
        </nav>
        @endunless

        @if(in_array($tab, ['overview', 'journals'], true))
            @include('accounting::journal-guide')
        @endif

        @if($tab === 'overview')
            <div class="acct-metrics">
                <article class="acct-card acct-metric" data-accent="blue">
                    <span>بازهٔ سال مالی</span>
                    <strong><bdi>{{ $dates($year->starts_on) }}</bdi> تا <bdi>{{ $dates($year->ends_on) }}</bdi></strong>
                    <small>{{ $year->closed_at ? 'ثبت سند بسته است' : 'آمادهٔ ثبت سند' }}</small>
                </article>
                <a class="acct-card acct-metric" data-accent="green" href="{{ $link('journals', ['status' => 'posted']) }}">
                    <span>اسناد قطعی</span><strong>{{ $posted }}</strong><small>ثبت‌شده در دفتر</small>
                </a>
                <a class="acct-card acct-metric" data-accent="amber" href="{{ $link('journals', ['status' => 'draft']) }}">
                    <span>پیش‌نویس‌ها</span><strong>{{ $drafts }}</strong><small>در انتظار بررسی یا ثبت</small>
                </a>
            </div>
            <section class="acct-card">
                <div class="acct-card-head"><h2>آخرین اسناد</h2><a href="{{ $link('journals') }}">همهٔ اسناد</a></div>
                @include('accounting::documents')
            </section>
            @if($canConfigure)
                <details class="acct-card acct-details" @if($errors->hasAny(['yearName', 'yearStart', 'yearEnd', 'closingReason'])) open @endif>
                    <summary>مدیریت سال مالی</summary>
                    <div class="acct-settings">
                        <section>
                            <h3>افزودن سال مالی</h3>
                            @include('accounting::year-form')
                        </section>
                        <section>
                            <h3>قفل ثبت در سال جاری</h3>
                            @if($year->closed_at)
                                <p>{{ $year->closing_reason }}</p>
                            @else
                                <form class="acct-form" wire:submit="closeYear">
                                    <label>علت قفل دوره
                                        <input wire:model="closingReason" maxlength="500" required>
                                        @error('closingReason')<small class="acct-field-error">{{ $message }}</small>@enderror
                                    </label>
                                    <button class="acct-button" wire:confirm="قفل ثبت در این سال مالی اعمال شود؟" type="submit">قفل سال مالی</button>
                                </form>
                            @endif
                        </section>
                    </div>
                </details>
            @endif
        @elseif($tab === 'journals')
            <section class="acct-card acct-archive" aria-label="آرشیو اسناد">
                <div class="acct-archive-tools">
                    <div class="acct-journal-statuses" role="group" aria-label="وضعیت سند">
                        @foreach(JournalArchive::STATUSES as $key => $label)
                            <button type="button" wire:click="chooseJournalStatus('{{ $key }}')" aria-pressed="{{ $status === $key ? 'true' : 'false' }}">
                                {{ $label }}
                                <span>{{ match ($key) { 'posted' => $posted, 'draft' => $drafts, default => $posted + $drafts } }}</span>
                            </button>
                        @endforeach
                    </div>
                    <label class="acct-journal-source">
                        <span class="sr-only">منشأ سند</span>
                        <select wire:model.live="source">
                            @foreach(JournalArchive::SOURCES as $key => $label)
                                <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="acct-journal-search">
                        <span class="sr-only">جست‌وجوی سند</span>
                        <i data-lucide="search" aria-hidden="true"></i>
                        <input type="search" wire:model.live.debounce.300ms="search" maxlength="100" autocomplete="off" placeholder="شماره، شرح یا طرف‌حساب">
                    </label>
                </div>
                <details class="acct-archive-period" @if($rangeError || $errors->hasAny(['fromInput', 'toInput'])) open @endif>
                    <summary>
                        <i data-lucide="calendar-days" aria-hidden="true"></i><span>بازهٔ تاریخ سند</span>
                        @if($from || $to)
                            <small>@if($from) از <bdi dir="ltr">{{ $from }}</bdi> @endif @if($to) تا <bdi dir="ltr">{{ $to }}</bdi> @endif</small>
                        @endif
                        <i data-lucide="chevron-down" aria-hidden="true"></i>
                    </summary>
                    <form class="acct-period-form" wire:submit="applyJournalRange">
                        <label>از تاریخ شمسی
                            <input type="text" dir="ltr" inputmode="numeric" maxlength="10" placeholder="۱۴۰۵/۰۱/۰۱" wire:model="fromInput">
                            @error('fromInput')<small class="acct-field-error" role="alert">{{ $message }}</small>@enderror
                        </label>
                        <label>تا تاریخ شمسی
                            <input type="text" dir="ltr" inputmode="numeric" maxlength="10" placeholder="۱۴۰۵/۱۲/۲۹" wire:model="toInput">
                            @error('toInput')<small class="acct-field-error" role="alert">{{ $message }}</small>@enderror
                        </label>
                        <button class="acct-button acct-small" type="submit" wire:loading.attr="disabled" wire:target="applyJournalRange">اعمال بازه</button>
                    </form>
                </details>
                @if($rangeError)<p class="acct-feedback acct-error" role="alert">{{ $rangeError }}</p>@endif
                <p class="acct-archive-progress" wire:loading.delay wire:target="search,source,chooseJournalStatus,chooseJournalParty,clearJournalFilters,applyJournalRange,yearId" role="status">در حال به‌روزرسانی اسناد…</p>
                @include('accounting::documents')
                @if($documents->total())
                    <div class="acct-archive-foot">
                        <span role="status">{{ $documents->total() }} سند</span>
                        @if($documents->hasPages()){{ $documents->links() }}@endif
                        @if($hasJournalFilters)
                            <button type="button" class="acct-button acct-small" wire:click="clearJournalFilters">پاک کردن فیلترها</button>
                        @endif
                    </div>
                @endif
            </section>
        @elseif($tab === 'chart')
            <section class="acct-card">
                <div class="acct-card-head"><h2>درخت کدینگ</h2><span>گروه، کل و معین</span></div>
                @foreach($accounts->where('level', 1) as $group)
                    <details class="acct-tree" @if($loop->first) open @endif>
                        <summary><bdi>{{ $group->code }}</bdi> {{ $group->name }}</summary>
                        @foreach($accounts->where('parent_id', $group->id) as $parent)
                            <div class="acct-branch">
                                <h3><bdi>{{ $parent->code }}</bdi> {{ $parent->name }}</h3>
                                @foreach($accounts->where('parent_id', $parent->id) as $leaf)
                                    <div class="acct-leaf">
                                        <a href="{{ $link('ledger', ['account' => $leaf->id]) }}"><bdi>{{ $leaf->code }}</bdi> {{ $leaf->name }}</a>
                                        <span class="acct-actions">
                                            @if(! $leaf->active)<small class="acct-chip">بایگانی</small>
                                            @elseif($leaf->party_required)<small class="acct-chip">دارای تفصیلی شخص</small>@endif
                                            @if($canConfigure && $leaf->active)
                                                <button class="acct-button acct-small" type="button" wire:click="archiveAccount({{ $leaf->id }})" wire:confirm="حساب از انتخاب در اسناد جدید خارج شود؟">بایگانی</button>
                                            @endif
                                        </span>
                                    </div>
                                @endforeach
                            </div>
                        @endforeach
                    </details>
                @endforeach
            </section>
            @if($canConfigure)
                <details class="acct-card acct-details" @if($errors->hasAny(['accountParent', 'accountCode', 'accountName'])) open @endif>
                    <summary>افزودن حساب</summary>
                    <form class="acct-form acct-form-pad" wire:submit="addAccount">
                        <div class="acct-fields">
                            <label>حساب بالادست
                                <select wire:model="accountParent" required>
                                    <option value="">انتخاب گروه یا حساب کل</option>
                                    @foreach($accounts->where('level', '<', 3) as $parent)
                                        <option value="{{ $parent->id }}">{{ $parent->code }} · {{ $parent->name }}</option>
                                    @endforeach
                                </select>
                                @error('accountParent')<small class="acct-field-error">{{ $message }}</small>@enderror
                            </label>
                            <label>کد حساب <input wire:model="accountCode" inputmode="numeric" dir="ltr" maxlength="16" required>
                                @error('accountCode')<small class="acct-field-error">{{ $message }}</small>@enderror
                            </label>
                            <label>نام حساب <input wire:model="accountName" maxlength="100" required>
                                @error('accountName')<small class="acct-field-error">{{ $message }}</small>@enderror
                            </label>
                        </div>
                        <label class="acct-check"><input type="checkbox" wire:model="partyRequired"> ثبت طرف‌حساب برای این معین الزامی باشد</label>
                        <button class="acct-button acct-primary" type="submit">ذخیرهٔ حساب</button>
                    </form>
                </details>
            @endif
        @elseif($tab === 'ledger')
            <section class="acct-card">
                <div class="acct-card-head">
                    <h2>گردش حساب</h2>
                    <label class="acct-year"><span>حساب معین</span>
                        <select wire:model.live="accountId">
                            <option value="">انتخاب حساب معین</option>
                            @foreach($accounts->where('level', 3) as $leaf)
                                <option value="{{ $leaf->id }}">{{ $leaf->code }} · {{ $leaf->name }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
                @if($account)
                    @php($net = $accountTotals->debit - $accountTotals->credit)
                    <div class="acct-account-totals" aria-label="خلاصهٔ گردش حساب به تومان">
                        <span>جمع بدهکار <strong>{{ \Modules\Accounting\Actions\Ledger::formatAmount($accountTotals->debit) }}</strong></span>
                        <span>جمع بستانکار <strong>{{ \Modules\Accounting\Actions\Ledger::formatAmount($accountTotals->credit) }}</strong></span>
                        <span>ماندهٔ دوره <strong>{{ \Modules\Accounting\Actions\Ledger::formatAmount(abs($net)) }}{{ $net > 0 ? ' بدهکار' : ($net < 0 ? ' بستانکار' : '') }}</strong></span>
                    </div>
                    <div class="acct-table-wrap" tabindex="0" aria-label="جدول گردش حساب">
                        <table class="acct-table">
                            <thead><tr><th scope="col">سند</th><th scope="col">شرح و طرف‌حساب</th><th scope="col">بدهکار · تومان</th><th scope="col">بستانکار · تومان</th></tr></thead>
                            <tbody>
                                @forelse($activity as $item)
                                    <tr>
                                        <td><a href="{{ route('panel.accounting.journal', $item->journal_id) }}">{{ $item->number }}</a><small>{{ $dates($item->document_date) }}</small></td>
                                        <td>{{ $item->note ?: $item->description }}@if($item->party_name)<small>{{ $item->party_name }}</small>@endif</td>
                                        <td class="acct-num">{{ \Modules\Accounting\Actions\Ledger::formatAmount($item->debit) }}</td><td class="acct-num">{{ \Modules\Accounting\Actions\Ledger::formatAmount($item->credit) }}</td>
                                    </tr>
                                @empty
                                    <tr><td class="acct-empty" colspan="4">برای این حساب در سال انتخابی گردش قطعی ثبت نشده است.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    @if($activity->hasPages())<div class="acct-pager">{{ $activity->links() }}</div>@endif
                @else
                    <p class="acct-empty">برای دیدن گردش، یک حساب معین انتخاب کنید.</p>
                @endif
            </section>
        @else
            <section class="acct-card">
                <div class="acct-card-head">
                    <div><h2>تراز آزمایشی</h2><p>اسناد قطعی سال مالی · تومان</p></div>
                    <label class="acct-switch"><input type="checkbox" wire:model.live="includeUnusedAccounts"> نمایش حساب‌های بدون گردش</label>
                </div>
                <div class="acct-table-wrap" tabindex="0" aria-label="جدول تراز آزمایشی">
                    <table class="acct-table acct-trial">
                        <thead><tr><th scope="col">حساب معین</th><th scope="col">گردش بدهکار</th><th scope="col">گردش بستانکار</th><th scope="col">ماندهٔ بدهکار</th><th scope="col">ماندهٔ بستانکار</th></tr></thead>
                        <tbody>
                            @forelse($includeUnusedAccounts ? $trial : $trial->filter(fn ($row) => $row->debit || $row->credit) as $item)
                                <tr>
                                    <td><a href="{{ $link('ledger', ['account' => $item->id]) }}">{{ $item->name }}</a><small><bdi>{{ $item->code }}</bdi> · {{ $kinds[$item->kind] }}</small></td>
                                    <td class="acct-num">{{ \Modules\Accounting\Actions\Ledger::formatAmount($item->debit) }}</td><td class="acct-num">{{ \Modules\Accounting\Actions\Ledger::formatAmount($item->credit) }}</td>
                                    <td class="acct-num">{{ \Modules\Accounting\Actions\Ledger::formatAmount(max(0, $item->balance)) }}</td><td class="acct-num">{{ \Modules\Accounting\Actions\Ledger::formatAmount(max(0, -$item->balance)) }}</td>
                                </tr>
                            @empty
                                <tr><td class="acct-empty" colspan="5">هنوز سند قطعی برای این سال مالی ثبت نشده است.</td></tr>
                            @endforelse
                        </tbody>
                        <tfoot><tr>
                            <th scope="row">جمع</th>
                            <td class="acct-num">{{ \Modules\Accounting\Actions\Ledger::formatAmount($trial->sum('debit')) }}</td><td class="acct-num">{{ \Modules\Accounting\Actions\Ledger::formatAmount($trial->sum('credit')) }}</td>
                            <td class="acct-num">{{ \Modules\Accounting\Actions\Ledger::formatAmount($trial->sum(fn ($row) => max(0, $row->balance))) }}</td>
                            <td class="acct-num">{{ \Modules\Accounting\Actions\Ledger::formatAmount($trial->sum(fn ($row) => max(0, -$row->balance))) }}</td>
                        </tr></tfoot>
                    </table>
                </div>
            </section>
        @endif
    @endif
</div>
