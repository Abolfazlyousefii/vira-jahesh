<div class="commerce-surface v-workspace v-unified-workspace v-sales-workspace {{ !$isPos && !$showForm ? 'va-sales-overview' : '' }}" @sale-draft-closed.window="$nextTick(() => $refs.saleHeading.focus())">
    <x-commerce.heading :title="$isPos ? 'صندوق فروش' : 'فروش و فاکتورها'" :description="$isPos ? 'کالا را انتخاب کنید و فروش را ثبت کنید.' : 'سوابق فروش، پرداخت اولیه و مرجوعی هر فاکتور'" icon="receipt-text" focus-ref="saleHeading">@if($canWrite && !$showForm)@if($isPos)<button class="s-btn s-mainbtn" wire:click="newSale"><i data-lucide="receipt-text"></i> فروش جدید</button>@else<a class="s-btn s-mainbtn" href="{{ route('panel.sales.create') }}"><i data-lucide="receipt-text"></i> صدور فاکتور جدید</a>@endif@endif</x-commerce.heading>
    <x-workspace.feedback :notice="$notice" />
    <x-commerce.loading target="invoiceSearch,invoiceChannel,invoicePayment,invoiceReturns,invoicePeriod,invoiceSort,sortInvoices,invoiceFrom,invoiceTo,invoiceSellerId,selectInvoiceCustomer,clearInvoiceCustomer,resetInvoiceFilters,loadMoreInvoices" />
    @if($showForm && $canWrite)
        <div class="v-draft-bar"><div><strong>فروش جدید</strong><span class="s-muted">پیش‌نویس — هنوز ثبت نشده</span></div><button type="button" class="s-btn" wire:click="cancelSale" @if(count($items)) wire:confirm="کالاهای این پیش‌نویس کنار گذاشته شوند؟ هیچ فروش یا گردش موجودی ثبت نمی‌شود." @endif>انصراف از فروش</button></div>
        <nav class="v-sale-jumps" aria-label="مراحل ثبت فروش"><a href="#sale-products">۱. انتخاب کالا</a><a href="#sale-cart">۲. بررسی سبد ({{ count($items) }})</a></nav>
        <div class="v-sale-layout">
            <section class="s-panel v-sale-products" id="sale-products">
                <div class="s-panelhead"><h2><span class="v-step">۱</span> انتخاب کالا</h2><small class="s-muted">جست‌وجو و افزودن</small></div>
                <label class="v-search"><i data-lucide="scan-line"></i><span class="v-sr-only">جست‌وجوی نام، کد یا بارکد کالا</span><input wire:model.live.debounce.200ms="search" placeholder="نام، کد یا بارکد کالا…" type="search" maxlength="160" x-init="$nextTick(() => $el.focus())"></label>
                <div class="v-product-picker">@forelse($products as $product)
                    <button type="button" class="v-product-choice" wire:click="addItem({{ $product->id }})" wire:loading.attr="disabled" wire:target="addItem" @disabled(($stock[$product->id] ?? 0) < 1) aria-label="افزودن {{ $product->name }} به فاکتور"><x-product-visual :product="$product" /><strong>{{ $product->name }}</strong><small class="s-muted"><bdi>{{ $product->sku }}</bdi></small><span class="v-number">{{ number_format($product->price_toman) }} <small>تومان</small></span><small class="s-muted">{{ ($stock[$product->id] ?? 0) > 0 ? number_format($stock[$product->id]).' عدد موجود' : 'ناموجود در این انبار' }}</small><span class="s-pill">{{ ($stock[$product->id] ?? 0) > 0 ? '+ افزودن' : 'ناموجود' }}</span></button>
                @empty<x-workspace.empty title="کالایی پیدا نشد" description="نام یا کد دیگری جست‌وجو کنید؛ کالا باید فعال باشد." />@endforelse</div>
                @if($products->count() === 24)<p class="v-help">۲۴ نتیجهٔ اول نمایش داده می‌شود؛ برای پیدا کردن کالا، جست‌وجو را دقیق‌تر کنید.</p>@endif
            </section>
            <form wire:submit="completeSale" wire:confirm="مبلغ فاکتور را دریافت کرده‌اید؟ با تأیید، فروش قطعی و موجودی کسر می‌شود." class="s-panel v-cart" id="sale-cart">
                <div class="s-panelhead"><h2><span class="v-step">۲</span> بررسی و ثبت فروش</h2><span class="s-muted">{{ count($items) }} نوع کالا</span></div>
                <div class="v-form-grid">
                    <x-workspace.field label="انبار برداشت *" name="warehouseId"><select wire:model.live="warehouseId" required><option value="">انتخاب انبار</option>@foreach($warehouses as $warehouse)<option value="{{ $warehouse->id }}">{{ $warehouse->name }}</option>@endforeach</select></x-workspace.field>
                    <x-workspace.field label="روش دریافت وجه" name="paymentMethod"><select wire:model="paymentMethod"><option value="cash">نقدی</option><option value="card">کارت‌خوان — ثبت دستی</option></select></x-workspace.field>
                </div>
                <details class="v-customer-select" @if($customerSearch || $customerId) open @endif><summary>انتخاب مشتری <small class="s-muted">(اختیاری؛ پیش‌فرض مشتری گذری)</small></summary>
                    <x-workspace.field label="جست‌وجوی مشتری"><input wire:model.live.debounce.300ms="customerSearch" placeholder="نام یا موبایل…" maxlength="120"></x-workspace.field>
                    <x-workspace.field label="مشتری فاکتور" name="customerId"><select wire:model="customerId"><option value="">مشتری گذری</option>@foreach($customers as $customer)<option value="{{ $customer->id }}">{{ $customer->name }} · {{ $customer->mobile }}</option>@endforeach</select></x-workspace.field>
                </details>
                <div class="v-cart-lines" aria-live="polite">@forelse($items as $index => $item)
                    @php($cartProduct = $cartProducts->get($item['product_id'] ?? 0))
                    @php($lineQuantity = \Modules\Core\Support\WorkspaceAccess::digits((string) ($item['quantity'] ?? '')))
                    @php($lineTotal = ctype_digit($lineQuantity) && strlen($lineQuantity) <= 7 ? (int) $lineQuantity * ($quotedPrices[$item['product_id'] ?? 0] ?? 0) : null)
                    <div class="v-cart-line" wire:key="cart-{{ $item['product_id'] ?? $index }}"><div><strong>{{ $cartProduct?->name ?? 'کالا دیگر قابل فروش نیست' }}</strong><small class="v-subtext">{{ number_format($quotedPrices[$item['product_id'] ?? 0] ?? 0) }} تومان / عدد</small>@if($lineTotal !== null)<span class="v-line-total">جمع: {{ number_format($lineTotal) }} تومان</span>@endif</div><label class="v-quantity"><span class="v-sr-only">تعداد {{ $cartProduct?->name }}</span><input wire:model.live.debounce.300ms="items.{{ $index }}.quantity" inputmode="numeric" maxlength="7" dir="ltr" required></label><button type="button" class="s-btn" wire:click="removeItem({{ $index }})" aria-label="حذف {{ $cartProduct?->name }} از فاکتور">حذف</button></div>
                @empty<div class="v-cart-empty"><i data-lucide="shopping-cart"></i><strong>سبد فروش خالی است</strong><p class="v-help">از فهرست کالاها، روی «افزودن» بزنید.</p></div>@endforelse</div>
                <div class="v-cart-total"><span>مبلغ قابل دریافت</span><strong>{{ number_format($total) }} <small>تومان</small></strong></div>
                <p class="v-help">فقط پس از دریافت وجه ثبت کنید. اتصال خودکار کارت‌خوان و پرداخت اینترنتی هنوز فعال نیست.</p>
                @error('items')<button type="button" class="s-btn v-full" wire:click="refreshPrices">به‌روزرسانی قیمت‌ها و بررسی دوباره</button>@enderror
                <button class="s-btn s-mainbtn v-full" wire:loading.attr="disabled" wire:target="completeSale,addItem,removeItem,refreshPrices,items,warehouseId" @disabled(count($items) === 0)><span wire:loading.remove wire:target="completeSale">وجه دریافت شد؛ ثبت فروش</span><span wire:loading wire:target="completeSale">در حال ثبت فروش…</span></button>
            </form>
        </div>
    @endif
    @if($isPos) @include('sales::livewire.invoice-receipt') @endif
    @include('sales::livewire.invoice-archive')
</div>
