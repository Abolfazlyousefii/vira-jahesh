<x-layouts.base :title="$detail->document_number">
    <main class="vt-print-page">
        <div class="vt-print-actions"><a href="{{ route('panel.customers.transfers') }}">بازگشت به انتقالات</a><button type="button" x-on:click="window.print()">چاپ سند</button></div>
        @include('sales::partials.transfer-document', ['detail' => $detail, 'print' => true])
    </main>
</x-layouts.base>
