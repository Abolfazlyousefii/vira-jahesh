<div class="v-workspace v-unified-workspace fulfillment my-invoices" x-data
    @my-invoice-selected.window="$nextTick(() => { if (matchMedia('(max-width: 760px)').matches) $refs.invoiceHeading?.focus(); })">
    <header class="fulfillment-top">
        <div class="fulfillment-heading">
            <div class="fulfillment-heading-icon"><i data-lucide="{{ $inProgress ? 'activity' : 'receipt-text' }}" aria-hidden="true"></i></div>
            <h1>{{ $title }}</h1>
        </div>
        @can('sales.manage')
            <a class="fulfillment-button fulfillment-primary" href="{{ route('panel.sales.create') }}"><i data-lucide="plus" aria-hidden="true"></i> صدور فاکتور</a>
        @endcan
    </header>

    <div class="fulfillment-workbench">
        <section class="fulfillment-panel" aria-label="فهرست فاکتورهای من">
            <header class="fulfillment-panel-head">
                <h2>فهرست فاکتورها</h2>
                <span aria-live="polite">{{ number_format($rows->total()) }} فاکتور</span>
            </header>
            <div class="fulfillment-tools">
                <input type="search" wire:model.live.debounce.300ms="search" maxlength="160" aria-label="جست‌وجوی فاکتور" placeholder="شماره فاکتور یا نام مشتری">
                @if($inProgress)
                    <select wire:model.live="stage" aria-label="مرحلهٔ فعلی">
                        <option value="">همهٔ مراحل</option>
                        @foreach($openStates as $state)<option value="{{ $state }}">{{ $labels[$state] }}</option>@endforeach
                    </select>
                @endif
            </div>
            <div class="fulfillment-list" wire:loading.class="fulfillment-busy" wire:target="search, stage">
                @forelse($rows as $invoice)
                    @php($state = $showTracking ? $invoice->fulfillmentOrder?->status : null)
                    <button class="fulfillment-row my-invoice-row" type="button" wire:click="selectInvoice({{ $invoice->id }})" wire:key="my-invoice-{{ $invoice->id }}"
                        aria-pressed="{{ $selected?->id === $invoice->id ? 'true' : 'false' }}">
                        <span class="fulfillment-number"><bdi>{{ $invoice->invoice_number }}</bdi><small>{{ \Morilog\Jalali\Jalalian::fromCarbon($invoice->created_at->timezone('Asia/Tehran'))->format('Y/m/d') }}</small></span>
                        <span class="fulfillment-customer"><strong>{{ $invoice->customer_name }}</strong><small>{{ number_format($invoice->total_toman) }} تومان</small></span>
                        <span class="fulfillment-badge" data-status="{{ $state }}">{{ $labels[$state] ?? 'ثبت‌شده' }}</span>
                        <i data-lucide="chevron-left" aria-hidden="true"></i>
                    </button>
                @empty
                    <p class="fulfillment-empty">
                        @if(trim($search) !== '' || $stage !== '') فاکتوری با این جست‌وجو پیدا نشد.
                        @elseif($inProgress) فاکتور بازی در گردش تحویل ندارید.
                        @else فاکتوری برای شما ثبت نشده است.
                        @endif
                    </p>
                @endforelse
            </div>
            @if($rows->hasPages())<div class="fulfillment-pager">{{ $rows->links() }}</div>@endif
        </section>

        <section class="fulfillment-panel fulfillment-detail" aria-labelledby="my-invoice-heading">
            @if($selected)
                @php($state = $showTracking ? $selected->fulfillmentOrder?->status : null)
                <header class="fulfillment-panel-head fulfillment-detail-head">
                    <div><h2 id="my-invoice-heading" tabindex="-1" x-ref="invoiceHeading">فاکتور <bdi>{{ $selected->invoice_number }}</bdi></h2>
                        <p>{{ $selected->customer_name }} · {{ $selected->warehouse?->name }} · {{ $selected->items_count }} ردیف</p></div>
                    @if($canOpenInvoice)
                        <a class="fulfillment-button" href="{{ route('panel.sales.show', ['saleId' => $selected->id, 'from' => $inProgress ? 'in-progress' : 'mine']) }}">مشاهدهٔ فاکتور <i data-lucide="arrow-left" aria-hidden="true"></i></a>
                    @endif
                </header>
                <div class="fulfillment-body" wire:key="my-invoice-detail-{{ $selected->id }}">
                    @if($showTracking)
                        <div class="my-invoice-status">
                            <span>مرحلهٔ فعلی</span><strong class="fulfillment-badge" data-status="{{ $state }}">{{ $labels[$state] ?? 'گردش تحویل ثبت نشده' }}</strong>
                        </div>
                    @endif
                    @unless($canOpenInvoice)
                        @if($selected->items->isNotEmpty())
                            <details class="fulfillment-history">
                                <summary>اقلام فاکتور</summary>
                                <table class="fulfillment-items">
                                    <thead><tr><th scope="col">کالا</th><th scope="col">تعداد</th><th scope="col">قیمت واحد / تومان</th></tr></thead>
                                    <tbody>@foreach($selected->items as $item)
                                        <tr><td>{{ $item->name }}<small><bdi data-number-format="latin">{{ $item->sku }}</bdi></small></td>
                                        <td>{{ number_format($item->quantity) }}</td><td>{{ number_format($item->unit_price_toman) }}</td></tr>
                                    @endforeach</tbody>
                                </table>
                            </details>
                        @endif
                    @endunless
                    <section class="my-invoice-history" aria-labelledby="my-invoice-history-title">
                        <h3 id="my-invoice-history-title">سابقهٔ ارجاع</h3>
                        @include('sales::partials.fulfillment-history')
                    </section>
                </div>
            @else
                <div class="fulfillment-placeholder"><i data-lucide="history" aria-hidden="true"></i><h2 id="my-invoice-heading">سابقهٔ ارجاع</h2><p>برای مشاهدهٔ وضعیت و سابقه، یک فاکتور انتخاب کنید.</p></div>
            @endif
        </section>
    </div>
</div>
