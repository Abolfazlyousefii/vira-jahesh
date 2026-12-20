@use('Modules\Accounting\Actions\Treasury')
@php
    $out=fn($format)=>route('panel.accounting.treasury.output',['format'=>$format]+$filters);
    $filtered=count($filters)>1;
@endphp
<section class="tr-card tr-balances" aria-label="مانده‌های دفتر کل" wire:key="tr-balance-{{ $year }}">
    <div class="tr-section">
        <h2>ماندهٔ حساب‌ها <small>تا پایان سال انتخابی · تومان</small></h2>
        <div class="tr-actions">
            <a class="tr-link" href="{{ route('panel.accounting.treasury.reconcile', ['year'=>$year]) }}"><i data-lucide="list-checks"></i>مغایرت‌گیری</a>
            <a class="tr-link" href="{{ route('panel.accounting.treasury.liquidity') }}"><i data-lucide="calendar-range"></i>برنامه نقدینگی</a>
            <button type="button" class="tr-link" @click="funds=!funds" :aria-expanded="funds" aria-controls="fund-list">ریز حساب‌ها<i data-lucide="chevron-down"></i></button>
            @if($canSetup)<button class="tr-link" wire:click="openSetup"><i data-lucide="plus"></i>تعریف حساب</button>@endif
        </div>
    </div>
    <div class="tr-totals">
        @foreach(['cash'=>['صندوق','wallet'],'bank'=>['بانک','building-2'],'terminal'=>['وجوه در راه کارت‌خوان','credit-card']] as $type=>[$title,$icon])
            @php($parts=$balances->where('method',$type))
            <div class="tr-kpi tr-{{ $type }}">
                <span class="tr-mark"><i data-lucide="{{ $icon }}"></i></span>
                <div><span>{{ $title }}</span>
                    @if($parts->isNotEmpty())
                        @if($parts->pluck('id')->unique()->count()>1)
                            <button type="button" class="tr-link" @click="funds=true" aria-controls="fund-list" title="ریز حساب‌ها"><bdi dir="ltr">{{ $money($parts->sum('balance')) }}</bdi><i data-lucide="chevron-down"></i></button>
                        @else
                            <a href="{{ route('panel.accounting',['tab'=>'ledger','account'=>$parts->first()->id,'year'=>$year]) }}" title="گردش {{ $title }}"><bdi dir="ltr">{{ $money($parts->sum('balance')) }}</bdi><i data-lucide="chevron-left"></i></a>
                        @endif
                    @else
                        <strong class="tr-muted">بدون گردش</strong>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
    <div id="fund-list" x-cloak x-show="funds" class="tr-funds">
        @foreach(Treasury::FUNDS as $methodKey=>$fundName)
            @php($accounts=$balances->where('method',$methodKey))
            @foreach($accounts as $entry)
                <div><span><a href="{{ route('panel.accounting',['tab'=>'ledger','account'=>$entry->id,'year'=>$year]) }}">{{ $entry->name }} · {{ $entry->code }}</a> · {{ $entry->detail_name ?? 'بدون تفصیلی' }}</span><bdi dir="ltr">{{ $money($entry->balance) }}</bdi></div>
            @endforeach
            @foreach($details->filter(fn($d)=>in_array($methodKey,$d['groups'])&&!$accounts->contains('detail_id',$d['id'])) as $detail)
                <div><span>{{ $fundName }} · {{ $detail['name'] }}</span><span>بدون گردش</span></div>
            @endforeach
        @endforeach
        <p class="tr-help">مانده‌ها از همهٔ اسناد قطعی سال، از جمله اسناد دستی، محاسبه می‌شوند. فیلترهای فهرست روی این ارقام اثری ندارند.</p>
    </div>
</section>
<section class="tr-card tr-register" aria-label="فهرست دریافت و پرداخت" wire:key="tr-list">
    <div class="tr-section">
        <div class="tr-tabs" role="group" aria-label="نوع برگه">
            @foreach([''=>'همهٔ برگه‌ها','receipt'=>'دریافت‌ها','payment'=>'پرداخت‌ها'] as $key=>$label)
                <button type="button" wire:click="$set('kind','{{ $key }}')" aria-pressed="{{ $key===$kind?'true':'false' }}">{{ $label }}</button>
            @endforeach
        </div>
        <div class="tr-actions">
            <a class="tr-link" target="_blank" rel="noopener" href="{{ $out('print') }}"><i data-lucide="printer"></i>چاپ فهرست</a>
            <a class="tr-link" href="{{ $out('xlsx') }}"><i data-lucide="download"></i>خروجی اکسل</a>
        </div>
    </div>
    <div class="tr-filters">
        <label class="tr-search"><i data-lucide="search"></i><input aria-label="جست‌وجوی برگه" type="search" placeholder="شماره، شخص، شرح، مرجع یا کد پیگیری…" maxlength="100" wire:model.live.debounce.300ms="q"></label>
        <select wire:model.live="state" aria-label="وضعیت برگه"><option value="">همهٔ وضعیت‌ها</option>@foreach(Treasury::STATES as $key=>$name)<option value="{{ $key }}">{{ $name }}</option>@endforeach</select>
        <button class="tr-btn" @click="filters=!filters" :aria-expanded="filters"><i data-lucide="sliders-horizontal"></i>فیلترها{{ $from || $to || $method ? ' •':'' }}</button>
        @if($filtered)<button class="tr-link" wire:click="clearFilters">پاک کردن</button>@endif
    </div>
    <form class="tr-grid tr-more" x-show="filters" x-cloak wire:submit="applyDates">
        <label>روش تسویه<select wire:model.live="method"><option value="">همهٔ روش‌ها</option>@foreach(Treasury::METHODS as $key=>$label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></label>
        <label>از تاریخ<input dir="ltr" placeholder="{{ $date($period->starts_on) }}" wire:model="dateFrom" maxlength="10"></label>
        <label>تا تاریخ<input dir="ltr" placeholder="{{ $date($period->ends_on) }}" wire:model="dateTo" maxlength="10"></label>
        <button class="tr-btn">اعمال بازه</button>
    </form>
    <div class="tr-sum" aria-live="polite">
        <span>{{ $stats->count }} برگه</span><span>دریافت قطعی <bdi>{{ $money($stats->receipts??0) }}</bdi></span><span>پرداخت قطعی <bdi>{{ $money($stats->payments??0) }}</bdi></span>
        <span>{{ $stats->drafts??0 }} پیش‌نویس</span><span wire:loading.delay>در حال به‌روزرسانی…</span>
    </div>
    @if($rows->isNotEmpty())
        <table class="tr-table">
            <thead><tr>@foreach(['برگه و تاریخ','طرف‌حساب و شرح','روش تسویه','مبلغ (تومان)','وضعیت','عملیات'] as $heading)<th scope="col">{{ $heading }}</th>@endforeach</tr></thead>
            <tbody>
            @foreach($rows as $item)
                <tr wire:key="tr-row-{{ $item->id }}">
                    <td><button class="tr-link" wire:click="show({{ $item->id }})"><bdi dir="ltr">{{ Treasury::number($item) }}</bdi></button><small><bdi>{{ $date($item->date) }}</bdi></small></td>
                    <td><strong>{{ $item->party_name }}</strong><small>{{ $item->description }}</small></td>
                    <td>{{ $items->get($item->id,collect())->pluck('method')->unique()->map(fn($m)=>Treasury::METHODS[$m])->implode(' + ') }}<small>{{ $item->reference }}</small></td>
                    <td><strong class="{{ $item->kind==='receipt'?'tr-in':'tr-out' }}">{{ $money($item->amount) }}</strong><small>{{ $item->kind==='receipt'?'دریافت':'پرداخت' }}</small></td>
                    <td><span class="tr-tag tr-{{ $item->state }}">{{ Treasury::STATES[$item->state] }}</span>@if($item->number)<small><a href="{{ route('panel.accounting.journal',$item->journal_id) }}">سند {{ $item->number }}</a></small>@endif</td>
                    <td><button class="tr-link" wire:click="show({{ $item->id }})">{{ $item->state==='draft' && $canWrite?'بررسی':'جزئیات' }}<i data-lucide="chevron-left"></i></button></td>
                </tr>
            @endforeach
            </tbody>
        </table>
        @if($rows->hasPages())<div class="tr-pages">{{ $rows->links() }}</div>@endif
    @else
        <div class="tr-empty">
            <span class="tr-mark"><i data-lucide="{{ $filtered?'search-x':'receipt-text' }}"></i></span>
            <h2>{{ $filtered?'برگه‌ای با این مشخصات پیدا نشد':'هنوز برگه‌ای در خزانه ثبت نشده است' }}</h2>
            @if($filtered)<button type="button" class="tr-link" wire:click="clearFilters">نمایش همهٔ برگه‌ها</button>
            @elseif($period->closed_at)<p>این سال مالی بسته است.</p>
            @elseif($canWrite)<p>برای شروع، دریافت یا پرداخت جدید را انتخاب کنید. اسناد دستی فقط در مانده‌های بالا لحاظ می‌شوند.</p>@endif
        </div>
    @endif
</section>
