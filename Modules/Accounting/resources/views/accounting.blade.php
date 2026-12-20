<div @class(['v-workspace v-unified-workspace acct', 'acct-journals-page' => $tab === 'journals', 'acct-ledger-page' => in_array($tab, ['ledger','trial','years'], true), 'fy-workspace' => $tab === 'years', 'tb-workspace' => $tab === 'trial', 'fr-register' => $year && in_array($tab, ['journals','ledger','trial','years'], true)])
    @if($year && in_array($tab,['journals','ledger'],true)) x-data="commerceDialog" @register-preview="$nextTick(() => open($refs.preview, opener))" @endif>
    @use('Modules\Accounting\Actions\JournalArchive')
    @php
        $dates = fn ($date) => \Modules\Accounting\Actions\Ledger::jalali($date);
        $canConfigure = auth()->user()->can('accounting-settings.manage');
        $canWrite = auth()->user()->can('accounting.manage');
        $link = fn ($target, $params = []) => $target === 'journals'
            ? route('panel.accounting.journals', ['year' => $year?->id, ...$params])
            : route('panel.accounting', ['tab' => $target, 'year' => $year?->id, ...$params]);
    @endphp
    @unless($year && $tab === 'chart')
    <header class="acct-hero">
        <div class="acct-title">
            <span class="acct-icon"><i data-lucide="{{ $tab === 'journals' ? 'files' : match($tab){'ledger'=>'book-open','trial'=>'scale','years'=>'calendar-range',default=>'calculator'} }}" aria-hidden="true"></i></span>
            <div>
                <h1>{{ $tab === 'journals' ? 'اسناد حسابداری' : match($tab){'ledger'=>'گردش حساب','trial'=>'تراز آزمایشی','years'=>'مدیریت سال مالی',default=>'دفتر حسابداری'} }}</h1>
                <p>{{ $tab === 'journals' ? 'آرشیو سندهای قطعی و پیش‌نویس‌ها' : match($tab){'ledger'=>'مرور گروه، کل و معین · اسناد قطعی به تومان','trial'=>'اسناد قطعی دفتر · مبالغ به تومان','years'=>'بستن حساب‌ها و انتقال مانده‌ها · تومان',default=>'اسناد، گردش حساب‌ها و تراز مالی مجموعه'} }}</p>
            </div>
        </div>
        <div class="acct-actions">
            @if($year)
                @if($tab === 'overview')
                    <a class="acct-button" href="{{ route('panel.accounting.statements', ['year'=>$year->id]) }}"><i data-lucide="chart-no-axes-combined" aria-hidden="true"></i>صورت‌های مالی</a>
                @endif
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
                    <div class="fr-output">
                    <a class="acct-button" title="چاپ فهرست" href="{{ route('panel.accounting.journals.output', ['format' => 'print'] + $outputQuery) }}">
                        <i data-lucide="printer" aria-hidden="true"></i> <span>چاپ فهرست</span>
                    </a>
                    <a class="acct-button" title="خروجی اکسل" href="{{ route('panel.accounting.journals.output', ['format' => 'xlsx'] + $outputQuery) }}">
                        <i data-lucide="sheet" aria-hidden="true"></i> <span>خروجی اکسل</span>
                    </a>
                    </div>
                @endif
                @if($tab === 'trial' && $trial)
                    <div class="fr-output">
                        <a class="acct-button" aria-label="چاپ تراز" title="چاپ تراز" href="{{ route('panel.accounting.trial.output',['format'=>'print']+$trialFilters) }}"><i data-lucide="printer" aria-hidden="true"></i><span>چاپ تراز</span></a>
                        <a class="acct-button acct-primary" aria-label="خروجی اکسل" title="خروجی اکسل" href="{{ route('panel.accounting.trial.output',['format'=>'xlsx']+$trialFilters) }}"><i data-lucide="sheet" aria-hidden="true"></i><span>خروجی اکسل</span></a>
                    </div>
                @elseif($tab === 'years' && $canConfigure)
                    <button class="acct-button" type="button" wire:click="showYearForm" aria-expanded="{{ $creatingYear ? 'true':'false' }}"><i data-lucide="{{ $creatingYear ? 'x':'plus' }}" aria-hidden="true"></i>{{ $creatingYear ? 'بستن فرم' : 'افزودن سال مالی' }}</button>
                @elseif(!in_array($tab,['trial','years']) && $canWrite && ! $year->closed_at)
                    <a class="acct-button acct-primary" href="{{ route('panel.accounting.create', ['year' => $year->id, 'archive' => $archiveQuery]) }}">
                        <i data-lucide="plus" aria-hidden="true"></i> سند دستی جدید
                    </a>
                @endif
            @endif
        </div>
    </header>
    @endunless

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
        @if(in_array($tab, ['ledger','trial','years'],true))
            <select class="gl-mobile-nav" aria-label="بخش‌های دفتر حسابداری" x-data @change="window.location.assign($el.value)">
                @foreach($tabs as $key => [$title, $icon])
                    <option value="{{ $link($key) }}" @selected($tab === $key)>{{ $title }}</option>
                @endforeach
            </select>
        @endif
        <nav class="acct-tabs" aria-label="بخش‌های دفتر حسابداری"
            @if($tab === 'chart') x-data="{ expanded:false }" data-chart-nav :class="{ 'is-expanded':expanded }"
                @keydown.escape="expanded=false;$refs.bookMenu.focus()" @endif>
            @if($tab === 'chart')
                <button type="button" class="acct-book-menu" x-ref="bookMenu" @click="expanded=!expanded" :aria-expanded="expanded">
                    <i data-lucide="book-open" aria-hidden="true"></i> بخش‌های دفتر حسابداری
                    <i data-lucide="chevron-down" aria-hidden="true"></i>
                </button>
            @endif
            @foreach($tabs as $key => [$title, $icon])
                <a href="{{ $link($key) }}" @if($tab === $key) aria-current="page" @endif>
                    <i data-lucide="{{ $icon }}" aria-hidden="true"></i>{{ $title }}
                </a>
            @endforeach
        </nav>
        @endunless

        @if($tab === 'overview')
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
            <a class="acct-button" href="{{ $link('years') }}"><i data-lucide="calendar-range" aria-hidden="true"></i> مدیریت سال مالی</a>
        @elseif($tab === 'years')
            @include('accounting::fiscal-year')
        @elseif($tab === 'journals')
            <section class="acct-card acct-archive" aria-label="آرشیو اسناد" x-data="{ expanded:@js((bool) $rangeError) }">
                @include('accounting::register-toolbar')
                @if($rangeError)<p class="acct-feedback acct-error" role="alert">{{ $rangeError }}</p>@endif
                <p class="acct-archive-progress" wire:loading.delay wire:target="search,source,control,order,previewJournal,chooseJournalStatus,chooseJournalParty,clearJournalFilters,applyJournalRange,yearId" role="status">در حال به‌روزرسانی اسناد…</p>
                @include('accounting::documents')
                @if($documents->hasPages())
                    <div class="acct-archive-foot">
                        <span role="status">{{ $documents->total() }} سند</span>
                        {{ $documents->links() }}
                    </div>
                @endif
            </section>
            @include('accounting::journal-guide')
        @elseif($tab === 'chart')
            @include('accounting::chart.workspace')
        @elseif($tab === 'ledger')
            @include('accounting::account-ledger')
        @else
            @include('accounting::trial-balance')
        @endif
        @if(in_array($tab, ['journals', 'ledger'], true))
            @include('accounting::register-preview')
        @endif
    @endif
</div>
