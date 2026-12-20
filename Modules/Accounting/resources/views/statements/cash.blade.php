@use('Modules\Accounting\Actions\StatementDesk')
<div class="fs-flex fs-caption"><div>
    <h2>صورت جریان وجوه نقد</h2>
    <p>گردش واقعی صندوق و بانک از {{ $date($period->from) }} تا {{ $date($period->to) }}</p>
</div></div>
@if($cash['groups']['unclassified']['rows'])
    <p class="fs-note fs-caution">{{ count($cash['groups']['unclassified']['rows']) }} سند به بررسی نیاز دارد. مبلغ آن‌ها در ماندهٔ پایان دوره لحاظ شده است.</p>
@endif
<div @class(['fs-report','fs-compare'=>$compare])>
    <div class="fs-grid fs-head"><span>شرح جریان</span><span>{{ $compare?$period->name:'خالص به تومان' }}</span>@if($compare)<span>{{ $priorPeriod->name }}</span>@endif</div>
    @foreach(StatementDesk::FLOWS as $group=>$name)
        @php
            $opening=$group==='opening';
            $transfer=$group==='transfer';
            $info=$cash['groups'][$group]??null;
            $entries=$opening?$cash['openingRows']:$info['rows'];
        @endphp
        @continue(in_array($group,['transfer','unclassified']) && !$entries && empty($priorCash['groups'][$group]['rows']))
        <div class="fs-grid fs-cash-item">
            <div><strong>{{ $name }}</strong>
                @if($transfer)
                    <p>بین صندوق و بانک، بدون اثر بر خالص وجه نقد</p>
                @elseif(!$opening)
                    <p>ورود <bdi dir="ltr">{{ $money($info['in']) }}</bdi> · خروج <bdi dir="ltr">{{ $money($info['out']) }}</bdi></p>
                @endif
            </div>
            @foreach($compare?[$cash,$priorCash]:[$cash] as $idx=>$book)
                @php
                    $items=$opening?$book['openingRows']:$book['groups'][$group]['rows'];
                    $val=$opening?$book['opening']:$book['groups'][$group]['net'];
                    $scope=$idx?['year'=>$priorPeriod->id]:array_intersect_key($params,['year'=>1,'from'=>1,'to'=>1]);
                @endphp
                @if($items)
                    <button class="fs-link fs-cash-link" type="button" data-trace="{{ http_build_query(['group'=>$group]+$scope) }}"
                        data-label="{{ $idx?$priorPeriod->name:$period->name }}"
                        aria-label="ریز {{ $name }}، {{ $idx?$priorPeriod->name:$period->name }}، {{ $money($val) }} تومان">
                        <span><bdi dir="ltr" @class(['fs-negative'=>$val<0])>{{ $money($val) }}</bdi><small>{{ count($items) }} سند</small></span><i data-lucide="chevron-left"></i>
                    </button>
                @else
                    <bdi dir="ltr">۰</bdi>
                @endif
            @endforeach
        </div>
    @endforeach
    <div class="fs-grid fs-total fs-end"><strong>مانده پایان دوره</strong><bdi dir="ltr">{{ $money($cash['closing']) }}</bdi>
        @if($compare)<bdi dir="ltr">{{ $money($priorCash['closing']) }}</bdi>@endif
    </div>
</div>
<p class="fs-note">وجوه در راه کارت‌خوان تا واریز به بانک در ماندهٔ نقد نیست. انتقال‌های داخلی اثر خالص ندارند. با انتخاب مبلغ، ریز سندها و مبنای طبقه‌بندی را ببینید.</p>
