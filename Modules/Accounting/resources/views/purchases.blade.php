<x-layouts.panel title="خرید و تأمین‌کنندگان">
    @push('head')
        @vite(['Modules/Accounting/resources/css/purchases.css', 'Modules/Accounting/resources/js/purchases.js'])
    @endpush
    <div data-returns="{{ route('panel.accounting.returns', ['side'=>'purchase'], false) }}" id="purchase-app" data-url="{{ route('panel.accounting.purchases', [], false) }}"
        @if($data['access']['write'] && app(\Modules\Core\Actions\PartyDirectory::class)->canManage('supplier'))
            data-supplier-url="{{ route('panel.parties.create', ['role' => 'supplier'], false) }}"
        @endif
        @if($data['access']['write'] && auth()->user()->can('inventory.manage'))
            data-receipt-url="{{ route('panel.inventory.documents.create', ['kind' => 'purchase', 'return_purchases' => 1], false) }}"
        @endif>
        @if(isset($data['year']))
            <script type="application/json" id="purchase-data">{!! \Illuminate\Support\Js::encode($data) !!}</script>
            <div id="purchase-main" tabindex="-1"></div>
            <dialog id="purchase-modal" aria-labelledby="modal-title"></dialog>
            <div role="status" id="toast" hidden></div>
            <noscript>برای کار با فاکتورهای خرید، جاوااسکریپت مرورگر را فعال کنید.</noscript>
        @else
            <section class="panel empty">
                <h1>خرید و تأمین‌کنندگان</h1>
                <p>هنوز سال مالی تعریف نشده است. برای ثبت خرید به یک سال مالی باز نیاز دارید.</p>
                @can('accounting-settings.manage')<a class="btn link" href="{{ route('panel.accounting') }}">دفتر حسابداری</a>@endcan
            </section>
        @endif
    </div>
</x-layouts.panel>
