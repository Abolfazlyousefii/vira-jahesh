<div class="v-workspace v-unified-workspace fulfillment" x-data
    @fulfillment-selected.window="$nextTick(() => { if (matchMedia('(max-width: 760px)').matches) $refs.fulfillmentDetail?.focus(); })"
    @fulfillment-queue-advanced.window="$nextTick(() => $refs.fulfillmentQueue?.focus())">
    <header class="fulfillment-top">
        <div class="fulfillment-heading">
            <div class="fulfillment-heading-icon"><i data-lucide="{{ $page['icon'] }}" aria-hidden="true"></i></div>
            <h1>{{ $page['title'] }}</h1>
        </div>
        @if(count($desks) > 1)
            <nav class="fulfillment-nav" aria-label="کارتابل‌های گردش فاکتور">
                @foreach($desks as $key => $stage)
                    <a href="{{ route('panel.fulfillment.'.$key) }}" @if($activeDesk === $key) aria-current="page" @endif>
                        <i data-lucide="{{ $stage['icon'] }}" aria-hidden="true"></i><span>{{ $stage['label'] }}</span>
                    </a>
                @endforeach
            </nav>
        @endif
    </header>

    @if($desk === 'finance')
        <div><a class="fulfillment-button" href="{{ route('panel.fulfillment.finance') }}"><i data-lucide="file-text" aria-hidden="true"></i> بازگشت به بررسی مالی پیش‌فاکتورها</a></div>
    @endif
    @if($notice)<p class="fulfillment-notice" role="status"><i data-lucide="check-circle-2" aria-hidden="true"></i>{{ $notice }}</p>@endif

    <div class="fulfillment-workbench">
        <section class="fulfillment-panel" aria-labelledby="fulfillment-queue" @if($desk !== 'finance') wire:poll.15s.visible @endif>
            @if(count($stages) > 1)
                <nav class="fulfillment-stage-nav" aria-label="مرحلهٔ ارسال و بسته‌بندی">
                    @foreach($stages as $key => $label)
                        <a href="{{ route('panel.fulfillment.dispatch', ['stage' => $key]) }}" @if($desk === $key) aria-current="page" @endif>{{ $label }}</a>
                    @endforeach
                </nav>
            @endif
            <header class="fulfillment-panel-head">
                <h2 id="fulfillment-queue" tabindex="-1" x-ref="fulfillmentQueue">{{ $archived ? ($desk === 'shipping' ? 'ارسال‌شده‌ها' : 'سوابق کارتابل') : $queueTitle }}</h2>
                <span>{{ number_format($orders->total()) }} فاکتور</span>
            </header>
            <div class="fulfillment-tools">
                <input type="search" wire:model.live.debounce.300ms="search" maxlength="100" aria-label="جست‌وجوی فاکتور" placeholder="شماره فاکتور یا نام مشتری">
                <div class="fulfillment-views" aria-label="نمای صف">
                    <button type="button" wire:click="showArchive(false)" aria-pressed="{{ $archived ? 'false' : 'true' }}">صف</button>
                    <button type="button" wire:click="showArchive(true)" aria-pressed="{{ $archived ? 'true' : 'false' }}">سوابق</button>
                </div>
            </div>
            <div class="fulfillment-list" wire:loading.class="fulfillment-busy" wire:target="search, showArchive">
                @forelse($orders as $order)
                    <button class="fulfillment-row" type="button" wire:click="selectOrder({{ $order->id }})" wire:key="order-{{ $order->id }}"
                        aria-pressed="{{ $current?->id === $order->id ? 'true' : 'false' }}">
                        <span class="fulfillment-number"><bdi>{{ $order->sale->invoice_number }}</bdi><small>{{ $order->lines_count }} ردیف</small></span>
                        <span class="fulfillment-customer"><strong>{{ $order->sale->customer_name }}</strong><small>{{ $order->sale->warehouse->name }}</small></span>
                        <span class="fulfillment-badge" data-status="{{ $order->status }}">{{ $statuses[$order->status] }}</span>
                        <i data-lucide="chevron-left" aria-hidden="true"></i>
                    </button>
                @empty
                    <p class="fulfillment-empty">{{ $search !== '' ? 'فاکتوری مطابق جست‌وجو پیدا نشد.' : ($archived ? 'سابقه‌ای برای این مرحله ثبت نشده است.' : 'در این صف فاکتوری منتظر رسیدگی نیست.') }}</p>
                @endforelse
            </div>
            @if($orders->hasPages())<div class="fulfillment-pager">{{ $orders->links() }}</div>@endif
        </section>

        <section class="fulfillment-panel fulfillment-detail" aria-labelledby="fulfillment-detail">
            @if($current)
                @php
                    $sale = $current->sale;
                    $started = $current->status === 'collecting';
                    $completedLines = $current->lines->filter(fn ($line) => $line->picked === $line->item->quantity)->count();
                @endphp
                <header class="fulfillment-panel-head fulfillment-detail-head">
                    <div>
                        <h2 id="fulfillment-detail" tabindex="-1" x-ref="fulfillmentDetail">فاکتور <bdi>{{ $sale->invoice_number }}</bdi></h2>
                        <p>{{ $sale->customer_name }} · {{ $sale->warehouse->name }}</p>
                    </div>
                    @if($desk === 'picking')
                        <a class="fulfillment-button" href="{{ route('panel.fulfillment.print', $current->id) }}" target="_blank" rel="noopener"><i data-lucide="printer" aria-hidden="true"></i> چاپ برگهٔ جمع‌آوری</a>
                    @endif
                    @if($canPrintInvoice)
                        <a class="fulfillment-button" href="{{ route('panel.sales.print', $sale->id) }}" target="_blank" rel="noopener">چاپ فاکتور</a>
                    @endif
                </header>
                <div class="fulfillment-body" wire:key="detail-{{ $current->id }}">
                    @if($errors->any())
                        <div class="fulfillment-error" role="alert">
                            @foreach($errors->all() as $message)<p>{{ $message }}</p>@endforeach
                        </div>
                    @endif

                    @if($desk === 'finance')
                        <dl class="fulfillment-amounts" aria-label="مبالغ به تومان">
                            <div><dt>مبلغ فاکتور</dt><dd>{{ number_format($sale->total_toman) }} <small>تومان</small></dd></div>
                            <div><dt>دریافتی اولیه</dt><dd>{{ number_format($sale->received_toman) }} <small>تومان</small></dd></div>
                            <div><dt>ماندهٔ اولیه</dt><dd>{{ number_format($sale->balance_toman) }} <small>تومان</small></dd></div>
                        </dl>
                        @if($sale->payment_terms_note)<p class="fulfillment-meta">شرایط فروش · {{ $sale->payment_terms_note }}</p>@endif
                    @endif

                    @if($desk === 'picking' && ! $archived)
                        <p class="fulfillment-meta">تأیید مالی شده · {{ $statuses[$current->status] }}</p>
                        <div class="fulfillment-progress">
                            <label for="fulfillment-progress">{{ $completedLines }} از {{ $current->lines->count() }} ردیف کامل</label>
                            <progress id="fulfillment-progress" max="{{ $current->lines->count() }}" value="{{ $completedLines }}"></progress>
                        </div>
                        @if($started && $canManage)
                            <form class="fulfillment-scan" wire:submit="scan">
                                <label for="fulfillment-barcode"><i data-lucide="scan-line" aria-hidden="true"></i> اسکن بارکد کالا</label>
                                <div><input id="fulfillment-barcode" type="text" dir="ltr" inputmode="numeric" placeholder="بارکد" autocomplete="off" maxlength="64" required
                                        wire:model="scanCode" wire:loading.attr="readonly" wire:target="scan">
                                    <button class="fulfillment-button" type="submit" wire:loading.attr="disabled" wire:target="scan">ثبت اسکن</button></div>
                            </form>
                        @endif
                    @endif

                    <table class="fulfillment-items">
                        <thead><tr><th scope="col">کالا و تنوع</th><th scope="col">مقدار</th>
                            @if($desk === 'picking')<th scope="col">جمع‌شده</th>@endif
                        </tr></thead>
                        <tbody>
                            @foreach($current->lines as $line)
                                <tr wire:key="pick-line-{{ $line->id }}">
                                    <td><strong>{{ $line->item->name }}</strong><small><bdi data-number-format="latin">{{ $line->item->sku }}</bdi>@if($line->variant) · {{ $line->variant }}@endif</small></td>
                                    <td>{{ number_format($line->item->quantity) }} <small>{{ $line->unit }}</small></td>
                                    @if($desk === 'picking')
                                        <td>
                                            @if($started && $canManage)
                                                @php($checked = $line->picked === $line->item->quantity)
                                                <div class="fulfillment-line-control">
                                                    <form wire:submit="saveQuantity({{ $line->id }})">
                                                        <input type="text" inputmode="numeric" dir="ltr" maxlength="7" wire:model="quantities.{{ $line->id }}" aria-label="تعداد جمع‌شدهٔ {{ $line->item->name }}، کد {{ $line->item->sku }}">
                                                        <button type="submit" class="fulfillment-button" aria-label="ذخیرهٔ تعداد {{ $line->item->name }}" wire:loading.attr="disabled">ثبت</button>
                                                    </form>
                                                    <button type="button" class="fulfillment-button fulfillment-tick" aria-pressed="{{ $checked ? 'true' : 'false' }}"
                                                        aria-label="تکمیل جمع‌آوری {{ $line->item->name }}، کد {{ $line->item->sku }}"
                                                        wire:click="togglePicked({{ $line->id }}, {{ $checked ? 'false' : 'true' }})" wire:loading.attr="disabled"><i data-lucide="check" aria-hidden="true"></i></button>
                                                </div>
                                            @else
                                                {{ number_format($line->picked) }}
                                            @endif
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>

                    @if($canManage)
                        @include('sales::livewire.fulfillment-form')
                    @endif
                    @if($desk === 'finance' && $current->finance_review)
                        @include('sales::livewire.sale-journal-link')
                        <p class="fulfillment-meta">نتیجهٔ بررسی · {{ $current->finance_review }} @if($current->finance_reference) · مرجع <bdi data-number-format="latin">{{ $current->finance_reference }}</bdi>@endif</p>
                    @endif
                    @if($current->packages && in_array($desk, ['packing', 'shipping'], true))
                        <p class="fulfillment-meta">{{ $current->packages }} بسته @if($current->packing_note) · {{ $current->packing_note }}@endif</p>
                    @endif
                    @if($desk === 'shipping' && $current->shipping_method)
                        <p class="fulfillment-meta">{{ $methods[$current->shipping_method] }} @if($current->tracking) · رهگیری <bdi data-number-format="latin">{{ $current->tracking }}</bdi>@endif</p>
                        @if($current->dispatch_document_id && auth()->user()->can('inventory.view'))
                            <a class="fulfillment-button" href="{{ route('panel.inventory.documents.show', ['source' => 'new', 'documentId' => $current->dispatch_document_id]) }}"><i data-lucide="file-text" aria-hidden="true"></i> مشاهده حوالهٔ خروج</a>
                        @endif
                    @endif
                    @if($current->history)
                        <details class="fulfillment-history">
                            <summary>سابقهٔ رسیدگی</summary>
                            <ol>
                                @foreach(array_reverse($current->history) as $event)
                                    <li><strong>{{ $statuses[$event['to']] }}</strong> · {{ $event['actor'] }}
                                        <small>{{ \Morilog\Jalali\Jalalian::fromCarbon(\Illuminate\Support\Carbon::parse($event['at'])->timezone('Asia/Tehran'))->format('Y/m/d · H:i') }}</small></li>
                                @endforeach
                            </ol>
                        </details>
                    @endif
                </div>
            @else
                <div class="fulfillment-placeholder"><i data-lucide="files" aria-hidden="true"></i><h2 id="fulfillment-detail">جزئیات فاکتور</h2><p>برای مشاهدهٔ اقلام، یک فاکتور از فهرست انتخاب کنید.</p>
                    @error('fulfillment')<p class="fulfillment-error" role="alert">{{ $message }}</p>@enderror
                </div>
            @endif
        </section>
    </div>
</div>
