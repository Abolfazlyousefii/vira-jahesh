@use('Modules\Accounting\Actions\FiscalClosing')
@use('Modules\Accounting\Actions\Ledger')
@php
    $fy = $fiscal;
    $canClose = $canConfigure && auth()->user()->can('accounting-posting.manage');
    $money = fn ($v) => Ledger::formatAmount(abs($v));
    $result = $fy->history?->result ?? $fy->result;
    $labels = FiscalClosing::LABELS;
    $active = isset($labels[$proposal]) ? $proposal : 'opening';
    $draftUrl = $link('journals',['status'=>'draft']);
    $journalUrl = fn($id) => route('panel.accounting.journal',$id);
@endphp
<div class="fy-body" x-data @fiscal-create.window="$nextTick(() => $el.querySelector('.fy-create input')?.focus())" @fiscal-review.window="$nextTick(() => $refs.reason?.focus())">
    @if($creatingYear && $canConfigure)
        <section class="acct-card fy-create">
            <div><h2>افزودن سال مالی</h2><p>برای انتقال، شروع سال جدید باید روز بعد از پایان سال مبدأ باشد. با ایجاد سال، سندی ثبت نمی‌شود.</p></div>
            @include('accounting::year-form')
        </section>
    @endif
    <section class="acct-card fy-periods" aria-label="مسیر انتقال">
        <div>
            <span class="fy-caption"><i data-lucide="calendar-days"></i> سال مبدأ <span class="fy-badge">{{ $year->closed_at ? 'بسته' : 'باز' }}</span></span>
            <h2>{{ $year->name }}</h2>
            <p><bdi>{{ $dates($year->starts_on) }}</bdi> تا <bdi>{{ $dates($year->ends_on) }}</bdi></p>
        </div>
        <i data-lucide="arrow-left" class="fy-arrow" aria-hidden="true"></i>
        <div>
            <span class="fy-caption"><i data-lucide="calendar-plus"></i> سال مقصد</span>
            @if($fy->next)
                <h2><a href="{{ $link('years',['year'=>$fy->next->id]) }}">{{ $fy->next->name }} <i data-lucide="chevron-left"></i></a></h2>
                <p><bdi>{{ $dates($fy->next->starts_on) }}</bdi> تا <bdi>{{ $dates($fy->next->ends_on) }}</bdi></p>
            @else
                <h2>تعریف نشده</h2>
                <p>شروع از <bdi>{{ $dates($fy->nextDate) }}</bdi></p>
            @endif
        </div>
        <div class="fy-result">
            <span class="fy-caption"><i data-lucide="chart-no-axes-combined"></i> {{ $year->closed_at ? 'نتیجهٔ دوره' : 'نتیجهٔ اسناد قطعی' }}</span>
            @if($year->closed_at && !$fy->history)
                <h2>بدون سابقهٔ انتقال</h2>
            @elseif(isset($fy->blocks['account']) || isset($fy->blocks['balance']))
                <h2>نیاز به بررسی</h2>
            @elseif(!$fy->posted)
                <h2>بدون ثبت قطعی</h2>
            @else
                <h2 @class(['fy-loss'=>$result < 0])><bdi>{{ $money($result) }}</bdi> {{ $result > 0 ? 'سود' : ($result < 0 ? 'زیان' : 'سر‌به‌سر') }}</h2>
            @endif
            <a href="{{ $link('trial') }}">مشاهدهٔ تراز آزمایشی <i data-lucide="chevron-left"></i></a>
        </div>
    </section>
    @if($fy->previous)
        <div class="fy-reference">
            <i data-lucide="arrow-left-right"></i>
            <a href="{{ $link('years',['year'=>$fy->previous->source_id]) }}">سوابق انتقال از {{ $years->firstWhere('id',$fy->previous->source_id)?->name }}</a>
            @if($fy->previous->opening_id)<a href="{{ $journalUrl($fy->previous->opening_id) }}">مشاهدهٔ سند افتتاحیه <i data-lucide="external-link"></i></a>@else<span>بدون ماندهٔ افتتاحیه</span>@endif
        </div>
    @endif
    @if($year->closed_at)
        <section class="acct-card fy-history">
            <div class="fy-head"><h2><i data-lucide="history"></i> {{ $fy->history ? 'سوابق بستن سال و انتقال مانده‌ها' : 'ثبت سند در این سال قفل است' }}</h2>
                <bdi>{{ $dates(\Illuminate\Support\Carbon::parse($year->closed_at,'UTC')->setTimezone('Asia/Tehran')->toDateString()) }}</bdi>
            </div>
            <p>{{ $year->closing_reason }}</p>
            @if($fy->history)
                @if($fy->history->valuation_review)
                    <p class="fy-warning">بررسی مغایرت بهای فروش هنگام بستن سال تأیید شد. {{ $fy->history->valuation_review }}</p>
                @endif
                @foreach($labels as $key=>$name)
                    @php($docId = $fy->history->{$key.'_id'})
                    <div class="fy-history-row"><strong>{{ $name }}</strong>
                    @if($docId)<a href="{{ $journalUrl($docId) }}">مشاهدهٔ سند <i data-lucide="chevron-left"></i></a>
                    @else<span>بدون مانده · سندی نیاز نبود</span>@endif</div>
                @endforeach
            @endif
        </section>
    @else
        <div class="fy-layout">
            <section class="acct-card fy-preview" aria-label="پیش‌نمایش اسناد">
                <div class="fy-head"><h2><i data-lucide="files"></i> پیش‌نمایش اسناد</h2><span class="fy-badge">ثبت نشده</span></div>
                <div class="fy-picks" role="group" aria-label="نوع سند پیشنهادی">
                    @foreach($labels as $key=>$label)
                        <button type="button" wire:click="showProposal('{{ $key }}')" aria-pressed="{{ $key === $active ? 'true':'false' }}">
                            {{ ['result'=>'حساب‌های موقت','closing'=>'اختتامیه','opening'=>'افتتاحیه'][$key] }}
                            <bdi>{{ count($fy->documents[$key]) }}</bdi>
                        </button>
                    @endforeach
                </div>
                <div class="fy-meta"><strong>{{ $labels[$active] }}</strong><bdi>{{ $dates($active === 'opening' ? $fy->nextDate : $year->ends_on) }}</bdi></div>
                @if($fy->drafts)
                    <p class="fy-tip">این محاسبه فقط شامل اسناد قطعی است. <a href="{{ $draftUrl }}">{{ $fy->drafts }} پیش‌نویس باز</a></p>
                @endif
                <div class="fy-data" wire:key="proposal-{{ $active }}-{{ $year->id }}">
                    @if(isset($fy->blocks['account']) || isset($fy->blocks['balance']) || isset($fy->blocks['equity']))
                        <p class="fy-nodata">برای مشاهدهٔ مبالغ معتبر، موارد مشخص‌شده در کنترل‌های پایان سال را برطرف کنید.</p>
                    @elseif($fy->documents[$active])
                        <table aria-label="ردیف‌های {{ $labels[$active] }} به تومان">
                            <thead><tr><th scope="col">حساب و تفصیلی</th><th scope="col">بدهکار</th><th scope="col">بستانکار</th></tr></thead>
                            <tbody>
                                @foreach(array_slice($fy->documents[$active],0,max(15,$visibleLines)) as $row)
                                    <tr>
                                        <th scope="row"><bdi>{{ $row['code'] }}</bdi> {{ $row['name'] }}
                                            @if($sub = implode(' · ',array_filter([$row['party_name'],$row['detail_name'],$row['center_name']])))<small>{{ $sub }}</small>@endif
                                        </th>
                                        <td><bdi>{{ $row['debit'] ? $money($row['debit']) : '–' }}</bdi></td>
                                        <td><bdi>{{ $row['credit'] ? $money($row['credit']) : '–' }}</bdi></td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot><tr><th scope="row">جمع کل <small>تومان</small></th><td><bdi>{{ $money($fy->totals[$active]['debit']) }}</bdi></td><td><bdi>{{ $money($fy->totals[$active]['credit']) }}</bdi></td></tr></tfoot>
                        </table>
                        @if(count($fy->documents[$active]) > $visibleLines)
                            <button type="button" class="acct-button fy-more" wire:click="$set('visibleLines', {{ $visibleLines + 25 }})">نمایش ردیف‌های بیشتر</button>
                        @endif
                    @else
                        <div class="fy-nodata"><i data-lucide="clipboard-check"></i><strong>مانده‌ای برای این سند وجود ندارد.</strong><p>برای ردیف‌های با ماندهٔ صفر سند صادر نمی‌شود.</p></div>
                    @endif
                </div>
                <p class="fy-explain">{{ ['opening'=>'ماندهٔ حساب‌های دائمی با همان تفصیلی و مرکز به ابتدای سال بعد منتقل می‌شود.','closing'=>'ماندهٔ هر حساب دائمی در سمت مقابل ثبت می‌شود تا سال مبدأ با ماندهٔ صفر بسته شود.','result'=>'درآمد، بهای تمام‌شده و هزینه‌ها بسته می‌شوند و خالص آن‌ها به حساب انتخابی می‌رود.'][$active] }}</p>
            </section>
            <aside class="acct-card fy-checks">
                <div class="fy-head"><h2><i data-lucide="list-checks"></i> کنترل‌های پایان سال</h2></div>
                <ul>
                    @foreach(['empty'=>'اسناد قطعی','drafts'=>'پیش‌نویس‌ها','treasury'=>'خزانه‌داری','expenses'=>'برگه‌های هزینه','purchases'=>'فاکتورهای خرید','pos'=>'فروش‌های صندوق','returns'=>'مرجوعی فروش','valuation'=>'بهای خروج فروش','balance'=>'توازن اسناد','next'=>'آمادگی سال مقصد','account'=>'حساب‌های دارای مانده'] as $key=>$title)
                        @if(in_array($key,['account','treasury','expenses','purchases','valuation','pos','returns'],true) && !isset($fy->blocks[$key])) @continue @endif
                        <li @class(['fy-blocked'=>isset($fy->blocks[$key])])>
                            <i data-lucide="{{ isset($fy->blocks[$key]) ? 'clock-alert':'check-circle-2' }}"></i>
                            <div><strong>{{ $title }}</strong>
                                @if(isset($fy->blocks[$key]))<p>{{ $fy->blocks[$key] }}</p>@endif
                            </div>
                            @if($key==='returns' && \Modules\Accounting\Support\ReturnAccess::visible('sale'))<a href="{{ route('panel.accounting.returns',['side'=>'sale','year'=>$year->id,'mode'=>'pending']) }}">بررسی مرجوعی‌ها</a>@endif
                            @if($key==='pos' && \Modules\Accounting\Actions\PosPosting::visible())<a href="{{ route('panel.accounting.collections',['year'=>$year->id,'mode'=>'pos']) }}">بررسی صف صندوق</a>@endif
                            @if($key==='expenses' && auth()->user()->can('accounting-expenses.view'))<a href="{{ route('panel.accounting.expenses',['year'=>$year->id]) }}">بررسی</a>@endif
                            @if($key==='treasury' && auth()->user()->can('accounting-treasury.view'))<a href="{{ route('panel.accounting.treasury',['year'=>$year->id,'state'=>'draft']) }}">بررسی</a>@elseif($key==='next' && !$fy->next && $canConfigure && !$creatingYear)<button type="button" class="fy-add" wire:click="showYearForm">تعریف سال</button>@elseif($key==='drafts' && $fy->drafts)<a href="{{ $draftUrl }}">بررسی</a>@elseif($key==='empty')<a href="{{ $link('journals',['status'=>'posted']) }}">{{ $fy->posted }} سند</a>@endif
                        </li>
                    @endforeach
                </ul>
                <div class="fy-steps acct-form">
                    @if($fy->valuationWarning)
                        <p class="fy-warning" role="status">{{ $fy->valuationWarning }}</p>
                    @endif
                    <label>حساب انتقال سود و زیان
                        <select wire:model.live.number="equityId" @disabled(!$canClose || $reviewDigest)>
                            @unless($fy->equityId)<option value="">انتخاب حساب</option>@endunless
                            @foreach($fy->choices as $option)<option value="{{ $option->id }}">{{ $option->code }} · {{ $option->name }}</option>@endforeach
                        </select>
                    </label>
                    @if(isset($fy->blocks['equity']))<p class="acct-field-error">{{ $fy->blocks['equity'] }}</p>@endif
                    @error('rollover')<p class="acct-field-error" role="alert">{{ $message }}</p>@enderror
                    @if($canClose)
                        @if($reviewDigest)
                            <form class="acct-form" wire:submit="confirmRollover">
                                <p class="fy-warning">با تأیید، اسناد پیشنهادی قطعی می‌شوند و ثبت در {{ $year->name }} برای همیشه بسته می‌شود.</p>
                                @if($year->ends_on > now('Asia/Tehran')->toDateString())<p class="fy-warning">هنوز به پایان این سال مالی نرسیده‌اید. با بستن زودهنگام، ثبت سند برای روزهای باقی‌مانده هم متوقف می‌شود.</p>@endif
                                <label>علت بستن سال
                                    <input type="text" x-ref="reason" wire:model="closingReason" maxlength="500" required>
                                    @error('closingReason')<small class="acct-field-error">{{ $message }}</small>@enderror
                                </label>
                                @if($fy->valuationWarning)
                                    <label class="fy-agree"><input type="checkbox" wire:model="valuationAccepted" required> مغایرت بهای فروش و اثر آن بر سود سال را بررسی کردم.</label>
                                @endif
                                <label class="fy-agree"><input type="checkbox" wire:model="accepted" required> مانده‌ها و سال مقصد را بررسی کردم.</label>
                                @error('accepted')<p class="acct-field-error" role="alert">{{ $message }}</p>@enderror
                                <button type="submit" class="acct-button acct-primary" wire:loading.attr="disabled">بستن سال و ثبت انتقال</button>
                                <button type="button" class="acct-button" wire:click="cancelRollover">انصراف</button>
                            </form>
                        @else
                            <button class="acct-button acct-primary" type="button" wire:click="reviewRollover" wire:loading.attr="disabled" @disabled($fy->blocks)>بررسی نهایی <i data-lucide="arrow-left"></i></button>
                            @if(!$fy->blocks)<small>تا تأیید نهایی، سندی ثبت نمی‌شود.</small>@endif
                        @endif
                    @else
                        <p>انتقال به هر دو مجوز مدیریت سال مالی و ثبت قطعی نیاز دارد.</p>
                    @endif
                    @if($canConfigure && !$fy->posted && !$fy->drafts && !isset($fy->blocks['treasury']) && !isset($fy->blocks['expenses']) && !isset($fy->blocks['purchases']) && !isset($fy->blocks['pos']) && !isset($fy->blocks['returns']))
                        <details><summary>قفل سال خالی بدون انتقال</summary>
                            <form class="acct-form" wire:submit="closeYear">
                                <label>علت قفل دوره<input wire:model="closingReason" maxlength="500" required></label>
                                @error('closingReason')<small class="acct-field-error">{{ $message }}</small>@enderror
                                <button class="acct-button" wire:confirm="این سال خالی برای همیشه قفل شود؟" type="submit">قفل سال مالی</button>
                            </form>
                        </details>
                    @endif
                    <span role="status" wire:loading.delay>در حال بررسی دفتر…</span>
                </div>
            </aside>
        </div>
    @endif
</div>
