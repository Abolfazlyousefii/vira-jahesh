@php
    $saleTitle = $usesProforma ? ($editingProforma ? 'ویرایش پیش‌فاکتور' : 'ثبت پیش‌فاکتور') : 'فاکتور جدید';
    $optionalFields = ['sellerEmployeeId', 'invoiceNote', 'note', 'visitAddress', 'visitProvince', 'visitCity', 'visitLatitude', 'visitLongitude', 'visit.name', 'visit.address', 'visit.province', 'visit.city', 'visit.latitude', 'visit.longitude'];
    $lineCount = count($items);
    $savingFields = 'pickProduct,addItem,addFirstMatch,scanBarcode,addSelectedVariant,applyVariants,changeQuantity,removeItem,refreshPrices,items,invoiceNote,termsNote,visitAddress,visitCity,visitProvince,visitEnabled,selectCustomer,clearCustomer,createCustomer,selectPartyVisit,warehouseId,sellerEmployeeId,paymentMethod';
    $warehouseName = $warehouses->firstWhere('id', (int) $warehouseId)?->name;
    $sendDisabled = !$items || $total === null || !$canSubmitProforma;
@endphp
<header class="ic-heading">
    <div class="ic-heading-title">
        <h1>{{ $saleTitle }}</h1>
        @if($usesProforma && ($proformaId || $errors->has('autosave')))
            <div class="ic-save-status" role="status">
                <span wire:loading.delay wire:target="{{ $savingFields }}">در حال ذخیره…</span>
                <span wire:loading.remove wire:target="{{ $savingFields }}">
                    @error('autosave')
                        <span class="ic-error">تغییرات ذخیره نشدند</span>
                    @elseif($proformaId)
                        <span class="ic-autosave-confirmed">ذخیره شد</span>
                        <bdi data-number-format="latin">{{ \Modules\Sales\Models\Proforma::numberFor($proformaId) }}</bdi>
                    @enderror
                </span>
            </div>
        @endif
    </div>
    <a class="ic-button quiet" href="{{ $usesProforma ? route('panel.sales.proformas', ['drafts' => 1]) : route('panel.sales') }}">
        {{ $usesProforma ? 'پیش‌نویس‌ها' : 'فاکتورها' }} <i data-lucide="arrow-left" aria-hidden="true"></i>
    </a>
</header>

<x-workspace.feedback :notice="$notice" />
@if($usesProforma)
    <p class="ic-autosave-offline" role="status" x-show="!online" x-cloak>ارتباط قطع است. صفحه را باز نگه دارید تا تغییرات فرم پس از اتصال ذخیره شوند.</p>
@endif

<div class="ic-sheet">
    @if($usesProforma)<div class="ic-compose-main">@endif
    <section class="ic-context" aria-label="{{ $usesProforma ? 'مشتری' : 'مشتری و انبار' }}">
        <div class="ic-customer" @click.outside="customerOpen = false">
            <div class="ic-label-row">
                <label for="ic-customer-search">@if($usesProforma)<i data-lucide="user-round" aria-hidden="true"></i>@endif مشتری</label>
                @if($usesProforma && $selectedCustomer)
                    <button class="ic-text" type="button" x-show="!customerEditing" @click="customerEditing = true; $nextTick(() => $refs.customerSearch.focus())">تغییر مشتری</button>
                    <button class="ic-text" type="button" x-show="customerEditing" x-cloak @click="customerEditing = false; customerOpen = false">بازگشت</button>
                @elseif($selectedCustomer)
                    <button class="ic-text" type="button" wire:click="clearCustomer">مشتری گذری</button>
                @else
                    <small>مشتری گذری</small>
                @endif
            </div>
            @if($usesProforma && $selectedCustomer)
                <div class="ic-selected-customer" x-show="!customerEditing">
                    <strong>{{ $selectedCustomer->name }}</strong>
                    <span><i data-lucide="phone" aria-hidden="true"></i> <bdi>{{ $selectedCustomer->mobile }}</bdi></span>
                </div>
            @endif
            <div class="ic-customer-entry" @if($usesProforma && $selectedCustomer) x-show="customerEditing" x-cloak @endif>
                <span class="ic-search">
                    <i data-lucide="user-round" aria-hidden="true"></i>
                    <input id="ic-customer-search" x-ref="customerSearch" type="search" role="combobox" :aria-expanded="customerOpen && $wire.customerSearch.trim().length >= 2"
                        aria-controls="ic-customer-results" aria-autocomplete="list" wire:model.live.debounce.300ms="customerSearch"
                        @input="customerOpen = true; customerActive = -1" @keydown="customerKey($event)" @focus="customerOpen = true"
                        placeholder="{{ $selectedCustomer?->name ?? 'نام یا شماره مشتری' }}" maxlength="120" autocomplete="off">
                </span>
                @can('customers.manage')
                    <button class="ic-button quiet ic-customer-add" type="button" @click="open($refs.customerDialog)" aria-label="افزودن مشتری جدید">
                        <i data-lucide="user-plus" aria-hidden="true"></i>
                    </button>
                @endcan
                <div class="ic-results" id="ic-customer-results" role="listbox" x-ref="customerResults"
                    x-show="customerOpen && $wire.customerSearch.trim().length >= 2" x-cloak x-transition.opacity.duration.150ms @keydown="customerKey($event)">
                    <span wire:loading.delay wire:target="customerSearch">در حال جست‌وجو…</span>
                    @forelse($customers as $customer)
                        <button type="button" role="option" data-customer wire:key="ic-customer-{{ $customer->id }}"
                            wire:click="selectCustomer({{ $customer->id }})" aria-selected="{{ (int) $customerId === $customer->id ? 'true' : 'false' }}">
                            <strong>{{ $customer->name }}</strong><bdi>{{ $customer->mobile }}</bdi>
                        </button>
                    @empty
                        <p>مشتری پیدا نشد.</p>
                    @endforelse
                </div>
            </div>
            @if($selectedCustomer)
                @if($usesProforma)
                    <button class="ic-text" type="button" x-show="customerEditing" x-cloak wire:click="clearCustomer">ادامه با مشتری گذری</button>
                @else
                    <small class="ic-customer-meta"><bdi>{{ $selectedCustomer->mobile }}</bdi></small>
                @endif
            @endif
            @error('customerId')<p class="ic-error" role="alert">{{ $message }}</p>@enderror
        </div>

        @unless($usesProforma)<label class="ic-field">انبار
            <select class="ic-control" wire:model.live="warehouseId">
                <option value="">انتخاب انبار</option>
                @foreach($warehouses as $warehouse)<option value="{{ $warehouse->id }}">{{ $warehouse->name }}</option>@endforeach
            </select>
            @error('warehouseId')<small class="ic-error" role="alert">{{ $message }}</small>@enderror
        </label>@endunless
    </section>

    <section class="ic-items" aria-labelledby="ic-items-heading">
        <header class="ic-item-toolbar">
            <div class="ic-item-caption"><h2 id="ic-items-heading">@if($usesProforma)<i data-lucide="package" aria-hidden="true"></i>@endif {{ $usesProforma ? 'اقلام پیش‌فاکتور' : 'اقلام' }}</h2>@if($lineCount)<small>{{ $lineCount }} ردیف</small>@endif</div>
            @unless($usesProforma)
            <div class="ic-quick-search" x-data="{ quickOpen: false }" @click.outside="quickOpen = false" @keydown.escape.stop="quickOpen = false">
                <label class="ic-search">
                    <i data-lucide="search" aria-hidden="true"></i>
                    <input aria-label="جست‌وجو و افزودن کالا" type="search" wire:model.live.debounce.300ms="search"
                        @focus="quickOpen = true" @input="quickOpen = true" wire:keydown.enter.prevent="openCatalog"
                        placeholder="نام، کد یا بارکد کالا" maxlength="160">
                </label>
                @if(mb_strlen(trim($search)) >= 2 && !$catalogOpen)
                    <div class="ic-quick-results" x-show="quickOpen" x-cloak>
                        @forelse($cards->take(5) as $card)
                            <button type="button" wire:click="pickProduct({{ $card->id }})"><strong>{{ $card->group?->name ?? $card->name }}</strong><small>{{ number_format($card->lowest_price) }} تومان</small></button>
                        @empty
                            <span>کالایی پیدا نشد.</span>
                        @endforelse
                    </div>
                @endif
            </div>
            @endunless
            <div class="ic-item-actions">
                <button class="ic-button {{ $usesProforma ? 'ic-add-products' : 'quiet' }}" x-ref="addProducts" type="button" wire:click="openCatalog" wire:loading.attr="disabled" wire:target="openCatalog" @if($usesProforma) :disabled="!online" @endif>
                    <i data-lucide="plus" aria-hidden="true"></i> {{ $usesProforma ? 'افزودن کالا' : 'انتخاب کالا' }}
                </button>
                @if($usesProforma)
                    <button class="ic-button quiet" type="button" @click="openScanner()" :disabled="!online">
                        <i data-lucide="scan-line" aria-hidden="true"></i> اسکن بارکد
                    </button>
                @endif
            </div>
        </header>

        @if($items)
            <div class="ic-table-wrap">
                <table class="ic-cart">
                    <thead><tr>
                        <th scope="col">کالا و تنوع</th><th scope="col">موجودی آزاد</th><th scope="col">تعداد</th>
                        <th scope="col">قیمت واحد <small>تومان</small></th><th scope="col">مبلغ <small>تومان</small></th>
                        <th scope="col"><span class="ic-sr">حذف</span></th>
                    </tr></thead>
                    <tbody>
                        @foreach($items as $index => $item)
                            @php($product = $cartProducts->get($item['product_id']))
                            @php($available = $stock[$item['product_id']] ?? 0)
                            <tr wire:key="ic-line-{{ $item['product_id'] }}">
                                <td data-label="کالا">
                                    <div class="ic-product">
                                        @if($product)<x-product-visual :product="$product" />@endif
                                        <div>
                                            <button class="ic-product-name" type="button" wire:click="openProduct({{ $item['product_id'] }})">{{ $product?->name ?? 'کالا دیگر قابل فروش نیست' }}</button>
                                            <small>{{ collect([$product?->color, $product?->size])->filter()->join(' · ') }} <bdi>{{ $product?->sku }}</bdi></small>
                                        </div>
                                    </div>
                                </td>
                                <td data-label="موجودی آزاد">
                                    @if((int) \Modules\Core\Support\WorkspaceAccess::digits((string) $item['quantity']) > $available)
                                        <span class="ic-badge red" title="موجودی کمتر از تعداد درخواستی">{{ number_format($available) }} {{ $product?->unit ?: 'عدد' }}</span>
                                    @else
                                        <span @class(['ic-stock-text' => $usesProforma])>{{ number_format($available) }} {{ $product?->unit ?: 'عدد' }}</span>
                                    @endif
                                </td>
                                <td data-label="تعداد">
                                    <div class="ic-quantity">
                                        <button type="button" wire:click="changeQuantity({{ $index }}, -1)" aria-label="کاهش تعداد {{ $product?->name }}">−</button>
                                        <input inputmode="numeric" aria-label="تعداد {{ $product?->name }}" wire:model.live.debounce.350ms="items.{{ $index }}.quantity">
                                        <button type="button" wire:click="changeQuantity({{ $index }}, 1)" aria-label="افزایش تعداد {{ $product?->name }}">+</button>
                                    </div>
                                    @error('items.'.$index.'.quantity')<small class="ic-error">{{ $message }}</small>@enderror
                                </td>
                                <td data-label="قیمت واحد">{{ number_format($quotedPrices[$item['product_id']] ?? 0) }}</td>
                                <td data-label="مبلغ"><strong>{{ ($lineTotals[$index] ?? null) !== null ? number_format($lineTotals[$index]) : '—' }}</strong></td>
                                <td><button class="ic-remove" type="button" wire:click="removeItem({{ $index }})" aria-label="حذف {{ $product?->name }}">@if($usesProforma)<i data-lucide="trash-2" aria-hidden="true"></i>@else × @endif</button></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <p class="ic-sheet-empty">هنوز کالایی اضافه نشده است.</p>
        @endif
        @error('items')<p class="ic-error ic-items-error" role="alert">{{ $message }} <button class="ic-text" type="button" wire:click="refreshPrices">به‌روزرسانی قیمت‌ها</button></p>@enderror
        @if($usesProforma)
            <footer class="ic-inventory-note">
                <i data-lucide="warehouse" aria-hidden="true"></i>
                {{ $warehouseName ? 'موجودی آزاد از '.$warehouseName : 'انبار فروش تعریف نشده است.' }}
            </footer>
        @endif
    </section>

    @if($usesProforma)</div><aside class="ic-compose-rail" aria-label="جزئیات و جمع‌بندی">@endif
    @if($usesProforma)
    <section class="ic-options">
        <h2 class="ic-rail-title"><i data-lucide="clipboard-list" aria-hidden="true"></i> جزئیات و شرایط پرداخت</h2>
        <label class="ic-field ic-proforma-note">توضیحات و یادداشت تحویل
            <textarea wire:model.live.debounce.500ms="invoiceNote" rows="2" maxlength="2000" placeholder="توضیحات پیش‌فاکتور یا هماهنگی تحویل…"></textarea>
            @error('invoiceNote')<small class="ic-error" role="alert">{{ $message }}</small>@enderror
        </label>
    @endif
    <details class="{{ $usesProforma ? 'ic-extra-details' : 'ic-options' }}" wire:ignore.self @if($usesProforma && $errors->hasAny($optionalFields)) open @endif>
        <summary>
            <i data-lucide="sliders-horizontal" aria-hidden="true"></i>
            <span>{{ $usesProforma ? 'فروشنده و محل مراجعه' : 'جزئیات بیشتر' }} @unless($usesProforma)<small>فروشنده، توضیحات و محل مراجعه</small>@endunless</span>
            @if($errors->hasAny($optionalFields))<span class="ic-error" role="alert">نیاز به بررسی</span>@endif
            <i class="ic-option-chevron" data-lucide="chevron-down" aria-hidden="true"></i>
        </summary>
        <div class="ic-option-fields">
            <label class="ic-field">فروشنده
                <select class="ic-control" wire:model.live="sellerEmployeeId">
                    @unless(app(\Modules\Core\Support\SalesResponsibilityAccess::class)->initialAssigneeId())<option value="">ثبت‌کننده · بدون پروفایل پرسنلی</option>@endunless
                    @foreach($sellers as $seller)<option value="{{ $seller->id }}">{{ $seller->name }}</option>@endforeach
                </select>
            </label>
            @unless($usesProforma)<label class="ic-field">توضیحات فاکتور
                <textarea wire:model="invoiceNote" rows="2" maxlength="2000"></textarea>
            </label>@endunless
            <div class="ic-visit-fields">
                <label class="ic-checkbox"><input type="checkbox" wire:model.live="visitEnabled"> ثبت محل مراجعه</label>
                @if($visitEnabled)
                    @if(!empty($partyAddresses))
                        <label class="ic-field">نشانی ثبت‌شده مشتری
                            <select class="ic-control" wire:change="selectPartyVisit($event.target.value)" wire:key="invoice-addresses-{{ $customerId }}">
                                <option value="">ورود نشانی به‌صورت دستی</option>
                                @foreach($partyAddresses as $key => $option)
                                    <option value="{{ $key }}" @selected($visitFromParty && $visitAddress === $option['address'])>{{ $option['name'] }} @if($option['city']) · {{ $option['city'] }}@endif</option>
                                @endforeach
                            </select>
                        </label>
                    @endif
                    <div class="ic-location-fields">
                        <label>استان
                            <select wire:model.live="visitProvince"><option value="">انتخاب استان</option>@foreach($provinces as $province)<option>{{ $province }}</option>@endforeach</select>
                        </label>
                        <label>شهر
                            <input @if($usesProforma) wire:model.live.debounce.500ms="visitCity" @else wire:model="visitCity" @endif list="ic-cities" maxlength="100">
                            <datalist id="ic-cities">@foreach($cities as $city)<option value="{{ $city }}"></option>@endforeach</datalist>
                        </label>
                    </div>
                    <label class="ic-field">آدرس
                        <textarea @if($usesProforma) wire:model.live.debounce.500ms="visitAddress" @else wire:model="visitAddress" @endif rows="2" maxlength="500"></textarea>
                    </label>
                @endif
            </div>
            @foreach($optionalFields as $field)
                @error($field)<p class="ic-error" role="alert">{{ $message }}</p>@enderror
            @endforeach
        </div>
    </details>

    @if($usesProforma)</section>@endif
    <form class="ic-checkout" wire:submit="{{ $usesProforma ? 'reviewProforma' : 'completeSale' }}" aria-label="ثبت سند فروش">
        <div class="ic-payment-field">
            @if($usesProforma)
                <fieldset class="ic-payment-options">
                    <legend>روش پرداخت</legend>
                    @foreach(['cash' => 'نقدی', 'card' => 'کارت‌خوان', 'terms' => 'چکی / شرایطی'] as $value => $label)
                        <label><input type="radio" wire:model.live="paymentMethod" value="{{ $value }}"> <span>{{ $label }}</span></label>
                    @endforeach
                </fieldset>
            @else
            <label class="ic-field">روش پرداخت
                <select class="ic-control" wire:model.live="paymentMethod">
                    <option value="cash">نقدی</option><option value="card">کارت‌خوان</option><option value="terms">شرایطی</option>
                </select>
            </label>
            @if(!$usesProforma && $paymentMethod !== 'terms')
                <label class="ic-checkbox"><input type="checkbox" wire:model.live="paymentConfirmed"> کل مبلغ دریافت شد.</label>
            @endif
            @endif
        </div>

        @if($paymentMethod === 'terms')
            <div class="ic-terms-fields">
                <label class="ic-field">توضیح شرایط پرداخت
                    <textarea @if($usesProforma) wire:model.live.debounce.500ms="termsNote" @else wire:model="termsNote" @endif rows="2" maxlength="2000" required placeholder="توافق پرداخت با مشتری…"></textarea>
                </label>
                <small>دریافت اولیه ۰ تومان · مانده {{ $total !== null ? number_format($total) : '—' }} تومان</small>
                @error('termsNote')<p class="ic-error" role="alert">{{ $message }}</p>@enderror
                @error('customerId')<p class="ic-error"><a href="#ic-customer-search">مشتری فروش شرایطی را انتخاب کنید.</a></p>@enderror
            </div>
        @endif
        @if($usesProforma)
            <div class="ic-checkout-summary" x-ref="checkoutSummary">
                <h2 class="ic-rail-title"><i data-lucide="receipt-text" aria-hidden="true"></i> جمع‌بندی و ارسال</h2>
            <p class="ic-summary-count"><span>تعداد ردیف‌ها</span><strong>{{ number_format($lineCount) }}</strong></p>
        @endif
        <div class="ic-checkout-total"><span>مبلغ کل</span>
            @if($usesProforma)<div>@endif<strong>{{ $total !== null ? number_format($total) : '—' }}</strong> <small>تومان</small>@if($usesProforma)</div>@endif
        </div>
        <div class="ic-checkout-actions">
            @if($usesProforma)
                <button type="button" class="ic-button quiet" wire:click="saveProformaDraft" wire:loading.attr="disabled" wire:target="saveProformaDraft,completeSale">
                    <span wire:loading.remove wire:target="saveProformaDraft">ذخیره و خروج</span><span wire:loading wire:target="saveProformaDraft">در حال ذخیره…</span>
                </button>
            @endif
            <button type="submit" class="ic-button ic-submit" wire:loading.attr="disabled" wire:target="reviewProforma,completeSale,saveProformaDraft,refreshPrices,applyVariants"
                @if($usesProforma) :disabled="!online || @js($sendDisabled)" @endif
                @disabled(!$items || $total === null || (!$usesProforma && $paymentMethod !== 'terms' && !$paymentConfirmed) || ($usesProforma && !$canSubmitProforma))>
                <span wire:loading.remove wire:target="reviewProforma,completeSale">{{ $usesProforma ? 'ارسال به مالی' : 'ثبت فاکتور' }}</span>
                <span wire:loading wire:target="reviewProforma,completeSale">در حال بررسی…</span>
                <i data-lucide="arrow-left" aria-hidden="true"></i>
            </button>
        </div>
        @if($usesProforma)
            <small class="ic-checkout-help">{{ $canSubmitProforma ? 'ارسال به مالی، اقلام را تا '.$reservationHours.' ساعت رزرو می‌کند.' : 'کارتابل بررسی مالی در حال حاضر غیرفعال است.' }}</small>
        @endif
        @foreach(['autosave', 'proforma', 'paymentConfirmed', 'paymentMethod', 'paymentTerms'] as $field)
            @error($field)<p class="ic-error ic-checkout-error" role="alert">{{ $message }}</p>@enderror
        @endforeach
        @if($usesProforma)</div>@endif
    </form>
    @if($usesProforma)</aside>@endif
</div>
@if($usesProforma && $items)
    <div class="ic-mobile-total" x-show="!checkoutInView" x-cloak>
        <div><small>مبلغ کل</small><strong>{{ $total !== null ? number_format($total) : '—' }} تومان</strong></div>
        <button class="ic-button ic-submit" type="button" wire:click="reviewProforma" wire:loading.attr="disabled" wire:target="reviewProforma"
            :disabled="!online || @js($sendDisabled)">ارسال به مالی</button>
    </div>
@endif
