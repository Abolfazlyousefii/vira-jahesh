@php
    $sections = $income
        ? ['revenue'=>'درآمد خالص', 'cost'=>'بهای تمام‌شده', 'gross'=>'سود ناخالص', 'expense'=>'هزینه‌ها','profit'=>'سود و زیان خالص دوره']
        : ['asset'=>'دارایی‌ها','liability'=>'بدهی‌ها','equity'=>'حقوق مالکانه پیش از نتیجه سال','earnings'=>'سود و زیان از ابتدای سال','total'=>'جمع بدهی‌ها و حقوق مالکانه'];
    $amountOf = fn($row,$key)=> $key==='total' ? $row['liability']+$row['equity']+$row['earnings'] : $row[$key];
@endphp
<div class="fs-flex fs-caption">
    <div><h2>{{ $income ? 'صورت سود و زیان' : 'صورت وضعیت مالی' }}</h2>
        <p>{{ $income ? 'گردش حساب‌ها از '.$date($period->from).' تا '.$date($period->to) : 'مانده‌های دفتر در '.$date($period->to).'، پیش از بستن حساب‌ها' }}</p>
    </div>
    @if(!$income && !$position['difference'])
        <span class="fs-badge"><i data-lucide="check"></i>تراز است</span>
    @endif
    <button class="fs-link" type="button" data-expand>باز کردن همه</button>
</div>
@if($income)
    @php
        $unpriced = array_filter([
            'دورهٔ گزارش' => $position,
            'سال پیشین' => $prior,
        ], fn($reportData) => $reportData && $reportData['revenue'] !== 0 && !$reportData['groups']['cost']);
    @endphp
    @if($unpriced)
        <p class="fs-note fs-caution">بهای تمام‌شده در {{ implode(' و ', array_keys($unpriced)) }} گردش ندارد. پیش از اتکا به سود، ثبت بهای فروش را بررسی کنید.</p>
    @endif
@endif
<div @class(['fs-report','fs-compare'=>$compare])>
    <div class="fs-grid fs-head">
        <span>شرح سرفصل</span><span>{{ $compare?$period->name:'مبلغ به تومان' }}</span>
        @if($compare)<span>{{ $priorPeriod->name }}</span>@endif
    </div>
    @foreach($sections as $group=>$title)
        @php
            $rows = collect($position['groups'][$group]??[])->keyBy('id');
            $old = collect($prior['groups'][$group]??[])->keyBy('id');
            $all = $rows->union($old)->sortBy('code', SORT_STRING);
            $currentAmount = $amountOf($position,$group);
        @endphp
        @if($all->count())
            <details class="fs-section" @if($loop->first || $income) open @endif>
                <summary class="fs-grid">
                    <span><i data-lucide="chevron-down"></i>{{ $title }} <small>{{ $all->count() }} حساب</small></span>
                    <bdi dir="ltr" @class(['fs-negative'=>$currentAmount<0])>{{ $money($currentAmount) }}</bdi>
                    @if($compare)<bdi dir="ltr">{{ $money($amountOf($prior,$group)) }}</bdi>@endif
                </summary>
                @foreach($all as $id=>$item)
                    <div class="fs-grid fs-account">
                        <span><bdi dir="ltr" class="fs-code">{{ $item['code'] }}</bdi><span>{{ $item['name'] }}<small>{{ $item['parent'] }}</small></span></span>
                        @foreach($compare?[$rows,$old]:[$rows] as $idx=>$source)
                            @if($source->has($id))
                                @php
                                    $value = $source[$id]['amount'];
                                    $scope = $idx ? ['year'=>$priorPeriod->id] : array_intersect_key($params,['year'=>1,'from'=>1,'to'=>1]);
                                @endphp
                                <button type="button" @class(['fs-link','fs-negative'=>$value<0])
                                    data-trace="{{ http_build_query(['group'=>$group,'account'=>$id]+$scope) }}"
                                    data-label="{{ $idx?$priorPeriod->name:$period->name }}"
                                    aria-label="ریز اسناد {{ $item['name'] }}، {{ $idx?$priorPeriod->name:$period->name }}، {{ $money($value) }} تومان">
                                    <bdi dir="ltr">{{ $money($value) }}</bdi><i data-lucide="chevron-left"></i>
                                </button>
                            @else
                                <span class="fs-none" title="بدون گردش">—</span>
                            @endif
                        @endforeach
                    </div>
                @endforeach
            </details>
        @else
            <div @class(['fs-grid','fs-total'=>!isset($position['groups'][$group]),'fs-line'=>isset($position['groups'][$group]), 'fs-end'=>$loop->last])>
                <strong>{{ $title }}</strong>
                <bdi dir="ltr" @class(['fs-negative'=>$currentAmount<0])>{{ $money($currentAmount) }}</bdi>
                @if($compare)<bdi dir="ltr">{{ $money($amountOf($prior,$group)) }}</bdi>@endif
            </div>
        @endif
    @endforeach
</div>
<p class="fs-note">{{ $income
    ? 'درآمد خالص منهای بهای تمام‌شده و هزینه‌ها، نتیجهٔ دوره را می‌دهد. حساب‌ها طبق نوع آن‌ها در کدینگ دفتر گروه‌بندی شده‌اند.'
    : 'افتتاحیه و گردش تا تاریخ گزارش در مانده لحاظ شده‌اند. نتیجهٔ سال فقط یک بار در حقوق مالکانه منظور شده است.' }}
    برای دیدن سندها مبلغ هر حساب را انتخاب کنید.</p>
