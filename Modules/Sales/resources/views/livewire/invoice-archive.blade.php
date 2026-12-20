@php($exportFilters = array_filter(compact('invoiceSearch','invoiceChannel','invoicePayment','invoiceReturns','invoicePeriod','invoiceSort','invoiceFrom','invoiceTo','invoiceCustomerId','invoiceSellerId'), fn($v)=>$v !== ''))
@php($filtered = $invoiceSearch !== '' || $invoiceChannel !== '' || $invoicePayment !== '' || $invoiceReturns !== '' || $invoicePeriod !== '' || $invoiceFrom !== '' || $invoiceTo !== '' || $invoiceCustomerId !== '' || $invoiceSellerId !== '')
<div class="va-archive" x-data="invoiceArchive($wire)" @invoice-date-picked.window="$nextTick(() => $refs[$event.detail.field]?.focus())" @invoice-customer-selected.window="$nextTick(() => $refs.clearCustomer?.focus())" @invoice-customer-cleared.window="$nextTick(() => $refs.customerSearch?.focus())">
    <section class="va-directory" aria-labelledby="invoice-archive-title">
        <div class="va-toolbar">
            <div class="va-search"><label class="v-sr-only" for="invoice-search">جست‌وجوی فاکتور</label><i data-lucide="search"></i><input id="invoice-search" type="search" wire:model.live.debounce.300ms="invoiceSearch" placeholder="شماره فاکتور یا نام مشتری…" maxlength="160"></div>
            <div class="va-tools"><button type="button" class="s-btn" x-ref="filterButton" @click="$refs.filters.showModal()"><i data-lucide="sliders-horizontal"></i> فیلترها @if($filtered)<span class="va-active-dot" aria-label="فیلتر فعال"></span>@endif</button>
                @can('sales.manage')<a class="s-btn va-excel" href="{{ route('panel.sales.export', $exportFilters) }}"><i data-lucide="download"></i> خروجی اکسل</a><a class="s-btn va-print-list" href="{{ route('panel.sales.print-list', $exportFilters) }}" target="_blank" rel="noopener"><i data-lucide="printer"></i> چاپ لیست</a>@endcan
            </div>
        </div>
        <div class="va-summary"><div><h2 id="invoice-archive-title">{{ $isPos ? 'فروش‌های صندوق' : 'آرشیو فاکتورها' }}</h2><span class="va-stat va-stat-count"><b>{{ number_format($archiveStats['count']) }}</b> فاکتور</span><span class="va-summary-divider"></span><span class="va-stat va-stat-return">دارای مرجوعی <b>{{ number_format($archiveStats['returned']) }}</b></span><span class="va-stat va-stat-pos">صندوق <b>{{ number_format($archiveStats['pos']) }}</b></span></div><label><span class="v-sr-only">ترتیب فاکتورها</span><select wire:model.live="invoiceSort"><option value="newest">جدیدترین ابتدا</option><option value="oldest">قدیمی‌ترین ابتدا</option><option value="number_asc">شماره: کم به زیاد</option><option value="number_desc">شماره: زیاد به کم</option><option value="customer_asc">مشتری: صعودی</option><option value="customer_desc">مشتری: نزولی</option><option value="seller_asc">فروشنده: صعودی</option><option value="seller_desc">فروشنده: نزولی</option><option value="amount_asc">کمترین مبلغ</option><option value="amount_desc">بیشترین مبلغ</option></select></label></div>
        @if($filtered)<div class="va-applied"><span>نمایش نتایج فیلترشده</span><button type="button" wire:click="resetInvoiceFilters">پاک‌کردن فیلترها</button></div>@endif

        @if($sales->count())
        <div class="va-table-wrap"><table class="va-table"><caption class="v-sr-only">آرشیو فاکتورها؛ مبالغ به تومان</caption><thead><tr>
            <th scope="col" aria-sort="{{ in_array($invoiceOrder['column'], ['number','date']) ? ($invoiceOrder['direction'] === 'asc' ? 'ascending' : 'descending') : 'none' }}"><div class="va-sort-pair">@include('sales::livewire.invoice-sort-button', ['column'=>'number','label'=>'شماره'])<span aria-hidden="true">/</span>@include('sales::livewire.invoice-sort-button', ['column'=>'date','label'=>'تاریخ'])</div></th>
            <th scope="col" aria-sort="{{ $invoiceOrder['column'] === 'customer' ? ($invoiceOrder['direction'] === 'asc' ? 'ascending' : 'descending') : 'none' }}">@include('sales::livewire.invoice-sort-button', ['column'=>'customer','label'=>'مشتری'])</th>
            <th scope="col" aria-sort="{{ $invoiceOrder['column'] === 'seller' ? ($invoiceOrder['direction'] === 'asc' ? 'ascending' : 'descending') : 'none' }}">@include('sales::livewire.invoice-sort-button', ['column'=>'seller','label'=>'ثبت‌کننده / فروشنده'])</th>
            <th scope="col">وضعیت</th>
            <th scope="col" aria-sort="{{ $invoiceOrder['column'] === 'amount' ? ($invoiceOrder['direction'] === 'asc' ? 'ascending' : 'descending') : 'none' }}">@include('sales::livewire.invoice-sort-button', ['column'=>'amount','label'=>'مبلغ و پرداخت'])<small>تومان</small></th><th scope="col">عملیات</th>
        </tr></thead><tbody>
            @foreach($sales as $sale)
            @php($settlement = $settlements[$sale->id] ?? null)
            @php($current = $settlement && $settlement['status'] !== 'review' && $sale->payment_method === 'terms')
            <tr wire:key="archive-invoice-{{ $sale->id }}">
                <td data-label="شماره / تاریخ"><strong class="va-invoice-id"><span class="va-doc-mark"><i data-lucide="receipt-text"></i></span>@if($isPos)<button type="button" wire:click="selectSale({{ $sale->id }})">{{ $sale->invoice_number }}</button>@else<a href="{{ route('panel.sales.show', $sale->id) }}">{{ $sale->invoice_number }}</a>@endif</strong><small>{{ \Morilog\Jalali\Jalalian::fromCarbon($sale->created_at->timezone('Asia/Tehran'))->format('Y/m/d · H:i') }}</small></td>
                <td data-label="مشتری"><strong>{{ $sale->customer_name }}</strong><small>{{ number_format($sale->items_count) }} ردیف کالا · {{ $sale->channel === 'pos' ? 'صندوق حضوری' : 'فروش مستقیم' }}</small></td>
                <td data-label="ثبت‌کننده"><span class="va-seller">{{ $sale->issuer?->name ?? 'کاربر حذف‌شده' }}</span><small>فروشنده زمان صدور: {{ $sale->issuance_seller_name }}</small><small>{{ $sale->payment_label }}</small></td>
                <td data-label="وضعیت"><x-commerce.badge :tone="$settlement['tone'] ?? ($sale->balance_toman > 0 ? 'warning' : 'success')">{{ $settlement['label'] ?? $sale->payment_status }}</x-commerce.badge>@if($sale->has_returns)<small class="va-returned">دارای مرجوعی</small>@else<small>بدون مرجوعی</small>@endif</td>
                <td data-label="مبلغ و پرداخت" class="va-amount"><strong>{{ number_format($sale->total_toman) }}</strong>
                    @if($current)
                        <small class="va-received">وصول {{ number_format($settlement['received']) }} <span>· مانده {{ number_format($settlement['open']) }}</span></small>
                        @if($settlement['cheques'])<small>چک در جریان {{ number_format($settlement['cheques']) }}</small>@endif
                    @else
                        <small class="va-received">دریافت اولیه {{ number_format($sale->received_toman) }} <span>· مانده {{ number_format($sale->balance_toman) }}</span></small>
                    @endif
                    @if($sale->refunded_toman)<small class="va-returned-amount">{{ $sale->payment_method === 'terms' ? 'کاهش بدهی' : 'بازپرداخت' }}: {{ number_format($sale->refunded_toman) }}</small>@endif</td>
                <td class="va-actions" x-data="invoiceActions()">@if($isPos)<button type="button" class="s-btn va-view" wire:click="selectSale({{ $sale->id }})">مشاهده</button>@else<a class="s-btn va-view" href="{{ route('panel.sales.show', $sale->id) }}">مشاهده</a>@endif
                    <button type="button" class="s-btn va-more" @click="toggle($refs.menu, $el)" :aria-expanded="open" aria-label="عملیات فاکتور {{ $sale->invoice_number }}" aria-controls="invoice-actions-{{ $sale->id }}"><span aria-hidden="true">•••</span></button>
                    <div class="va-action-popover" popover="auto" id="invoice-actions-{{ $sale->id }}" x-ref="menu" @toggle="open = $event.newState === 'open'" aria-label="عملیات فاکتور {{ $sale->invoice_number }}">
                        @if($settlement)<a href="{{ $settlement['url'] }}">سوابق دریافت</a>@endif
                        @if(auth()->user()->can('sales.view'))<a href="{{ route('panel.sales.show', $sale->id) }}">مشاهده فاکتور</a><a href="{{ route('panel.sales.print', $sale->id) }}" target="_blank" rel="noopener">چاپ فاکتور</a>@else<button type="button" wire:click="selectSale({{ $sale->id }})" @click="$refs.menu.hidePopover()">مشاهده فاکتور</button>@endif
                    </div>
                </td>
            </tr>
            @endforeach
        </tbody></table></div>
        @if($isPos)<div class="v-pagination">{{ $sales->links() }}</div>@elseif($sales->hasMorePages() && $invoiceLimit < 1000)
        <div class="va-load-more" x-init="observe($el)" wire:key="invoice-more"><span x-show="failed" role="alert">دریافت ادامهٔ لیست ناموفق بود؛ دوباره تلاش کنید.</span><button type="button" class="s-btn" @click="load()" :disabled="loading"><span x-show="!loading">نمایش فاکتورهای بیشتر</span><span x-show="loading" role="status">در حال دریافت…</span></button></div>
        @else<p class="va-list-end">{{ number_format($sales->count()) }} از {{ number_format($sales->total()) }} فاکتور @if($sales->total() > $sales->count()) · برای نتایج بیشتر جست‌وجو را محدود کنید یا خروجی بگیرید.@else · پایان فهرست@endif</p>@endif
        @elseif($filtered)<x-workspace.empty title="فاکتوری پیدا نشد" description="نام یا شماره دیگری وارد کنید یا فیلترها را پاک کنید." icon="search" />
        @else<x-workspace.empty title="هنوز فاکتوری ثبت نشده" :description="$canWrite ? 'برای شروع، صدور فاکتور جدید را انتخاب کنید.' : 'هنوز فاکتوری در محدودهٔ دسترسی شما ثبت نشده است.'" icon="receipt-text" />@endif
    </section>
    <dialog data-commerce-dialog class="va-filter-dialog" x-ref="filters" wire:ignore.self @close="$refs.filterButton.focus(); if ($wire.invoiceCalendarField) $wire.closeInvoiceCalendar()" @click="if ($event.target === $el) $el.close()" aria-labelledby="invoice-filter-title">
        <header><div><h2 id="invoice-filter-title">فیلتر فاکتورها</h2></div><button type="button" class="s-btn" @click="$refs.filters.close()" aria-label="بستن فیلترها">×</button></header>
        <div class="va-filter-body">
            <div class="va-filter-grid va-date-range">
                @include('sales::livewire.invoice-date-picker', ['field' => 'invoiceFrom', 'label' => 'از تاریخ'])
                @include('sales::livewire.invoice-date-picker', ['field' => 'invoiceTo', 'label' => 'تا تاریخ'])
            </div>
            <section class="va-customer-filter" aria-labelledby="invoice-customer-title"><h3 id="invoice-customer-title">مشتری</h3>
                @if($canFilterCustomers)
                    @if($invoiceSelectedCustomer)<div class="va-selected-customer"><div><strong>{{ $invoiceSelectedCustomer->name }}</strong><small>کد {{ $invoiceSelectedCustomer->id }} @if($invoiceSelectedCustomer->mobile) · <bdi>{{ $invoiceSelectedCustomer->mobile }}</bdi>@endif</small></div><button type="button" class="s-btn" x-ref="clearCustomer" wire:click="clearInvoiceCustomer" aria-label="حذف انتخاب مشتری">×</button></div>
                    @else<label class="v-sr-only" for="invoice-customer-search">جست‌وجوی مشتری با نام، شماره یا کد</label><input id="invoice-customer-search" x-ref="customerSearch" type="search" wire:model.live.debounce.300ms="invoiceCustomerSearch" placeholder="نام، موبایل، تلفن یا کد مشتری…" maxlength="120" aria-describedby="invoice-customer-hint">
                        <p id="invoice-customer-hint" class="v-sr-only">نام، موبایل، تلفن یا کد مشتری را جست‌وجو و از نتایج انتخاب کنید.</p>
                        <p class="va-filter-hint" role="status" wire:loading wire:target="invoiceCustomerSearch">در حال جست‌وجوی مشتری…</p>
                        @if(trim($invoiceCustomerSearch) !== '')<div class="va-customer-results" aria-label="نتایج جست‌وجوی مشتری" wire:loading.remove wire:target="invoiceCustomerSearch">
                            @forelse($invoiceCustomerOptions as $option)<button type="button" wire:key="invoice-customer-option-{{ $option->id }}" wire:click="selectInvoiceCustomer({{ $option->id }})"><span><strong>{{ $option->name }}</strong><small>کد {{ $option->id }} @if($option->mobile) · <bdi>{{ $option->mobile }}</bdi>@endif</small></span><span class="va-select-label">انتخاب</span></button>
                            @empty<p class="va-filter-hint" role="status">مشتری پیدا نشد؛ شماره، کد یا نام دیگری جست‌وجو کنید.</p>@endforelse
                        </div>@endif
                    @endif
                @else<p class="va-filter-hint">جست‌وجوی مشتری به دسترسی بخش مشتریان نیاز دارد.</p>@endif
            </section>
            <div class="va-seller-filter"><label for="invoice-seller">فروشنده / ثبت‌کننده فاکتور</label><select id="invoice-seller" wire:model.live="invoiceSellerId"><option value="">همه ثبت‌کنندگان</option>@foreach($invoiceSellers as $seller)<option value="{{ $seller->id }}">{{ $seller->name }}{{ !$seller->is_active ? ' (غیرفعال)' : '' }}</option>@endforeach</select>@error('invoiceSellerId')<p class="va-field-error" role="alert">{{ $message }}</p>@enderror</div>
        </div>
        <footer><button type="button" class="s-btn" wire:click="resetInvoiceFilters">پاک کردن فیلترها</button><button type="button" class="s-btn s-mainbtn" wire:loading.attr="disabled" @disabled($errors->hasAny(['invoiceFrom','invoiceTo','invoiceSellerId'])) @click="$refs.filters.close()">نمایش {{ number_format($archiveStats['count']) }} فاکتور</button></footer>
    </dialog>
</div>