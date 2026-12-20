<x-layouts.panel title="مطالبات و تسویه فروش">
    @push('head')
        @vite(['Modules/Accounting/resources/css/collections.css', 'Modules/Accounting/resources/js/collections.js'])
    @endpush
    <div id="collections-app" data-url="{{ route('panel.accounting.collections', [], false) }}"
         data-returns="{{ route('panel.accounting.returns', ['side'=>'sale'], false) }}"
         data-journal="{{ route('panel.accounting.journal', ['journalId'=>'_id_'], false) }}"
         data-invoice="{{ route('panel.sales.show', ['_id_'], false) }}"
         data-ledger="{{ route('panel.accounting.parties', [], false) }}"
         @can('accounting-treasury.view') data-receipt="{{ route('panel.accounting.treasury.print', ['_id_'], false) }}" @endcan>
        @if(isset($data['year']))
            <script type="application/json" id="collection-data">{!! \Illuminate\Support\Js::encode($data) !!}</script>
            <div id="collection-main" tabindex="-1"></div>
            <dialog aria-labelledby="modal-title" id="collection-dialog"></dialog>
            <div id="toast" role="status" hidden></div>
            <noscript>برای تسویهٔ فاکتور، جاوااسکریپت مرورگر را فعال کنید.</noscript>
        @else
            <section class="panel empty">
                <h1>مطالبات و تسویه فروش</h1>
                <p>هنوز سال مالی تعریف نشده است.</p>
                <a class="btn link" href="{{ route('panel.accounting') }}">دفتر حسابداری</a>
            </section>
        @endif
    </div>
</x-layouts.panel>
