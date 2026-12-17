@use('Modules\Accounting\Actions\Treasury')
@php
    $review=$mode==='review';
    $data=$review?(object)$preview['header']:$voucher;
    $parts=$review?collect($preview['items'])->map(fn($i)=>(object)$i):$voucher->items;
@endphp
<div class="tr-editor" wire:key="tr-receipt-{{ $mode }}">
    <div class="tr-stack">
        <section class="tr-card">
            <div class="tr-section"><h2>{{ $data->party_name }}</h2><bdi dir="ltr">{{ $date($data->date) }}</bdi></div>
            <div class="tr-description">{{ $data->description }} @if($data->reference!==null)<small>مرجع · <bdi>{{ $data->reference }}</bdi></small>@endif</div>
            @foreach($parts as $part)
                <div class="tr-part"><strong>{{ Treasury::METHODS[$part->method] }}</strong><span>{{ $part->title }}</span><span>{{ $part->tracking!==null?'پیگیری '.$part->tracking:'—' }}</span><bdi>{{ $money($part->amount) }}</bdi></div>
            @endforeach
        </section>
        @if($review)
            <section class="tr-card">
                <div class="tr-section"><h2>پیش‌نمایش سند حسابداری</h2><span class="tr-tag tr-posted">تراز</span></div>
                @if(filled($preview['ruleCaption'] ?? null))<div class="tr-sum">شرح سند · {{ $preview['ruleCaption'] }}</div>@endif
                <table class="tr-table tr-preview">
                    <thead><tr><th>معین و تفصیلی</th><th>بدهکار</th><th>بستانکار</th></tr></thead>
                    <tbody>
                    @foreach($preview['lines'] as $line)
                        <tr><td>{{ $line['code'] }} · {{ $line['name'] }}<small>{{ $line['party_name']??$line['detail_name']??'' }}</small></td>
                            <td>{{ $line['debit']?$money($line['debit']):'—' }}</td><td>{{ $line['credit']?$money($line['credit']):'—' }}</td></tr>
                    @endforeach
                    </tbody>
                    <tfoot><tr><th>جمع</th><th>{{ $money($data->amount) }}</th><th>{{ $money($data->amount) }}</th></tr></tfoot>
                </table>
            </section>
        @endif
    </div>
    <aside class="tr-card tr-summary">
        <div class="tr-section"><h2>مبلغ کل · تومان</h2><span class="tr-tag">{{ $review?'پیش‌نمایش':Treasury::STATES[$voucher->state] }}</span></div>
        <div class="tr-stack">
            <bdi class="tr-amount">{{ $money($data->amount) }}</bdi>
            @if($review)
                <div class="tr-position">
                    @foreach(['before'=>'ماندهٔ فعلی','after'=>'پس از ثبت'] as $key=>$title)
                        <div><span>{{ $title }}</span><strong><bdi>{{ $money(abs($preview[$key])) }}</bdi> {{ $preview[$key]>0?'بدهکار':($preview[$key]<0?'بستانکار':'تسویه') }}</strong></div>
                    @endforeach
                    <small>{{ $receipt?'حساب دریافتنی':'حساب پرداختنی' }} شخص · کل سال مالی</small>
                </div>
                @if($receipt ? $preview['after']<0 : $preview['after']>0)
                    <p class="tr-caution">مبلغ از ماندهٔ قابل تسویه بیشتر است. مبلغ و نوع حساب را پیش از تأیید بررسی کنید.</p>
                @endif
                @if($canPost)
                    <p class="tr-help">تأیید، یک سند قطعی در دفتر ثبت می‌کند. اصلاح بعدی با سند معکوس انجام می‌شود.</p>
                    <button type="button" class="tr-btn tr-primary" wire:click="confirm" wire:loading.attr="disabled"><i data-lucide="check"></i>تأیید و ثبت قطعی</button>
                @else
                    <p class="tr-help">برای تأیید حسابدار، به فرم برگردید و پیش‌نویس را ذخیره کنید.</p>
                @endif
                <button type="button" class="tr-btn" wire:click="edit">بازگشت به فرم</button>
            @elseif($voucher->journal_id)
                <a class="tr-btn tr-primary" href="{{ route('panel.accounting.treasury.print',$voucher->id) }}" target="_blank" rel="noopener"><i data-lucide="printer"></i>چاپ برگه</a>
                <a class="tr-btn" href="{{ route('panel.accounting.journal',$voucher->journal_id) }}">سند حسابداری {{ $voucher->number }}</a>
                @if($voucher->reversal_id)<a class="tr-btn" href="{{ route('panel.accounting.journal',$voucher->reversal_id) }}">سند معکوس {{ $voucher->reversal_number }}</a>@endif
                <a class="tr-link" href="{{ route('panel.accounting.parties.show',['partyId'=>$voucher->party_id,'side'=>$receipt?'customer':'supplier','year'=>$year]) }}">گردش حساب شخص<i data-lucide="chevron-left"></i></a>
            @elseif($voucher->cancel_reason!==null)<p>علت لغو · {{ $voucher->cancel_reason }}</p>
            @else<p class="tr-help">این برگه هنوز در دفتر ثبت نشده است.</p>@endif
        </div>
    </aside>
</div>
