@use('Modules\Accounting\Actions\Ledger')
@use('Modules\Accounting\Actions\StatementDesk')
@php
    $url = fn(array $p=[]) => route('panel.accounting.statements', $p, false);
    $date = fn($value) => Ledger::jalali($value);
    $money = fn($amount) => Ledger::formatAmount($amount);
    $checking = $report === 'review';
    $flow = $report === 'cash';
    $income = $report === 'income';
    $compare = isset($priorPeriod);
    $bookUrl = route('panel.accounting',['year'=>$period?->id],false);
@endphp
<header class="fs-flex fs-top">
    <div class="fs-heading">
        <span class="fs-icon"><i data-lucide="chart-no-axes-combined"></i></span>
        <div><h1>صورت‌های مالی</h1>
            <p>@if($period){{ $period->name }} · {{ $period->closed_at ? 'سال بسته' : 'سال باز' }} · اسناد قطعی به تومان@else گزارش‌های دفتر حسابداری @endif</p>
        </div>
    </div>
    <div class="fs-actions">
        <a class="fs-btn" href="{{ $bookUrl }}"><i data-lucide="arrow-right"></i>دفتر حسابداری</a>
        @if($period && !$checking)
            <a class="fs-btn" href="{{ route('panel.accounting.statements.output',['format'=>'print']+$params,false) }}" target="_blank" rel="noopener"><i data-lucide="printer"></i>چاپ</a>
            <a class="fs-btn fs-primary" href="{{ route('panel.accounting.statements.output',['format'=>'xlsx']+$params,false) }}"><i data-lucide="sheet"></i>خروجی اکسل</a>
        @endif
    </div>
</header>
@if(!$period)
    <section class="fs-card fs-empty"><h2>هنوز سال مالی تعریف نشده است.</h2><p>گزارش‌ها پس از راه‌اندازی دفتر و ثبت قطعی سند نمایش داده می‌شوند.</p></section>
@else
    @php
        $data = $flow ? $cash : $position;
        $stats = match($report) {
            'income'=>[['درآمد خالص',$position['revenue'],'trending-up'],['سود ناخالص',$position['gross'],'chart-no-axes-combined'],['نتیجه خالص دوره',$position['profit'],'calculator']],
            'balance'=>[['دارایی‌ها',$position['asset'],'landmark'],['بدهی‌ها',$position['liability'],'credit-card'],['حقوق مالکانه با نتیجه سال',$position['equity']+$position['earnings'],'scale']],
            'cash'=>[['مانده ابتدای دوره',$cash['opening'],'wallet'],['خالص تغییر وجه نقد',$cash['closing']-$cash['opening'],'arrow-left-right'],['مانده پایان دوره',$cash['closing'],'landmark']],
            'review'=>[['نتیجه خالص سال',$position['profit'],'calculator'],['اختلاف ترازنامه',$position['difference'],'scale'],['اختلاف وجه نقد',$cash['difference'],'wallet']],
        };
    @endphp
    <div class="fs-metrics">
        @foreach($stats as [$name,$amount,$icon])
            <div class="fs-card fs-stat">
                <span class="fs-icon"><i data-lucide="{{ $icon }}"></i></span>
                <div><p>{{ $name }}</p><strong @class(['fs-negative'=>$amount<0])><bdi dir="ltr">{{ $money($amount) }}</bdi> <small>تومان</small></strong></div>
            </div>
        @endforeach
    </div>
    <section class="fs-card fs-sheet" data-report="{{ $report }}" data-year="{{ $period->id }}" data-classify="{{ $canClassify && $flow ? 1 : 0 }}">
        <nav class="fs-tabs" aria-label="گزارش‌های مالی">
            @foreach($tabs as $key=>$name)
                <a data-nav href="{{ $url(['report'=>$key]+($key==='review'?['year'=>$period->id]:$params)) }}" @if($key===$report) aria-current="page" @endif>
                    {{ $name }}
                </a>
            @endforeach
        </nav>
        <div class="fs-flex fs-tools">
            <div class="fs-filters">
                <label class="fs-year">
                    <span class="sr-only">سال مالی</span>
                    <select aria-label="سال مالی" data-year-select>
                        @foreach($years as $item)
                            <option value="{{ $url(['report'=>$report,'year'=>$item->id]) }}" @selected($item->id===$period->id)>{{ $item->name }}</option>
                        @endforeach
                    </select>
                </label>
                @unless($checking)
                    <button type="button" class="fs-btn" data-range aria-expanded="false" aria-controls="fs-dates">
                        <i data-lucide="calendar-days"></i>
                        <bdi dir="ltr">{{ $date($period->from) }}</bdi> تا <bdi dir="ltr">{{ $date($period->to) }}</bdi>
                        <i data-lucide="chevron-down"></i>
                    </button>
                    @if(!$full)
                        <a data-nav class="fs-link" href="{{ $url(['year'=>$period->id,'report'=>$report]) }}">کل سال</a>
                    @elseif($previous)
                        <a class="fs-btn" data-nav aria-pressed="{{ $compare?'true':'false' }}" href="{{ $url(['compare'=>$compare?0:1]+$params) }}">
                            <i data-lucide="{{ $compare?'check':'columns-2' }}"></i>مقایسه با دوره قبل
                        </a>
                    @endif
                @else
                    <span><bdi dir="ltr">{{ $date($period->starts_on) }}</bdi> تا <bdi dir="ltr">{{ $date($period->ends_on) }}</bdi></span>
                @endunless
            </div>
            <a class="fs-link" href="{{ route('panel.accounting',['tab'=>'trial','year'=>$period->id]+array_intersect_key($params,['from'=>1,'to'=>1]),false) }}">تراز آزمایشی<i data-lucide="arrow-left"></i></a>
        </div>
        @unless($checking)
            <form id="fs-dates" class="fs-filters" action="{{ $url() }}" hidden>
                <input type="hidden" name="year" value="{{ $period->id }}">
                <input type="hidden" name="report" value="{{ $report }}">
                <label>از تاریخ شمسی<input name="from" dir="ltr" maxlength="10" inputmode="text" value="{{ $date($period->from) }}" required></label>
                <label>تا تاریخ شمسی<input name="to" dir="ltr" maxlength="10" inputmode="text" value="{{ $date($period->to) }}" required></label>
                <button class="fs-btn fs-primary">اعمال بازه</button>
                <a class="fs-link" data-nav href="{{ $url(['year'=>$period->id,'report'=>$report]) }}">کل سال مالی</a>
                <p class="fs-problem" role="alert" hidden></p>
            </form>
        @endunless
        @if($compare)
            <p class="fs-note">مقایسه با {{ $priorPeriod->name }} از <bdi dir="ltr">{{ $date($priorPeriod->from) }}</bdi> تا <bdi dir="ltr">{{ $date($priorPeriod->to) }}</bdi>
                <a class="fs-link" data-nav href="{{ $url(['year'=>$priorPeriod->id,'report'=>$report]) }}">مشاهدهٔ دوره قبل<i data-lucide="arrow-left"></i></a>
            </p>
        @endif
        @if($checking)
            @include('accounting::statements.review')
        @else
            @if(!$income && ($position['missingOpening'] || ($prior['missingOpening']??false)))
                <p class="fs-note fs-caution">برای {{ implode(' و ', array_filter([$position['missingOpening'] ? $period->name : null, ($prior['missingOpening'] ?? false) ? $priorPeriod->name : null])) }} افتتاحیهٔ خودکار ثبت نشده است. ماندهٔ آغاز سال را با اختتامیهٔ دورهٔ قبل بررسی کنید.</p>
            @endif
            @if($position['difference']!==0 || ($flow && $cash['difference']!==0))
                <p class="fs-note fs-caution" role="alert">اختلاف ترازنامه {{ $money($position['difference']) }} تومان @if($flow) · اختلاف وجه نقد {{ $money($cash['difference']) }} تومان @endif</p>
            @endif
            @if(!$compare && !$position['documents'])
                <div class="fs-empty"><h2>در این دوره سند قطعی ثبت نشده است.</h2><p>پیش‌نویس‌ها در محاسبهٔ صورت‌های مالی وارد نمی‌شوند.</p></div>
            @elseif($flow)
                @include('accounting::statements.cash')
            @else
                @include('accounting::statements.accounts')
            @endif
        @endif
    </section>
@endif
