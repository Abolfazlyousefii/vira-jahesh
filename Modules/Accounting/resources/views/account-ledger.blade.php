@use('Modules\Accounting\Actions\Ledger')
@use('Modules\Accounting\Actions\PartyLedgerReport', 'Report')
@php
    $levels = [1 => 'گروه', 2 => 'کل', 3 => 'معین'];
    $chart = $accounts->keyBy('id');
    $path = collect();
    for ($node = $account; $node; $node = $chart->get($node->parent_id)) {
        $path->prepend($node);
    }
    $span = array_filter(['year' => $year->id, 'from' => $from, 'to' => $to], fn ($value) => filled($value));
    $browse = fn ($id) => $link('ledger', ['account' => $id] + $span + array_filter(['flow'=>$flow !== 'all' ? $flow : null,'source'=>$source !== 'all' ? $source : null,'q'=>trim($search)],fn ($value)=>filled($value)));
    $format = fn ($amount) => Ledger::formatAmount(abs((int) $amount));
@endphp
<section class="acct-card gl-chart" aria-label="انتخاب حساب" x-data="ledgerBrowser(@js(!$account))">
    <div class="gl-heading">
        @if($account)
            <nav class="gl-path" aria-label="مسیر حساب">
                @foreach($path as $node)
                    @unless($loop->first)<i data-lucide="chevron-left" aria-hidden="true"></i>@endunless
                    <a href="{{ $browse($node->id) }}" @if($loop->last) aria-current="page" @endif>
                        <small>{{ $levels[$node->level] }} <bdi>{{ $node->code }}</bdi></small>{{ $node->name }}
                    </a>
                @endforeach
            </nav>
            <button type="button" class="acct-button acct-small" aria-controls="gl-options" :aria-expanded="choosing"
                @click="choosing = !choosing; if(choosing) $nextTick(() => $refs.accountSearch.focus())">
                <i data-lucide="search" aria-hidden="true"></i> تغییر حساب
            </button>
        @else
            <h2>انتخاب حساب برای مشاهدهٔ گردش</h2>
        @endif
    </div>
    @if($account && $account->level === 3 && $accountTotals)
        <div class="tb-ledger-links">
            @if($segment !== '')
                <strong>{{ $accountTotals->segmentLabel }}</strong>
                <a href="{{ $browse($account->id) }}">همهٔ گردش معین <i data-lucide="x" aria-hidden="true"></i></a>
            @endif
            <a href="{{ $link('trial',['branch'=>$account->id, 'level'=>'detail']+$span) }}"><i data-lucide="list-tree" aria-hidden="true"></i> تراز تفصیلی</a>
            <a href="{{ $link('trial',['branch'=>$account->id, 'level'=>'center']+$span) }}">تراز مراکز و پروژه‌ها</a>
        </div>
    @endif
    @if($account && $account->level < 3)
        <div class="gl-children"><span>زیرحساب‌ها</span>
            @foreach($accounts->where('parent_id', $account->id) as $child)
                <a href="{{ $browse($child->id) }}"><bdi>{{ $child->code }}</bdi> {{ $child->name }}</a>
            @endforeach
        </div>
    @endif
    <div class="gl-options" id="gl-options" x-show="choosing" x-cloak @if($account) @keydown.escape="choosing = false; $el.parentElement.querySelector('button').focus()" @endif>
        <div class="fr-account-search">
            <label class="acct-journal-search">
                <i data-lucide="search" aria-hidden="true"></i>
                <input x-ref="accountSearch" type="search" placeholder="نام یا کد گروه، کل یا معین…" aria-label="جست‌وجوی حساب"
                    x-model="term" @keydown.enter.prevent="$nextTick(() => choose())" @keydown.arrow-down.prevent="step(1)">
            </label>
            <select x-model="group" aria-label="گروه حساب">
                <option value="">همهٔ گروه‌ها</option>
                @foreach($accounts->where('level',1) as $group)<option value="{{ $group->id }}">{{ $group->name }}</option>@endforeach
            </select>
        </div>
        <div class="gl-list" x-ref="chart" @keydown.arrow-down.prevent="step(1)" @keydown.arrow-up.prevent="step(-1)">
            @foreach($accounts as $option)
                @php($rootId = match((int) $option->level) {1=>$option->id, 2=>$option->parent_id, default=>$chart->get($option->parent_id)?->parent_id})
                <a href="{{ $browse($option->id) }}" data-code="{{ $option->code }}" data-level="{{ $option->level }}" data-search="{{ $option->code }} {{ $option->name }}" data-branch="{{ $rootId }}" x-show="includes($el.dataset.search, $el.dataset.branch)">
                    <small>{{ $levels[$option->level] }}</small><bdi>{{ $option->code }}</bdi>
                    <span>{{ $option->name }}{{ $option->active ? '' : ' · بایگانی' }}</span>
                </a>
            @endforeach
            <p class="gl-no-match" role="status">حسابی با این نام یا کد پیدا نشد.</p>
        </div>
    </div>
</section>
@if($account)
<section class="acct-card gl-register" aria-label="ریز گردش حساب">
    @include('accounting::report-period')
    @if($rangeError)
        <p class="acct-feedback acct-error" role="alert">{{ $rangeError }}</p>
    @elseif($accountTotals)
        <dl class="gl-metrics" aria-label="خلاصهٔ گردش حساب به تومان">
            @foreach(['opening'=>'ماندهٔ اول بازه','debit'=>'گردش بدهکار','credit'=>'گردش بستانکار','closing'=>'ماندهٔ پایان بازه'] as $key=>$label)
                @php($amount = $accountTotals->{$key})
                <div><dt>{{ $label }}</dt><dd><bdi dir="ltr">{{ $format($amount) }}</bdi>
                    @if(in_array($key,['opening','closing']))<small data-side="{{ $amount <=> 0 }}">{{ Report::balanceLabel($amount) }}</small>@endif
                </dd></div>
            @endforeach
        </dl>
        <div class="gl-tools">
            <div><h2>ریز گردش <small>{{ $activity->total() }} ردیف</small></h2>
                <span>مبالغ به تومان</span>
            </div>
            <input type="search" aria-label="جست‌وجو در گردش" wire:model.live.debounce.300ms="search" maxlength="100" placeholder="شماره سند، شرح، مدرک یا طرف‌حساب…">
            @include('accounting::flow-filter')
            <select wire:model.live="source" aria-label="منشأ سند">
                @foreach(Report::SOURCES as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
            </select>
            <div class="fr-actions">
                <a class="fr-icon" aria-label="چاپ گردش" title="چاپ گردش" href="{{ route('panel.accounting.ledger.output', ['format'=>'print'] + $ledgerFilters) }}"><i data-lucide="printer" aria-hidden="true"></i></a>
                <a class="fr-icon" aria-label="خروجی اکسل" title="خروجی اکسل" href="{{ route('panel.accounting.ledger.output', ['format'=>'xlsx'] + $ledgerFilters) }}"><i data-lucide="sheet" aria-hidden="true"></i></a>
            </div>
        </div>
        @if(filled($search) || $source !== 'all' || $flow !== 'all')<p class="gl-hint"><button type="button" class="fr-clear" wire:click="clearMovementFilters">پاک کردن فیلترها</button> فیلترها فقط ردیف‌های نمایشی را محدود می‌کنند. جمع‌ها و مانده‌ها برای کل بازه‌اند.</p>@endif
        <p wire:loading.delay role="status" class="gl-hint">در حال دریافت گردش…</p>
        @if($activity->count())
        <table class="gl-table" wire:loading.class="gl-wait" aria-label="ریز گردش {{ $account->name }} به تومان">
            <thead><tr><th scope="col">سند و تاریخ</th><th scope="col">شرح و طرف‌حساب</th><th scope="col">بدهکار</th><th scope="col">بستانکار</th><th scope="col">مانده پس از ثبت</th></tr></thead>
            <tbody>
            @foreach($activity as $item)
                <tr wire:key="gl-{{ $item->id }}">
                    <td><button class="fr-peek" type="button" aria-haspopup="dialog" title="پیش‌نمایش سند" @click="opener=$el; $wire.previewJournal({{ $item->journal_id }})" wire:loading.attr="disabled" wire:target="previewJournal"><i data-lucide="eye" aria-hidden="true"></i> سند <bdi>{{ Report::number($item->number) }}</bdi></button>
                        <small><bdi dir="ltr">{{ $dates($item->document_date) }}</bdi></small></td>
                    <td>
                        @if($account->level < 3)<a href="{{ $browse($item->account_id) }}">{{ $item->account_name }}</a> · @endif
                        {{ $item->description }}
                        <div class="gl-details">
                            @if($item->party_id && in_array($item->account_code, array_column(Report::ROLES,0),true))
                                <a href="{{ route('panel.accounting.parties.show', ['partyId'=>$item->party_id,'side'=>Report::roleForCode($item->account_code)] + $span) }}">{{ $item->party_name }}</a>
                            @elseif($item->party_name)<span>{{ $item->party_name }}</span>@endif
                            @if($item->detail_name)<span>{{ $item->detail_name }}</span>@endif
                            @if($item->center_name)<span>مرکز یا پروژه · {{ $item->center_name }}</span>@endif
                            @if(filled($item->note))<span>{{ $item->note }}</span>@endif
                            @if(filled($item->reference))<span>مدرک <bdi>{{ $item->reference }}</bdi></span>@endif
                            @if($item->reference_number)<span>معکوس سند <bdi>{{ Report::number($item->reference_number) }}</bdi></span>@endif
                        </div>
                    </td>
                    <td data-label="بدهکار">{{ $item->debit ? $format($item->debit) : '–' }}</td>
                    <td data-label="بستانکار">{{ $item->credit ? $format($item->credit) : '–' }}</td>
                    <td data-label="مانده"><strong>{{ $format($item->running) }}</strong> <small data-side="{{ $item->running <=> 0 }}">{{ Report::balanceLabel($item->running) }}</small></td>
                </tr>
            @endforeach
            </tbody>
        </table>
        @else
            <p class="acct-empty">{{ filled($search) || $source !== 'all' || $flow !== 'all' ? 'ردیفی با این فیلترها پیدا نشد.' : 'برای این حساب در بازهٔ انتخابی گردش قطعی ثبت نشده است.' }}</p>
        @endif
        @if($activity->hasPages())<div class="acct-pager">{{ $activity->links() }}</div>@endif
    @endif
</section>
@endif
