@use('Modules\Accounting\Actions\ExpenseBook')
@use('Morilog\Jalali\Jalalian')
@php
    $review=$mode==='review';
    $h=$review?(object)$preview['header']:$item;
    $lines=$review?$preview['lines']:$item->preview;
    $note=$review?$preview['note']:($item->payload['note']??null);
    $editable=!$review && $write && in_array($item->status,['draft','returned'],true) && ($item->author_id===auth()->id() || auth()->user()->hasRole('owner'));
    $approvable=!$review && $post && $item->status==='pending';
@endphp
<div class="ex-layout">
    <div class="tr-stack">
        <section class="tr-card">
            <div class="tr-section"><h2>{{ $h->title }}</h2>
                @if($review)<span class="ex-badge pending">پیش‌نمایش سند</span>
                @else<span class="ex-badge {{ $item->status }}">{{ $states[$item->status] }}</span>@endif
            </div>
            <div class="ex-values">
                <div><small>تاریخ</small><bdi dir="ltr">{{ $date($h->date) }}</bdi></div>
                <div><small>نوع برگه</small><strong>{{ $h->category_name?:$kinds[$h->kind] }}</strong></div>
                <div><small>روش</small><strong>{{ $methods[$h->method] }}</strong></div>
                <div><small>مبلغ (تومان)</small><strong>{{ $money($h->amount) }}</strong></div>
                @if($h->fund_id)<div><small>تنخواه</small><strong>{{ $funds[$h->fund_id]->name }}</strong></div>@endif
                @if($h->party_name)<div><small>طرف‌حساب</small><strong>{{ $h->party_name }}</strong></div>@endif
                @if(filled($h->reference))<div><small>شمارهٔ مدرک</small><bdi>{{ $h->reference }}</bdi></div>@endif
                @if(filled($h->tracking))<div><small>پیگیری بانک</small><bdi>{{ $h->tracking }}</bdi></div>@endif
            </div>
            @if($note)<div class="tr-sum">{{ $note }}</div>@endif
            @if($review && $preview['proof'])<div class="tr-sum">مدرک جدید ضمیمه شده است.</div>
            @elseif($item?->proof_path)<div class="tr-sum"><a class="tr-link" href="{{ route('panel.accounting.expenses.proof',['id'=>$item->id]) }}"><i data-lucide="paperclip"></i>دریافت مدرک</a></div>@endif
            <div class="tr-section"><h2>{{ $item?->journal_id?'ردیف‌های سند اولیه':'پیش‌نمایش ثبت حسابداری' }}</h2><small>تومان</small></div>
            @if(filled($preview['ruleCaption'] ?? null) && $review)<div class="tr-sum">شرح سند · {{ $preview['ruleCaption'] }}</div>@endif
            <table class="tr-table ex-journal">
                <thead><tr><th>معین و تفصیلی</th><th>بدهکار</th><th>بستانکار</th></tr></thead>
                <tbody>
                    @foreach($lines as $line)
                        <tr><td>{{ $line['label'] }}<small>{{ implode(' · ',array_filter([$line['party_name'],$line['detail_name'],$line['center_name']])) }}</small></td>
                            <td><bdi>{{ $line['debit']?$money($line['debit']):'—' }}</bdi></td><td><bdi>{{ $line['credit']?$money($line['credit']):'—' }}</bdi></td></tr>
                    @endforeach
                </tbody>
                <tfoot><tr><th>جمع</th><th>{{ $money(array_sum(array_column($lines,'debit'))) }}</th><th>{{ $money(array_sum(array_column($lines,'credit'))) }}</th></tr></tfoot>
            </table>
        </section>
        @if(!$review && $item->status==='posted' && $item->method==='due')
        <section class="tr-card">
            <div class="tr-section"><h2>تطبیق با پرداخت‌ها</h2><strong>مانده {{ $money($item->remaining) }} تومان</strong></div>
            @foreach($links as $link)
                <div class="tr-section"><span>{{ $link->cheque_id?'چک '.$link->cheque_id:'پرداخت '.$link->voucher_id }} · {{ $money($link->amount) }} تومان</span>
                    @if($link->cheque_id?$cheque:$cash)<button class="tr-link" wire:click="detach({{ $link->id }})" wire:confirm="فقط ارتباط با این هزینه برداشته شود؟ اصل پرداخت باقی می‌ماند.">برداشتن ارتباط</button>@endif
                </div>
            @endforeach
            @if($item->remaining && ($cash || $cheque))
                <div class="ex-fields">
                    <div class="tr-actions ex-wide">
                        @if($cash)<button class="tr-btn {{ $source==='voucher'?'tr-primary':'' }}" wire:click="$set('source','voucher')">پرداخت خزانه</button>@endif
                        @if($cheque)<button class="tr-btn {{ $source==='cheque'?'tr-primary':'' }}" wire:click="$set('source','cheque')">چک پرداختی</button>@endif
                    </div>
                    @if($payments->count())
                        <label class="ex-wide" wire:key="ex-payment-{{ $source }}">پرداخت آزاد همین شخص
                            <select wire:model="payment"><option value="">انتخاب پرداخت</option>@foreach($payments as $p)<option value="{{ $p->id }}">{{ $p->title }} · {{ $date($p->date) }} · {{ $money($p->amount) }} تومان</option>@endforeach</select>
                        </label>
                        <button class="tr-btn" wire:click="allocate" wire:loading.attr="disabled">اتصال به هزینه</button>
                    @else<p class="tr-help ex-wide">پرداخت آزادی برای این شخص، از تاریخ هزینه و تا سقف مانده پیدا نشد.</p>@endif
                    <div class="tr-actions ex-wide">
                        @if($cash)<a class="tr-link" href="{{ route('panel.accounting.treasury',['action'=>'payment','person'=>$item->party_id]) }}">ثبت پرداخت در خزانه<i data-lucide="arrow-left"></i></a>@endif
                        @if($cheque)<a class="tr-link" href="{{ route('panel.accounting.cheques') }}">دفتر چک‌ها<i data-lucide="arrow-left"></i></a>@endif
                    </div>
                    <p class="tr-help ex-wide">اتصال، کل مبلغ یک پرداخت را به این هزینه اختصاص می‌دهد. سند دیگری صادر نمی‌شود.</p>
                </div>
            @endif
        </section>
        @endif
    </div>
    <aside class="tr-card ex-side">
        @if($review)
            <h2>تأیید نهایی</h2><p>سند قطعی در دفتر ثبت می‌شود. برای اصلاح آن، ثبت سند معکوس لازم است.</p>
            <button class="tr-btn tr-primary" wire:click="save('posted')" wire:loading.attr="disabled"><i data-lucide="check"></i>تأیید و ثبت قطعی</button>
        @else
            @if($item->journal_id)<a class="tr-btn tr-primary" href="{{ route('panel.accounting.journal',$item->journal_id) }}">سند حسابداری {{ $item->journal_no }}<i data-lucide="arrow-left"></i></a>@endif
            @if($editable || $approvable)
                @if($editable || $cash || $item->method==='due')<button class="tr-btn tr-primary" wire:click="resume">{{ $editable?'ویرایش برگه':'بررسی و تأیید' }}</button>@endif
                <details><summary>{{ $editable?'لغو برگه':'برگشت برای اصلاح' }}</summary>
                    <label>دلیل<textarea wire:model="reason" maxlength="400" rows="3"></textarea></label>
                    <button class="tr-btn" wire:click="decide('{{ $editable?'cancelled':'returned' }}')" wire:loading.attr="disabled">{{ $editable?'تأیید لغو':'برگشت به ثبت‌کننده' }}</button>
                </details>
            @endif
            <h2>تاریخچهٔ برگه</h2>
            @foreach($history as $ev)
                <div class="ex-event"><strong>{{ ($states+['linked'=>'اتصال پرداخت','released'=>'آزادسازی پرداخت'])[$ev->action] }}</strong>
                    <small>{{ $ev->name }} · <bdi dir="ltr">{{ Jalalian::fromCarbon(\Illuminate\Support\Carbon::parse($ev->created_at,'UTC')->setTimezone('Asia/Tehran'))->format('Y/m/d H:i') }}</bdi></small>
                    @if($ev->note)<p>{{ $ev->note }}</p>@endif
                </div>
            @endforeach
        @endif
    </aside>
</div>
