@php
    $bank = $side === 'reconcile';
    $title = $bank ? 'مغایرت‌گیری بانک و کارت‌خوان' : 'سررسید و برنامه نقدینگی';
    $route = 'panel.accounting.treasury.'.$side;
@endphp
<x-layouts.panel :title="$title">
    @push('head')
        @vite(['Modules/Accounting/resources/css/treasury-control.css', 'Modules/Accounting/resources/js/treasury-control.js'])
    @endpush
    <div id="collections-app" class="treasury-control" data-side="{{ $side }}"
         data-url="{{ route($route, [], false) }}" data-title="{{ $title }}"
         data-back="{{ route('panel.accounting.treasury', ['year'=>$data['year']], false) }}"
         data-other="{{ route('panel.accounting.treasury.'.($bank ? 'liquidity' : 'reconcile'), [], false) }}"
         data-journal="{{ route('panel.accounting.journal', ['journalId'=>'_id_'], false) }}"
         @if(!$bank && ($data['canCheques'] ?? false)) data-cheques="{{ route('panel.accounting.cheques', [], false) }}" @endif>
        @if($data['year'])
            <script type="application/json" id="control-data">{!! \Illuminate\Support\Js::encode($data) !!}</script>
            <div id="collection-main" tabindex="-1"></div>
            <dialog aria-labelledby="modal-title" id="collection-dialog"></dialog>
            <noscript>برای کار با خزانه، جاوااسکریپت مرورگر را فعال کنید.</noscript>
        @else
            <section class="panel empty">
                <h1>{{ $title }}</h1>
                <p>هنوز سال مالی تعریف نشده است.</p>
                <a class="btn link" href="{{ route('panel.accounting') }}">دفتر حسابداری</a>
            </section>
        @endif
    </div>
</x-layouts.panel>
