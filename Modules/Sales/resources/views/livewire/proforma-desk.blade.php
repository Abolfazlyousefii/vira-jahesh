<div class="v-workspace v-unified-workspace fulfillment proforma-desk" x-data
    @fulfillment-selected.window="$nextTick(() => { if (matchMedia('(max-width: 760px)').matches) $refs.fulfillmentDetail?.focus(); })">
    @php($labels = \Modules\Sales\Models\Proforma::LABELS)
    <header class="fulfillment-top">
        <div class="fulfillment-heading">
            <div class="fulfillment-heading-icon"><i data-lucide="{{ $finance ? 'wallet-cards' : 'files' }}" aria-hidden="true"></i></div>
            <h1>{{ $title }}</h1>
        </div>
        @if($finance)
            <a class="fulfillment-button" href="{{ route('panel.fulfillment.finance.previous') }}"><i data-lucide="history" aria-hidden="true"></i> کارتابل فاکتورهای قبلی</a>
        @elseif($canEdit && \Modules\Sales\Support\ProformaAccess::startsNew())
            <a class="fulfillment-button fulfillment-primary" href="{{ route('panel.sales.create') }}"><i data-lucide="plus" aria-hidden="true"></i> پیش‌فاکتور جدید</a>
        @endif
    </header>

    @if($notice)<p class="fulfillment-notice" role="status"><i data-lucide="check-circle-2" aria-hidden="true"></i>{{ $notice }}</p>@endif
    <div class="fulfillment-workbench">
        <section class="fulfillment-panel" aria-labelledby="proforma-list">
            <header class="fulfillment-panel-head">
                <h2 id="proforma-list">{{ $finance ? ($archive ? 'سوابق مالی' : 'در انتظار بررسی') : ($drafts ? 'پیش‌نویس‌ها' : 'فهرست پیش‌فاکتورها') }}</h2>
                <span>{{ number_format($documents->total()) }} سند</span>
            </header>
            <div class="fulfillment-tools">
                <input type="search" wire:model.live.debounce.300ms="search" maxlength="100" aria-label="جست‌وجوی پیش‌فاکتور" placeholder="شماره پیش‌فاکتور یا نام مشتری">
                @if($finance)
                    <div class="fulfillment-views" aria-label="نمای کارتابل">
                        <button type="button" wire:click="showArchive(false)" aria-pressed="{{ $archive ? 'false' : 'true' }}">صف</button>
                        <button type="button" wire:click="showArchive(true)" aria-pressed="{{ $archive ? 'true' : 'false' }}">سوابق</button>
                    </div>
                @else
                    <nav class="fulfillment-views proforma-filters" aria-label="نمای پیش‌فاکتورها">
                        <a class="fulfillment-button" href="{{ route('panel.sales.proformas') }}" @unless($drafts) aria-current="page" @endunless>همه</a>
                        <a class="fulfillment-button" href="{{ route('panel.sales.proformas', ['drafts' => 1]) }}" @if($drafts) aria-current="page" @endif>پیش‌نویس‌ها</a>
                    </nav>
                @endif
            </div>
            <div class="fulfillment-list" wire:loading.class="fulfillment-busy" wire:target="search, showArchive">
                @forelse($documents as $document)
                    <button class="fulfillment-row proforma-row" type="button" wire:click="selectDocument({{ $document->id }})" wire:key="proforma-{{ $document->id }}"
                        aria-pressed="{{ $current?->id === $document->id ? 'true' : 'false' }}">
                        <span class="fulfillment-number"><bdi>{{ $document->number }}</bdi><small>{{ number_format(count($document->lines)) }} ردیف</small></span>
                        <span class="fulfillment-customer"><strong>{{ $document->customer_name }}</strong><small>{{ $document->warehouse_name }}</small></span>
                        <span class="fulfillment-badge" data-status="{{ $document->current_status }}">{{ $labels[$document->current_status] }}</span>
                        <i data-lucide="chevron-left" aria-hidden="true"></i>
                    </button>
                @empty
                    <p class="fulfillment-empty">پیش‌فاکتوری در این نما وجود ندارد.</p>
                @endforelse
            </div>
            @if($documents->hasPages())<div class="fulfillment-pager">{{ $documents->links() }}</div>@endif
        </section>

        <section id="fulfillment-detail" class="fulfillment-panel" x-ref="fulfillmentDetail" tabindex="-1" aria-label="جزئیات پیش‌فاکتور">
            @if($current)
                @php($status = $current->current_status)
                <header class="fulfillment-panel-head fulfillment-detail-head">
                    <div>
                        <h2>پیش‌فاکتور <bdi>{{ $current->number }}</bdi></h2>
                        <p>{{ $current->customer_name }} · {{ $current->warehouse_name }}</p>
                    </div>
                    <a class="fulfillment-button" href="{{ route($finance ? 'panel.fulfillment.finance.print' : 'panel.sales.proformas.print', $current->id) }}" target="_blank" rel="noopener"><i data-lucide="printer" aria-hidden="true"></i> چاپ پیش‌فاکتور</a>
                </header>
                <div class="fulfillment-body">
                    <dl class="fulfillment-amounts">
                        <div><dt>جمع پیش‌فاکتور</dt><dd>{{ number_format($current->total_toman) }} <small>تومان</small></dd></div>
                        <div><dt>روش پرداخت</dt><dd>{{ $current->payment_label }}</dd></div>
                        <div><dt>فروشنده</dt><dd>{{ $current->attribution['employee_name'] ?? 'بدون پروفایل پرسنلی' }}</dd></div>
                    </dl>
                    @if($status === 'pending')
                        <p class="proforma-reservation" role="status"><i data-lucide="clock-3" aria-hidden="true"></i> رزرو تا <bdi>{{ \Morilog\Jalali\Jalalian::fromCarbon($current->expires_at->timezone('Asia/Tehran'))->format('Y/m/d H:i') }}</bdi></p>
                    @elseif($status === 'expired')
                        <p class="fulfillment-error">مهلت رزرو تمام شده و موجودی آزاد است.</p>
                    @else
                        <div><span class="fulfillment-badge" data-status="{{ $status }}">{{ $labels[$status] }}</span></div>
                    @endif
                    @if($current->details['terms_note'] ?? null)<p class="fulfillment-meta"><strong>شرایط پرداخت</strong> · {{ $current->details['terms_note'] }}</p>@endif
                    @if($current->details['note'] ?? null)<p class="fulfillment-meta"><strong>توضیحات فروش</strong> · {{ $current->details['note'] }}</p>@endif
                    @if($current->lines)
                        <table class="fulfillment-items">
                            <thead><tr><th scope="col">کالا و تنوع</th><th scope="col">مقدار</th><th scope="col">فی · تومان</th></tr></thead>
                            <tbody>
                                @foreach($current->lines as $item)
                                    <tr>
                                        <td><strong>{{ $item['name'] }}</strong><small>{{ $item['variant'] }} <bdi>{{ $item['sku'] }}</bdi></small></td>
                                        <td>{{ number_format($item['quantity']) }} {{ $item['unit'] }}</td>
                                        <td>{{ number_format($item['unit_price_toman']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @else
                        <p class="fulfillment-meta">هنوز کالایی به این پیش‌نویس اضافه نشده است.</p>
                    @endif
                    @include('sales::livewire.sale-journal-link')
                    @if($canReview)
                        <form class="fulfillment-form" wire:submit="review('approve')">
                            <h3>نتیجهٔ بررسی مالی</h3>
                            <label>یادداشت بررسی<textarea wire:model="note" rows="2" maxlength="500" required></textarea></label>
                            @if($current->payment_method !== 'terms')
                                <label><span>{{ ($posting['card']??false)?'کد پیگیری کارت‌خوان':'مرجع دریافت · اختیاری' }}</span><input type="text" wire:model.live.blur="reference" maxlength="{{ ($posting['card']??false)?64:100 }}" @required($posting['card']??false)></label>
                                <label class="proforma-confirm"><input type="checkbox" wire:model="received"> دریافت کامل مبلغ را بررسی و تأیید کردم.</label>
                            @endif
                            @include('sales::livewire.sale-posting')
                            @foreach(['note', 'reference', 'proforma', 'items', 'posting'] as $field)
                                @error($field)<p class="fulfillment-error" role="alert">{{ $message }}</p>@enderror
                            @endforeach
                            <div class="proforma-actions">
                                @if(!$posting || ($posting['can'] && $postingPreview))
                                    <button type="submit" class="fulfillment-button fulfillment-primary" wire:loading.attr="disabled">{{ $posting?'تأیید و ثبت قطعی سند و فاکتور':'تأیید و صدور فاکتور' }}</button>
                                @endif
                                <button type="button" class="fulfillment-button" wire:click="review('returned')" wire:loading.attr="disabled" wire:target="review">برگشت برای اصلاح</button>
                                <button type="button" class="fulfillment-button proforma-danger" wire:click="review('rejected')" wire:confirm="این پیش‌فاکتور رد شود و رزرو آزاد شود؟" wire:loading.attr="disabled" wire:target="review">رد پیش‌فاکتور</button>
                            </div>
                            <p wire:loading wire:target="review" class="fulfillment-meta" role="status">در حال ثبت نتیجه…</p>
                        </form>
                    @else
                        @error('proforma')<p class="fulfillment-error" role="alert">{{ $message }}</p>@enderror
                    @endif
                    @if($canOpenSale || ($canEdit && in_array($status, [...\Modules\Sales\Models\Proforma::EDITABLE, 'pending'], true)))
                    <div class="proforma-actions">
                        @if($canOpenSale)
                            <a class="fulfillment-button" href="{{ route('panel.sales.show', ['saleId' => $current->sale_id, 'from' => 'proforma']) }}">فاکتور {{ \Modules\Sales\Models\Sale::invoiceNumberFor($current->sale_id) }} <i data-lucide="arrow-left" aria-hidden="true"></i></a>
                        @endif
                        @if($canEdit && in_array($status, \Modules\Sales\Models\Proforma::EDITABLE, true))
                            <a class="fulfillment-button fulfillment-primary" href="{{ route('panel.sales.create', ['proforma' => $current->id]) }}">ادامه و ویرایش</a>
                        @endif
                        @if($canEdit && in_array($status, [...\Modules\Sales\Models\Proforma::EDITABLE, 'pending'], true))
                            <button type="button" class="fulfillment-button proforma-danger" wire:click="cancel" wire:confirm="پیش‌فاکتور لغو شود؟ این کار رزرو فعال را آزاد می‌کند." wire:loading.attr="disabled" wire:target="cancel">لغو پیش‌فاکتور</button>
                        @endif
                    </div>
                    @endif
                    <details class="fulfillment-history">
                        <summary>سابقهٔ رسیدگی</summary>
                        <ol class="invoice-event-list">
                            @foreach(array_reverse($current->history) as $event)
                                <li>
                                    <span class="invoice-event-dot" aria-hidden="true"></span>
                                    <span class="invoice-event-text">
                                        <strong>{{ $labels[$event['to']] }}</strong><span>{{ $event['actor'] }}</span>
                                        @if($finance || in_array($event['to'], ['returned', 'rejected'], true))
                                            @if($event['note'])<span>{{ $event['note'] }}</span>@endif
                                            @if($finance && $event['reference'])<span>مرجع دریافت · <bdi>{{ $event['reference'] }}</bdi></span>@endif
                                        @endif
                                    </span>
                                    <time datetime="{{ $event['at'] }}">{{ \Morilog\Jalali\Jalalian::fromCarbon(\Illuminate\Support\Carbon::parse($event['at'])->timezone('Asia/Tehran'))->format('Y/m/d · H:i') }}</time>
                                </li>
                            @endforeach
                        </ol>
                    </details>
                </div>
            @else
                <div class="fulfillment-placeholder"><i data-lucide="files" aria-hidden="true"></i><h2>جزئیات پیش‌فاکتور</h2><p>برای مشاهدهٔ اقلام و سابقه، یک پیش‌فاکتور انتخاب کنید.</p></div>
            @endif
        </section>
    </div>
</div>
