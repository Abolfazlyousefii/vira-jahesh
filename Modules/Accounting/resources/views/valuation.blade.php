<x-layouts.panel title="ارزش‌گذاری موجودی">
    @push('head')
        @vite(['Modules/Accounting/resources/css/valuation.css', 'Modules/Accounting/resources/js/valuation.js'])
    @endpush
    <div id="valuation-app" data-url="{{ route('panel.accounting.valuation', [], false) }}"
         data-journals="{{ route('panel.accounting.journals', [], false) }}"
         @can('accounting-purchases.view') data-purchases="{{ route('panel.accounting.purchases', [], false) }}" @endcan
         @can('sales.view') data-invoice="{{ route('panel.sales.show', [99999999], false) }}" @endcan>
        @if(!isset($data['year']) || ($data['future'] ?? false) || isset($data['problem']))
            <section class="panel empty">
                <h1>ارزش‌گذاری موجودی</h1>
                <p role="status">{{ $data['problem'] ?? (($data['future'] ?? false) ? 'سال مالی انتخاب‌شده هنوز شروع نشده است.' : 'هنوز سال مالی تعریف نشده است.') }}</p>
                @foreach($data['years'] as $id=>$year)
                    <a class="btn link" href="{{ route('panel.accounting.valuation',['year'=>$id]) }}">{{ $year }}</a>
                @endforeach
                <a class="btn secondary" href="{{ route('panel.accounting') }}">دفتر حسابداری</a>
            </section>
        @else
            <script type="application/json" id="valuation-data">{!! \Illuminate\Support\Js::encode($data) !!}</script>
            <div id="valuation-main" tabindex="-1"></div>
            <dialog id="valuation-modal" aria-labelledby="modal-title"></dialog>
            <div id="toast" role="status" hidden></div>
            <noscript>برای مشاهده کاردکس، جاوااسکریپت مرورگر را فعال کنید.</noscript>
        @endif
    </div>
</x-layouts.panel>
