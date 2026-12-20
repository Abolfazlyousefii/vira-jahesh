@php
    use Modules\Accounting\Actions\Ledger;
    use Modules\Accounting\Actions\PartyLedgerReport as Report;
    $formatter = Ledger::formatAmount(...);
    $jalali = Ledger::jalali(...);
    $back = route('panel.accounting.parties', $listParams + ['page' => max(1, $returnPage)]);
    $directory = app(\Modules\Core\Actions\PartyDirectory::class);
    $canSearchPhone = $directory->canView('customer') || $directory->canView('supplier');
@endphp
<div class="pal" x-data="commerceDialog" @party-ledger-period-applied.window="$refs.period.close()" @party-ledger-journal-open.window="$nextTick(() => open($refs.journal, opener))">
    @if($statement)
        <a class="pal-back" href="{{ $back }}#party-{{ $statement['party']->id }}-{{ $side }}"><i data-lucide="chevron-right" aria-hidden="true"></i> بازگشت به فهرست اشخاص</a>
    @endif
    <header class="pal-hero">
        <div class="pal-identity">
            <span class="pal-heading-mark"><i data-lucide="{{ $statement ? 'user-round' : 'book-open-text' }}" aria-hidden="true"></i></span>
            <div>
                <h1>{{ $statement ? $statement['party']->name : 'گردش حساب اشخاص' }}</h1>
                @if($statement)
                    <p>{{ Report::ROLES[$side][1] }} <span aria-hidden="true">·</span> کد <bdi dir="ltr">{{ $statement['party']->code }}</bdi></p>
                @else
                    <p>مانده و ریز گردش مشتریان و تأمین‌کنندگان</p>
                @endif
            </div>
        </div>
        @if($period)
            <div class="pal-actions">
                @if((!$statement || $side==='customer') && \Modules\Accounting\Support\CollectionAccess::visible())
                    <a class="pal-button pal-collections" href="{{ route('panel.accounting.collections',['year'=>$period->id,'party'=>$statement['party']->id ?? null]) }}"><i data-lucide="wallet" aria-hidden="true"></i>مطالبات و تسویه فروش</a>
                @endif
                @if($statement && !$statement['party']->archived_at && !$period->closed_at && auth()->user()->can('accounting-treasury.view') && auth()->user()->can('accounting-treasury.manage') && auth()->user()->can('accounting.manage'))
                    <a class="pal-button" href="{{ route('panel.accounting.treasury',['year'=>$period->id,'person'=>$statement['party']->id,'action'=>$side==='customer'?'receipt':'payment']) }}"><i data-lucide="wallet" aria-hidden="true"></i>{{ $side==='customer'?'ثبت دریافت':'ثبت پرداخت' }}</a>
                @endif
                <a class="pal-button" href="{{ $printHref }}"><i data-lucide="printer" aria-hidden="true"></i>{{ $statement ? 'چاپ صورت‌حساب' : 'چاپ فهرست' }}</a>
                <a class="pal-button pal-primary" href="{{ $excelHref }}" download><i data-lucide="sheet" aria-hidden="true"></i>خروجی اکسل</a>
            </div>
        @endif
    </header>

    @if(!$period)
        <section class="pal-surface pal-empty">
            <span class="pal-tile-icon" data-tone="blue"><i data-lucide="calendar-days" aria-hidden="true"></i></span>
            <h2>سال مالی تعریف نشده است</h2>
            <p>صورت‌حساب پس از راه‌اندازی سال مالی از سندهای قطعی خوانده می‌شود.</p>
            @can('accounting-settings.manage')<a class="pal-button" href="{{ route('panel.accounting') }}">رفتن به دفتر حسابداری</a>@endcan
        </section>
    @else
        @php
            $summary = $statement['summary'] ?? null;
            $tiles = $statement ? [
                ['ماندهٔ اول بازه', $summary->opening, 'book-open', 'blue', Report::balanceLabel($summary->opening)],
                ['گردش بدهکار', $summary->debit, 'arrow-down-left', 'blue', 'تومان'],
                ['گردش بستانکار', $summary->credit, 'arrow-up-right', 'rose', 'تومان'],
                ['ماندهٔ پایان', $summary->closing, 'check', $summary->closing < 0 ? 'rose' : 'teal', Report::balanceLabel($summary->closing)],
            ] : [
                ['مانده‌های بدهکار', $totals->debit_balance, 'arrow-down-left', 'blue', 'تومان'],
                ['مانده‌های بستانکار', $totals->credit_balance, 'arrow-up-right', 'rose', 'تومان'],
                ['طرف‌حساب در نتیجه', $totals->people, 'users-round', 'teal', 'شخص'],
            ];
        @endphp
        <section @class(['pal-tiles', 'pal-tiles-four' => $statement]) aria-label="خلاصهٔ مانده‌ها">
            @foreach($tiles as [$label, $amount, $icon, $tone, $unit])
                <div class="pal-tile">
                    <span class="pal-tile-icon" data-tone="{{ $tone }}"><i data-lucide="{{ $icon }}" aria-hidden="true"></i></span>
                    <div><span class="pal-tile-label">{{ $label }}</span><strong><bdi>{{ $formatter(abs((int) $amount)) }}</bdi></strong> <small>{{ $unit }}</small></div>
                </div>
            @endforeach
        </section>

        <section class="pal-surface" aria-labelledby="pal-register-heading">
            <header class="pal-register-top">
                <div class="pal-caption"><h2 id="pal-register-heading">{{ $statement ? 'دفتر گردش' : 'فهرست طرف‌حساب‌ها' }}</h2>
                    <span class="pal-count" aria-live="polite">{{ $statement ? $formatter($rows->total()).' ردیف' : $formatter($totals->people).' شخص · '.$formatter($totals->accounts).' حساب' }}</span>
                </div>
                <button class="pal-button pal-period" type="button" aria-haspopup="dialog" @click="open($refs.period, $el); $wire.preparePeriod()">
                    <i data-lucide="calendar-days" aria-hidden="true"></i><span>{{ $period->name }}</span>
                    <span aria-hidden="true">·</span><span class="pal-dates"><bdi dir="ltr">{{ $jalali($period->from) }}</bdi> تا <bdi dir="ltr">{{ $jalali($period->to) }}</bdi></span><i data-lucide="chevron-down" aria-hidden="true"></i>
                </button>
            </header>
            @if($statement)
                @include('accounting::party-ledger-statement')
            @else
                @include('accounting::party-ledger-index')
            @endif
            <footer class="pal-register-footer">
                <span><i data-lucide="list-checks" aria-hidden="true"></i>{{ $statement ? 'مانده‌ها بر پایهٔ کل گردش بازه‌اند' : 'مبنا، ردیف‌های قطعی دفتر است' }}</span>
                <span class="pal-busy" wire:loading.delay role="status">در حال به‌روزرسانی…</span>
                <span>واحد مبالغ: تومان</span>
            </footer>
            @if($rows->hasPages())<div class="pal-pager">{{ $rows->links(data: ['scrollTo' => '#pal-register-heading']) }}</div>@endif
        </section>
        @unless($statement)<p class="pal-data-note">فاکتور، خرید و دریافت‌های بدون سند حسابداری در این گزارش نمایش داده نمی‌شوند.</p>@endunless
        @include('accounting::party-ledger-dialogs')
    @endif
</div>
