@php
    $sale = $data['side'] === 'sale';
    $title = $sale ? 'برگشت از فروش' : 'برگشت از خرید';
@endphp
<x-layouts.panel :title="$title">
    @push('head')
        @vite(['Modules/Accounting/resources/css/returns.css', 'Modules/Accounting/resources/js/returns.js'])
    @endpush
    <div id="collections-app" class="returns-workspace"
         data-url="{{ route('panel.accounting.returns', ['side'=>$data['side']], false) }}"
         data-back="{{ route($sale ? 'panel.accounting.collections' : 'panel.accounting.purchases', ['year'=>$data['year']], false) }}"
         data-journal="{{ route('panel.accounting.journal', ['journalId'=>'_id_'], false) }}"
         @if($sale) data-sale="{{ route('panel.sales.show', ['_id_'], false) }}" @endif
         @if($data['otherSide']) data-other="{{ route('panel.accounting.returns', ['side'=>$sale?'purchase':'sale','year'=>$data['year']], false) }}" @endif>
        @if(isset($data['year']))
            <script type="application/json" id="returns-data">{!! \Illuminate\Support\Js::encode($data) !!}</script>
            <div id="collection-main" tabindex="-1"></div>
            <dialog aria-labelledby="modal-title" id="collection-dialog"></dialog>
            <noscript>برای بررسی مرجوعی‌ها، جاوااسکریپت مرورگر را فعال کنید.</noscript>
        @else
            <section class="panel empty">
                <h1>{{ $title }}</h1>
                <p>هنوز سال مالی تعریف نشده است.</p>
                <a class="btn link" href="{{ route('panel.accounting') }}">دفتر حسابداری</a>
            </section>
        @endif
    </div>
</x-layouts.panel>
