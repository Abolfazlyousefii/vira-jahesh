@use('Modules\Accounting\Actions\TrialBalanceReport', 'Trial')
@php
    $span = array_filter(['year'=>$year->id,'from'=>$from,'to'=>$to], fn($v)=>filled($v));
    $drill = fn ($depth,$id) => $link('trial',['level'=>$depth,'branch'=>$id,'columns'=>$columns]+$span);
    $levels = Trial::LEVELS;
    $groups = array_slice(Trial::PAIRS,-intdiv($columns,2));
@endphp
<section class="acct-card gl-register tb-report" aria-label="گزارش تراز آزمایشی">
    @include('accounting::report-period')
    @if($rangeError)
        <p class="acct-feedback acct-error" role="alert">{{ $rangeError }}</p>
    @elseif($trial)
        <div class="tb-toolbar">
            <a class="acct-button" href="{{ route('panel.accounting.statements', $span) }}"><i data-lucide="chart-no-axes-combined" aria-hidden="true"></i>صورت‌های مالی</a>
            <nav class="tb-levels" aria-label="سطح گزارش">
                @foreach($levels as $key=>$name)
                    @php
                        $sameLeaf = $trial->branch && $trial->detailed && in_array($key,['detail','center'],true);
                    @endphp
                    <a href="{{ $link('trial',['level'=>$key,'branch'=>$sameLeaf ? $branch : null,'columns'=>$columns]+$span) }}" @if($key === $level) aria-current="page" @endif>{{ $name }}</a>
                @endforeach
            </nav>
            <div class="tb-options">
                @unless($trial->detailed)
                    <label class="tb-check"><input type="checkbox" wire:model.live="includeUnusedAccounts"> حساب‌های بدون گردش</label>
                @endunless
                <select wire:model.live="columns" aria-label="تعداد ستون‌های تراز">
                    <option value="6">۶ ستونی</option><option value="4">۴ ستونی</option><option value="2">۲ ستونی</option>
                </select>
            </div>
        </div>
        @if($parent = $trial->branch)
            <div class="tb-branch">
                <i data-lucide="list-tree" aria-hidden="true"></i>
                <span>{{ [1=>'گروه',2=>'کل',3=>'معین'][$parent->level] }} <bdi>{{ $parent->code }}</bdi> · <strong>{{ $parent->name }}</strong></span>
                <a href="{{ $link('trial',array_diff_key($trialFilters,['branch'=>true])) }}">حذف محدودیت حساب <i data-lucide="x" aria-hidden="true"></i></a>
            </div>
        @endif
        <div class="tb-filters">
            <div class="tb-state" role="status">
                <strong>{{ $trialPage->total() }} ردیف</strong>
                @if($trial->filtered)
                    <span>نتایج فیلترشده</span>
                @elseif($trialPage->total() && ($trial->totals->debit || $trial->totals->credit || $trial->totals->opening_debit || $trial->totals->opening_credit))
                    <span @class(['tb-flag','tb-warning'=>!$trial->balanced])>
                        <i data-lucide="{{ $trial->balanced ? 'check' : 'scale' }}" aria-hidden="true"></i>
                        {{ $trial->balanced ? 'تراز است' : 'اختلاف در تراز' }}
                    </span>
                @endif
            </div>
            <label class="acct-journal-search">
                <i data-lucide="search" aria-hidden="true"></i>
                <input type="search" wire:model.live.debounce.300ms="search" maxlength="100" aria-label="جست‌وجو در تراز" placeholder="{{ $trial->detailed ? 'کد یا نام حساب و '.$levels[$level].'…' : 'کد یا نام حساب…' }}">
            </label>
            <select wire:model.live="balance" aria-label="ماندهٔ پایان دوره">
                @foreach(Trial::BALANCES as $value=>$label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
            </select>
            @if($balance !== 'all' || $search !== '' || ($includeUnusedAccounts && !$trial->detailed))
                <button type="button" class="fr-clear" wire:click="clearTrialFilters"><i data-lucide="x" aria-hidden="true"></i> پاک کردن</button>
            @endif
        </div>
        <div class="tb-results">
            <p class="tb-wait" wire:loading.delay wire:target="balance,search,columns,includeUnusedAccounts,applyJournalRange,clearPeriod,clearTrialFilters,yearId,gotoPage,nextPage,previousPage" role="status">در حال به‌روزرسانی تراز…</p>
            @if($trialPage->isNotEmpty())
                <div class="tb-scroll" tabindex="0" role="region" aria-label="مبالغ تراز به تومان">
                    <table class="tb-grid" aria-label="تراز {{ $levels[$level] }} به تومان">
                        <thead>
                            <tr>
                                <th rowspan="2" scope="col">{{ $trial->detailed ? $levels[$level].' و حساب معین' : 'حساب '.$levels[$level] }}</th>
                                @foreach($groups as $title)<th colspan="2" scope="colgroup">{{ $title }}</th>@endforeach
                                <th rowspan="2" scope="col">گزارش</th>
                            </tr>
                            <tr>@foreach($groups as $title)<th scope="col">بدهکار</th><th scope="col">بستانکار</th>@endforeach</tr>
                        </thead>
                        <tbody>
                            @foreach($trialPage as $row)
                                @php
                                    $segmentKey = $trial->detailed ? $row->axis.'-'.$row->axis_id : null;
                                    $ledgerUrl = $link('ledger',['account'=>$row->id,'segment'=>$segmentKey]+$span);
                                    $nextLevel = ['group'=>'general','general'=>'account','account'=>'detail'][$level] ?? null;
                                    $label = $trial->detailed ? $row->caption : $row->name;
                                    $displayCode = $trial->detailed ? Trial::detailCode($row) : $row->code;
                                @endphp
                                <tr wire:key="tb-{{ $level }}-{{ $row->id }}-{{ $segmentKey }}">
                                    <th scope="row">
                                        <a class="tb-name" href="{{ $ledgerUrl }}" aria-label="گردش {{ $label }} · {{ $row->code }}">
                                            @if(filled($displayCode))<bdi dir="ltr">{{ $displayCode }}</bdi>@endif
                                            <span>{{ $label }}</span>
                                        </a>
                                        @if($trial->detailed)<small><bdi>{{ $row->code }}</bdi> · {{ $row->name }}</small>@endif
                                        @unless($row->active)<small>بایگانی</small>@endunless
                                    </th>
                                    @include('accounting::trial-amounts',['record'=>$row])
                                    <td class="tb-open">
                                        @if($nextLevel)
                                            <a href="{{ $drill($nextLevel,$row->id) }}" aria-label="{{ $levels[$nextLevel] }}‌های {{ $row->name }}">{{ $levels[$nextLevel] }} <i data-lucide="chevron-left" aria-hidden="true"></i></a>
                                        @else
                                            <a href="{{ $ledgerUrl }}" aria-label="ریز گردش {{ $label }} · {{ $row->code }}">گردش <i data-lucide="chevron-left" aria-hidden="true"></i></a>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot><tr>
                            <th scope="row">{{ $trial->filtered ? 'جمع نتایج' : 'جمع کل' }} <small>تومان</small></th>
                            @include('accounting::trial-amounts',['record'=>$trial->totals, 'footer'=>true])
                            <td class="tb-open"></td>
                        </tr></tfoot>
                    </table>
                </div>
                <div class="tb-foot">
                    <span>برای دیدن گردش، نام حساب را انتخاب کنید.</span>
                    @if($trialPage->hasPages())<div class="acct-pager">{{ $trialPage->links() }}</div>@endif
                </div>
            @else
                <div class="tb-empty">
                    <i data-lucide="scale" aria-hidden="true"></i>
                    <strong>{{ $trial->filtered ? 'ردیفی با این فیلترها پیدا نشد.' : 'در این بازه مانده یا گردش قطعی وجود ندارد.' }}</strong>
                    <span>{{ $trial->filtered ? 'فیلتر یا محدودهٔ حساب را تغییر دهید.' : 'بازهٔ گزارش یا سال مالی دیگری را انتخاب کنید.' }}</span>
                </div>
            @endif
        </div>
    @endif
</section>
