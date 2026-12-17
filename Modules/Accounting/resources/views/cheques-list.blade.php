@use('Modules\Accounting\Actions\ChequeBook')
@php
    $cards=[
        'held'=>['نزد صندوق','در اختیار واحد مالی','wallet'],
        'collecting'=>['در جریان وصول','واگذارشده به بانک','building-2'],
        'cleared'=>['وصول / پاس‌شده','با تأیید نتیجه','check-circle-2'],
        'endorsed'=>['خرج‌شده','واگذارشده به شخص','user-round'],
        'bounced'=>['برگشتی','نیازمند پیگیری','rotate-ccw'],
    ];
    $filtered=filled($q)||$when||$kind||$state||$startDate||$endDate||filled($bank);
@endphp
<div class="cq-cards" role="group" aria-label="فیلتر وضعیت" wire:key="cq-status">
    @foreach($cards as $key=>[$title,$hint,$icon])
        <button data-state="{{ $key }}" wire:click="$set('state','{{ $state===$key?'':$key }}')" aria-pressed="{{ $state===$key?'true':'false' }}">
            <span>{{ $title }}<i data-lucide="{{ $icon }}"></i></span>
            <strong>{{ $counts->get($key,0) }} چک</strong><small>{{ $hint }}</small>
        </button>
    @endforeach
</div>
@if($calendar)
    <section class="tr-card cq-calendar" wire:key="month-{{ $offset }}">
        <div class="tr-section">
            <h2>تقویم سررسید <small>همهٔ چک‌های باز، مستقل از فیلترها</small></h2>
            <div class="tr-actions">
                <button class="tr-icon" wire:click="moveMonth(-1)" aria-label="ماه قبل"><i data-lucide="chevron-right"></i></button>
                <strong>{{ $month->format('F Y') }}</strong>
                <button class="tr-icon" wire:click="moveMonth(1)" aria-label="ماه بعد"><i data-lucide="chevron-left"></i></button>
                <button class="tr-link" wire:click="moveMonth(0)">ماه جاری</button>
            </div>
        </div>
        <div class="cq-dates">
            @foreach(['ش','ی','د','س','چ','پ','ج'] as $label)<small>{{ $label }}</small>@endforeach
            @for($i=0;$i<$month->getDayOfWeek();$i++)<span></span>@endfor
            @for($i=0;$i<$month->getMonthDays();$i++)
                @php
                    $day=$i?$month->addDays($i):$month;
                    $iso=$day->toCarbon()->toDateString();
                    $number=$days->get($iso,0);
                @endphp
                <button wire:click="day('{{ $day->format('Y/m/d') }}')" aria-label="{{ $day->format('Y/m/d') }}، {{ $number }} چک باز"
                    @disabled(!$number) @class(['is-today'=>$today->toDateString()===$iso, 'is-picked'=>$startDate===$iso && $endDate===$iso])>
                    {{ $i+1 }} @if($number)<b>{{ $number }}</b>@endif
                </button>
            @endfor
        </div>
    </section>
@endif
<section class="tr-card tr-register" wire:key="cq-list">
    <div class="tr-section">
        <h2>دفتر چک <small aria-live="polite">{{ $rows->total() }} چک</small></h2>
        <div class="tr-actions">
            @if($counts->get('pending'))<button class="tr-link cq-pending" wire:click="$set('state','pending')">{{ $counts->get('pending') }} در انتظار تأیید</button>@endif
            @if($filtered)<button class="tr-link" wire:click="clearFilters"><i data-lucide="x"></i>نمایش همهٔ چک‌ها</button>@endif
        </div>
    </div>
    <div class="tr-filters">
        <div class="tr-tabs" role="group" aria-label="نوع چک">
            @foreach([''=>'همه','in'=>'دریافتی','out'=>'پرداختی','guarantee'=>'تضمینی'] as $key=>$name)
                <button wire:click="$set('kind','{{ $key }}')" aria-pressed="{{ $kind===$key?'true':'false' }}">{{ $name }}</button>
            @endforeach
        </div>
        <label class="tr-search"><i data-lucide="search"></i><input aria-label="جست‌وجوی چک" wire:model.live.debounce.300ms="q" type="search" maxlength="90" placeholder="شماره چک، طرف‌حساب یا بانک…"></label>
        <button class="tr-btn" @click="more=!more" :aria-expanded="more"><i data-lucide="sliders-horizontal"></i>فیلترها</button>
    </div>
    <form class="tr-grid tr-more" x-show="more" x-cloak wire:submit="applyDates">
        <label>وضعیت<select wire:model.live="state"><option value="">همهٔ وضعیت‌ها</option>@foreach(ChequeBook::STATES as $key=>$name)<option value="{{ $key }}">{{ $name }}</option>@endforeach</select></label>
        <label>بانک صادرکننده<select wire:model.live="bank"><option value="">همهٔ بانک‌ها</option>@foreach($issuers as $name)<option value="{{ $name }}">{{ $name }}</option>@endforeach</select></label>
        <label>از سررسید<input wire:model="from" dir="ltr" maxlength="10" placeholder="۱۴۰۵/۰۱/۰۱"></label>
        <label>تا سررسید<input wire:model="to" dir="ltr" maxlength="10" placeholder="۱۴۰۵/۱۲/۲۹"></label>
        <button class="tr-btn" type="submit">اعمال بازه</button>
    </form>
    <div class="cq-scope">
        @foreach(['overdue'=>'سررسید گذشته','today'=>'امروز','week'=>'۷ روز پیش رو'] as $key=>$label)
            <button type="button" class="tr-link" wire:click="$set('when','{{ $when===$key?'':$key }}')" aria-pressed="{{ $when===$key?'true':'false' }}">{{ $label }}</button>
        @endforeach
        @if($state)<span class="tr-tag">{{ ChequeBook::STATES[$state]??'' }}</span>@endif
        @if(filled($bank))<span class="tr-tag">{{ $bank }}</span>@endif
        @if($startDate||$endDate)<small>سررسید {{ $startDate?$date($startDate):'ابتدا' }} @if($endDate!==$startDate) تا {{ $endDate?$date($endDate):'انتها' }} @endif</small>@endif
        <small wire:loading.delay>در حال به‌روزرسانی…</small>
    </div>
    @if($rows->isNotEmpty())
        <table class="tr-table">
            <thead><tr>@foreach(['شماره / نوع','طرف‌حساب / محل','سررسید','مبلغ · تومان','وضعیت','عملیات'] as $label)<th scope="col">{{ $label }}</th>@endforeach</tr></thead>
            <tbody>
            @foreach($rows as $item)
                @php
                    $place=match($item->state){
                        'collecting'=>$item->account_name,'endorsed'=>$item->recipient_name,'issued'=>$item->party_name,
                        'cleared'=>$item->recipient_name??$item->account_name,'returned','bounced'=>($item->state==='returned')===($item->kind==='in')?$item->party_name:$item->location,default=>$item->location
                    };
                @endphp
                <tr wire:key="cq-{{ $item->id }}">
                    <td><button class="tr-link" wire:click="show({{ $item->id }})"><bdi dir="ltr">{{ $item->serial }}</bdi></button><small>{{ ChequeBook::KINDS[$item->kind] }}{{ $item->purpose==='guarantee'?' · تضمینی':'' }}</small></td>
                    <td><strong>{{ $item->party_name }}</strong><small>{{ $item->bank }} · {{ $place }}</small></td>
                    <td><bdi dir="ltr">{{ $date($item->due) }}</bdi>@if(in_array($item->state,ChequeBook::OPEN,true) && $item->due<=$today->toDateString())<small class="tr-out">{{ $item->due===$today->toDateString()?'امروز':'سررسید گذشته' }}</small>@endif</td>
                    <td><strong>{{ $money($item->amount) }}</strong><small class="cq-unit">تومان</small></td>
                    <td><span class="tr-tag" data-state="{{ $item->state }}">{{ $caption($item) }}</span></td>
                    <td><button class="tr-link cq-open" wire:click="show({{ $item->id }})">پروندهٔ چک<i data-lucide="chevron-left"></i></button></td>
                </tr>
            @endforeach
            </tbody>
        </table>
        @if($rows->hasPages())<div class="tr-pages">{{ $rows->links() }}</div>@endif
    @else
        <div class="tr-empty">
            <span class="tr-mark"><i data-lucide="{{ $filtered?'search':'book-open-text' }}"></i></span>
            <h2>{{ $filtered?'چکی با این مشخصات پیدا نشد':'هنوز چکی ثبت نشده است' }}</h2>
            @if($filtered)<button class="tr-link" wire:click="clearFilters">پاک کردن فیلترها</button>
            @elseif($canWrite)<p>با «ثبت چک جدید» اولین پرونده را بسازید.</p>@endif
        </div>
    @endif
</section>
