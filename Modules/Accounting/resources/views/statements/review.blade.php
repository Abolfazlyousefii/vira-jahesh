<div class="fs-flex fs-caption">
    <div><h2>کنترل یک دورهٔ کامل</h2><p>{{ $position['documents'] }} سند قطعی با احتساب افتتاحیه و پیش از بستن حساب‌ها</p></div>
    <span @class(['fs-badge','fs-wait'=>!$review['current']])>{{ $review['current']?'بازبینی شده':($review['previous']?'نیازمند بازبینی مجدد':'در انتظار بازبینی') }}</span>
</div>
@foreach([
    ['income','سود خالص در برابر نتیجه سال در ترازنامه',$position['profit']-$position['earnings']],
    ['balance','دارایی‌ها در برابر بدهی‌ها و حقوق مالکانه',$position['difference']],
    ['cash','ماندهٔ ابتدای دوره به‌علاوه خالص گردش در برابر ماندهٔ پایان',$cash['difference']],
] as [$key,$caption,$delta])
    <div class="fs-flex fs-check">
        <span>{{ $caption }}</span><strong @class(['fs-negative'=>$delta!==0])>اختلاف <bdi dir="ltr">{{ $money($delta) }}</bdi> تومان</strong>
        <a class="fs-link" data-nav href="{{ $url(['report'=>$key,'year'=>$period->id]) }}">{{ $tabs[$key] }}<i data-lucide="arrow-left"></i></a>
    </div>
@endforeach
<div class="fs-review">
    @if($review['blocks'])
        <div class="fs-note fs-caution"><strong>پیش از ثبت بازبینی</strong><ul>@foreach($review['blocks'] as $problem)<li>{{ $problem }}</li>@endforeach</ul></div>
    @endif
    @foreach($review['warnings'] as $warning)<p>{{ $warning }}</p>@endforeach
    @if($record=$review['current']??$review['previous'])
        <div class="fs-note">
            <strong>{{ $review['current']?'بازبینی این نسخه':'بازبینی نسخهٔ پیشین' }} · {{ $record['actor'] }} · {{ $record['date'] }}</strong>
            <p>{{ $record['note'] }}</p>
        </div>
    @endif
    @if($review['canReview'] && !$review['blocks'] && !$review['current'])
        <form data-write="review">
            <input type="hidden" name="year" value="{{ $period->id }}">
            <input type="hidden" name="digest" value="{{ $review['digest'] }}">
            <label>یادداشت بازبینی<textarea name="note" rows="2" maxlength="255" required placeholder="مبنای کنترل ارقام و نتیجهٔ بررسی"></textarea></label>
            <p class="fs-problem" role="alert" hidden></p>
            <button type="submit" class="fs-btn fs-primary"><i data-lucide="check"></i>ثبت بازبینی این نسخه</button>
        </form>
    @endif
    <p>بازبینی داخلی فقط برای ارقام همین نسخه معتبر است. سند حسابداری و وضعیت سال مالی تغییری نمی‌کند.</p>
</div>
