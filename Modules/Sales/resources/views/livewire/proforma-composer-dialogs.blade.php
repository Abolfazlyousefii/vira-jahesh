<dialog class="ic-customer-dialog ic-scan-dialog" x-ref="scanner" wire:ignore.self aria-labelledby="ic-scan-title"
    @cancel.prevent="closeScanner()" @click="if ($event.target === $el) closeScanner()">
    <header>
        <h2 id="ic-scan-title"><i data-lucide="scan-line" aria-hidden="true"></i> اسکن بارکد</h2>
        <button class="ic-close" type="button" @click="closeScanner()" aria-label="بستن اسکنر">×</button>
    </header>
    <div class="ic-scan-content">
        <div class="ic-camera" wire:ignore>
            <video x-ref="camera" playsinline muted></video>
            <span class="ic-scan-target" aria-hidden="true" x-show="cameraReady"></span>
            <span x-text="cameraReady ? 'بارکد را داخل کادر بگیرید' : cameraStatus"></span>
        </div>
        <p x-show="scanFeedback" x-text="scanFeedback" class="ic-error" role="status"></p>
        @error('barcode')<p class="ic-error" role="alert">{{ $message }}</p>@enderror
        <form class="ic-scan-form" @submit.prevent="readBarcode(scanCode)">
            <label class="ic-field">بارکد یا کد کالا
                <input class="ic-control" x-model="scanCode" x-ref="manualCode" dir="ltr" maxlength="160" autocomplete="off">
            </label>
            <button type="submit" class="ic-button ic-submit" :disabled="scanBusy || !online">بررسی</button>
        </form>
        <div class="ic-dialog-actions">
            <button class="ic-button quiet" type="button" @click="startScanner()" x-show="!cameraReady && !cameraStarting" :disabled="scanBusy || !online">فعال‌کردن دوربین</button>
            <button class="ic-button quiet" type="button" wire:click="openCatalog" :disabled="!online">جست‌وجوی کالا</button>
        </div>
    </div>
</dialog>

<dialog class="ic-customer-dialog ic-review-dialog" x-ref="review" wire:ignore.self aria-labelledby="ic-review-title"
    @close="restore()" @click="if ($event.target === $el) close($el)">
    <header>
        <h2 id="ic-review-title"><i data-lucide="clipboard-check" aria-hidden="true"></i> بازبینی پیش‌فاکتور</h2>
        <button class="ic-close" type="button" @click="close($refs.review)" aria-label="بستن بازبینی">×</button>
    </header>
    <div class="ic-review-content">
        <dl class="ic-review-meta">
            <div><dt>مشتری</dt><dd>{{ $selectedCustomer?->name ?? 'مشتری گذری' }}</dd></div>
            <div><dt>روش پرداخت</dt><dd>{{ match ($paymentMethod) {'terms' => 'چکی / شرایطی', 'card' => 'کارت‌خوان', default => 'نقدی'} }}</dd></div>
            @if($paymentMethod === 'terms' && filled($termsNote))<div><dt>توافق پرداخت</dt><dd>{{ $termsNote }}</dd></div>@endif
        </dl>
        <ul class="ic-review-lines">
            @foreach($items as $index => $item)
                @php($p = $cartProducts->get($item['product_id']))
                <li wire:key="ic-review-{{ $item['product_id'] }}">
                    <span><strong>{{ $p?->name ?? 'کالای غیرفعال' }}</strong><small>{{ $p?->sku }} · {{ $item['quantity'] }} {{ $p?->unit ?: 'عدد' }}</small></span>
                    <span>{{ ($lineTotals[$index] ?? null) !== null ? number_format($lineTotals[$index]) : '—' }} تومان</span>
                </li>
            @endforeach
        </ul>
        <p class="ic-review-total"><strong>مبلغ کل</strong><strong>{{ $total !== null ? number_format($total) : '—' }} تومان</strong></p>
        @if(filled($invoiceNote))<p class="ic-review-note">{{ $invoiceNote }}</p>@endif
        <p class="ic-footnote">با ارسال به مالی، قیمت و موجودی دوباره بررسی می‌شود و اقلام تا {{ $reservationHours }} ساعت رزرو می‌شوند.</p>
        @foreach(['proforma', 'items', 'warehouseId', 'customerId', 'termsNote', 'sellerEmployeeId', 'autosave'] as $field)
            @error($field)<p class="ic-error" role="alert">{{ $message }}</p>@enderror
        @endforeach
    </div>
    <form class="ic-review-actions" wire:submit="completeSale">
        <button class="ic-button quiet" type="button" @click="close($refs.review)">بازگشت به ویرایش</button>
        <button class="ic-button ic-submit" type="submit" wire:loading.attr="disabled" wire:target="completeSale" :disabled="!online" @disabled(!$canSubmitProforma)>
            تأیید و ارسال به مالی
        </button>
    </form>
</dialog>
