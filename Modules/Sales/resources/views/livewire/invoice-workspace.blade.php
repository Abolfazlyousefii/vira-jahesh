<div class="invoice-workspace" x-data="{ stepFocus() { this.$nextTick(() => this.$refs.stepHeading?.focus()) } }" @invoice-step-changed.window="stepFocus()">
    <div class="main">
        <div class="heading"><div><h1 tabindex="-1" x-ref="stepHeading">صدور فاکتور</h1><p class="muted">از انتخاب مشتری تا کالای دقیق و دریافت وجه، قدم‌به‌قدم.</p></div><a class="iw-link" href="{{ route('panel.sales') }}">بازگشت به فاکتورها ←</a></div>
        <x-workspace.feedback :notice="$notice" />
        <nav class="wizard" aria-label="مراحل صدور فاکتور">@foreach([1 => 'مشتری و محل مراجعه', 2 => 'انتخاب کالا و تنوع', 3 => 'بررسی و پرداخت'] as $number => $label)<button type="button" class="{{ $step === $number ? 'current' : '' }}" wire:click="goToStep({{ $number }})" @if($step === $number) aria-current="step" @endif><b>{{ $number }}</b>{{ $label }}</button>@endforeach</nav>
        @if($step === 1)
            <section class="start-layout">
                <div class="startbox"><h2>این فاکتور برای چه کسی است؟</h2><p class="muted">مشتری را انتخاب کنید؛ یا برای فروش بدون نام با مشتری گذری ادامه دهید.</p>
                    <label class="field">جست‌وجوی مشتری<input type="search" wire:model.live.debounce.300ms="customerSearch" placeholder="نام، موبایل یا کد مشتری…" maxlength="120"></label>
                    <x-workspace.field label="مشتری فاکتور" name="customerId"><select wire:model.live="customerId"><option value="">مشتری گذری</option>@foreach($customers as $customer)<option value="{{ $customer->id }}">{{ $customer->name }} · {{ $customer->mobile }}</option>@endforeach</select></x-workspace.field>
                    @if($selectedCustomer)<div class="selectedcustomer"><div><strong>{{ $selectedCustomer->name }}</strong><small><bdi>{{ $selectedCustomer->mobile }}</bdi></small></div></div>@endif
                    <label class="field">انبار برداشت<select wire:model.live="warehouseId"><option value="">انتخاب انبار</option>@foreach($warehouses as $warehouse)<option value="{{ $warehouse->id }}">{{ $warehouse->name }}</option>@endforeach</select></label>@error('warehouseId')<p class="iw-error">{{ $message }}</p>@enderror
                    <div class="help">موجودی و قیمت هنگام ثبت نهایی دوباره بررسی می‌شوند. انتخاب کالا هنوز موجودی را رزرو یا کم نمی‌کند.</div>
                </div>
                <div class="startbox"><h2>محل مراجعه</h2><p class="muted">برای مراجعه به مغازه یا محل مشتری، نشانی و نقطه را به این فاکتور اضافه کنید.</p>
                    <label><input type="checkbox" wire:model.live="visitEnabled"> ثبت محل مراجعه — اختیاری</label>
                    @if($visitEnabled)
                        <label class="field">نام محل<input wire:model="visitName" maxlength="100" placeholder="مثلاً فروشگاه مرکزی مشتری"></label>@error('visitName')<p class="iw-error">{{ $message }}</p>@enderror
                        <label class="field">نشانی<textarea wire:model="visitAddress" rows="2" maxlength="500" placeholder="شهر، خیابان و پلاک…"></textarea></label>@error('visitAddress')<p class="iw-error">{{ $message }}</p>@enderror
                        <div x-data="invoiceVisitMap($wire)" class="iw-map-component">
                            <button type="button" @click="openMap()" x-show="!shown">نمایش نقشهٔ آنلاین</button>
                            <p class="mapnote" x-show="!shown">نقشه از OpenStreetMap دریافت می‌شود. بدون نقشه هم می‌توانید مختصات وارد کنید؛ موقعیت دستگاه درخواست نمی‌شود.</p>
                            <div x-show="shown" x-cloak wire:ignore class="mapbox" x-ref="map" @click="pick($event)" role="group" aria-label="انتخاب محل مراجعه روی نقشه">
                                <div class="mapgrid"></div><div class="maptiles" x-ref="tiles"></div><span class="mapmarker" x-ref="marker" hidden></span>
                                <div class="mapcontrols"><button type="button" @click.stop="zoom(1)" aria-label="بزرگ‌نمایی نقشه">+</button><button type="button" @click.stop="zoom(-1)" aria-label="کوچک‌نمایی نقشه">−</button><button type="button" @click.stop="pan(0,-110)" aria-label="حرکت نقشه به شمال">↑</button><button type="button" @click.stop="pan(0,110)" aria-label="حرکت نقشه به جنوب">↓</button><button type="button" @click.stop="pan(110,0)" aria-label="حرکت نقشه به شرق">→</button><button type="button" @click.stop="pan(-110,0)" aria-label="حرکت نقشه به غرب">←</button></div>
                                <span class="attribution">© <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener" @click.stop>OpenStreetMap</a></span>
                            </div>
                            <p class="mapnote" x-show="tileError" x-cloak>بخشی از نقشه دریافت نشد؛ اتصال اینترنت را بررسی کنید یا مختصات را دستی وارد کنید.</p>
                            <p class="loccoords" x-show="point" aria-live="polite">نقطه انتخاب شد؛ مختصات را پیش از ادامه بررسی کنید.</p>
                        </div>
                        <div class="iw-coordinate-fields"><label class="field">عرض جغرافیایی<input wire:model.blur="visitLatitude" dir="ltr" inputmode="decimal" maxlength="11" placeholder="35.700100"></label><label class="field">طول جغرافیایی<input wire:model.blur="visitLongitude" dir="ltr" inputmode="decimal" maxlength="12" placeholder="51.405700"></label></div>
                        @error('visitLatitude')<p class="iw-error">{{ $message }}</p>@enderror @error('visitLongitude')<p class="iw-error">{{ $message }}</p>@enderror
                        <p class="mapnote">این محل فقط در فاکتور ذخیره می‌شود؛ نشانی پرونده مشتری تغییر نمی‌کند.</p>
                    @endif
                </div>
                <div class="start-actions"><span class="muted">فاکتور تا تأیید نهایی ثبت نمی‌شود.</span><button type="button" class="primary" wire:click="goToStep(2)">انتخاب کالاها ←</button></div>
            </section>
        @elseif($step === 2)
            <div class="contextbar"><div><strong>{{ $selectedCustomer?->name ?? 'مشتری گذری' }}</strong><span>{{ $warehouses->firstWhere('id', (int) $warehouseId)?->name }} @if($visitEnabled) · {{ $visitName ?: 'محل مراجعه انتخاب‌شده' }} @endif</span></div><button wire:click="goToStep(1)" type="button">ویرایش مشتری و محل</button></div>
            <div class="layout"><section class="panel"><div class="panelhead"><h2>انتخاب کالا</h2><span class="product-result">{{ number_format($cards->total()) }} کالا</span></div>
                <div class="catalogtools"><input class="search" type="search" wire:model.live.debounce.250ms="search" wire:keydown.enter.prevent="addFirstMatch($event.target.value)" placeholder="نام، کد یا بارکد کالا…" maxlength="160" aria-label="جست‌وجوی کالا"><select wire:model.live="sort" aria-label="ترتیب کالاها"><option value="default">نام کالا</option><option value="low">ارزان‌ترین</option><option value="high">گران‌ترین</option></select></div>
                <div class="catalogtools iw-category"><label class="iw-category-label">دسته کالا<select wire:model.live="category"><option value="">همه دسته‌ها</option>@foreach($categories as $name)<option value="{{ $name }}">{{ $name }}</option>@endforeach</select></label><label><input type="checkbox" wire:model.live="onlyAvailable"> فقط کالاهای موجود</label></div>
                <p class="iw-loading" wire:loading.delay wire:target="search,category,sort,onlyAvailable,gotoPage">در حال دریافت کالاها…</p>
                <div class="products" wire:loading.class="iw-fetching" wire:target="search,category,sort,onlyAvailable,gotoPage">
                    @forelse($cards as $product)
                        @php($siblings = $product->group ? $product->group->variants : collect([$product]))
                        @php($available = $siblings->sum(fn ($p) => $stock[$p->id] ?? 0))
                        @php($title = $product->group?->name ?? $product->name)
                        <article class="product" wire:key="invoice-product-{{ $product->id }}">
                            <button type="button" class="picture" id="invoice-product-{{ $product->id }}" wire:click="openProduct({{ $product->id }})" aria-label="جزئیات {{ $title }}"><x-product-visual :product="$product" /><span class="catlabel">{{ $product->category ?: 'بدون دسته' }}</span></button>
                            <div class="productbody"><h3 class="productname">{{ $title }}</h3><div class="stock {{ !$available ? 'out' : ($available <= 5 ? 'low' : '') }}"><span>{{ $available ? number_format($available).' عدد قابل فروش' : 'ناموجود در این انبار' }}</span></div><span class="variantcount">{{ $siblings->count() > 1 ? $siblings->count().' تنوع قابل انتخاب' : 'مدل تکی · افزودن مستقیم' }}</span><div class="price">@if($siblings->count()>1)<span class="fromprice">از</span>@endif {{ number_format($product->lowest_price) }} <small>تومان</small></div><div class="productactions"><button type="button" class="add" wire:click="pickProduct({{ $product->id }})" wire:loading.attr="disabled" wire:target="pickProduct,addSelectedVariant" @disabled(!$available) aria-label="انتخاب {{ $title }}">{{ $siblings->count()>1 ? 'انتخاب تنوع ＋' : 'افزودن سریع ＋' }}</button><button type="button" class="info" wire:click="openProduct({{ $product->id }})" aria-label="اطلاعات {{ $title }}">ⓘ</button></div></div>
                        </article>
                    @empty<div class="empty">کالایی مطابق جست‌وجو و فیلترها پیدا نشد.</div>@endforelse
                </div><div class="iw-pagination">{{ $cards->links() }}</div>
            </section>
            @include('sales::livewire.invoice-cart')
            </div>
            <div class="mobile-dock"><div><small>{{ count($items) }} نوع کالا در سبد</small><strong>{{ ($total === null ? '—' : number_format($total)) }} تومان</strong></div><button type="button" wire:click="goToStep(3)" @disabled(!$items)>بررسی فاکتور ←</button></div>
        @else
            <div class="stage-heading"><h2>بررسی نهایی فاکتور</h2><button type="button" wire:click="goToStep(2)">← ویرایش کالاها</button></div>
            <div class="checkout-layout"><section class="panel checkout-main"><h2>مشتری: {{ $selectedCustomer?->name ?? 'مشتری گذری' }}</h2><div class="place-preview">انبار: {{ $warehouses->firstWhere('id', (int) $warehouseId)?->name }} @if($visitEnabled)<br>محل مراجعه: {{ $visitName }} · {{ $visitAddress }} <bdi>{{ $visitLatitude }}, {{ $visitLongitude }}</bdi>@endif</div>
                <div class="checkout-header"><span>کالا و تنوع</span><span>تعداد</span><span class="checkout-unit">فی — تومان</span><span>جمع — تومان</span></div>
                @foreach($items as $index => $item) @php($product = $cartProducts->get($item['product_id'])) @php($quantity = \Modules\Core\Support\WorkspaceAccess::digits((string) $item['quantity']))
                    <article class="checkout-row"><div class="checkout-item">@if($product)<x-product-visual :product="$product" />@endif<div><strong>{{ $product?->name ?? 'کالا دیگر قابل فروش نیست' }}</strong>@if($product)<small>{{ collect([$product->color, $product->size])->filter()->join(' · ') }} · {{ $product->sku }}</small>@endif</div></div><span>{{ $quantity }}</span><span class="checkout-unit">{{ number_format($quotedPrices[$item['product_id']] ?? 0) }}</span><b>{{ ($lineTotals[$index] ?? null) !== null ? number_format($lineTotals[$index]) : '—' }}</b></article>
                @endforeach
            </section><form wire:submit="completeSale" class="panel checkoutbox"><h2>توضیحات و پرداخت</h2><div class="total"><span>مبلغ فاکتور — تومان</span><b>{{ ($total === null ? '—' : number_format($total)) }}</b></div>
                <label>شرایط پرداخت<select wire:model="paymentTerms"><option value="cash">تسویه کامل</option><option disabled>اعتباری — هنوز فعال نیست</option><option disabled>پرداخت مرحله‌ای — هنوز فعال نیست</option></select></label>@error('paymentTerms')<p class="iw-error">{{ $message }}</p>@enderror
                <label>روش دریافت وجه<select wire:model="paymentMethod"><option value="cash">نقدی</option><option value="card">کارت‌خوان — ثبت دستی</option></select></label>@error('paymentMethod')<p class="iw-error">{{ $message }}</p>@enderror
                <label>توضیحات فاکتور<textarea wire:model="invoiceNote" maxlength="2000" rows="3" placeholder="توضیحات توافق یا نحوه تحویل…"></textarea></label>@error('invoiceNote')<p class="iw-error">{{ $message }}</p>@enderror
                <p class="termsnote">این ثبت، انتقال وجه انجام نمی‌دهد. فروش قطعی و خروج کالا از انبار هم‌زمان ثبت می‌شوند؛ فقط پس از دریافت کامل وجه تأیید کنید.</p>
                <label class="iw-confirm"><input type="checkbox" wire:model="paymentConfirmed"> دریافت کامل {{ ($total === null ? '—' : number_format($total)) }} تومان و اقلام فاکتور را تأیید می‌کنم.</label>@error('paymentConfirmed')<p class="iw-error">{{ $message }}</p>@enderror
                @error('items')<p class="iw-error">{{ $message }}</p><button type="button" wire:click="refreshPrices">به‌روزرسانی قیمت‌ها</button>@enderror
                <button class="primary full" wire:loading.attr="disabled" wire:target="completeSale,refreshPrices"><span wire:loading.remove wire:target="completeSale">ثبت قطعی فاکتور</span><span wire:loading wire:target="completeSale">در حال ثبت…</span></button>
            </form></div>
        @endif
        <p class="demofoot">مبالغ به تومان هستند. پیش‌نویس این صفحه هنوز ذخیره دائمی ندارد؛ با ترک یا بازخوانی صفحه از بین می‌رود.</p>
    </div>
    @if($detailProductId && $variant)
        <div wire:key="invoice-drawer-{{ $detailProductId }}" x-data x-init="$nextTick(() => $refs.drawer.showModal())">
            <dialog x-ref="drawer" class="product-drawer" aria-label="انتخاب کالا و تنوع" @close="$wire.closeProduct()" @invoice-product-closed.window="$refs.drawer.close()">
                <header><h2>انتخاب کالا و تنوع</h2><button type="button" @click="$refs.drawer.close()" aria-label="بستن جزئیات کالا">×</button></header>
                <div class="modalbody"><div class="productdetail"><div class="drawer-visual"><x-product-visual :product="$variant" /><div><span class="detailcat">{{ $variant->category }}</span><h2>{{ $variant->group?->name ?? $variant->name }}</h2></div></div><div><p class="desc">{{ $variant->description ?: $variant->group?->description ?: 'توضیح تکمیلی ثبت نشده است.' }}</p><strong>تنوع موردنظر را انتخاب کنید</strong><div class="variant-list">@foreach($variants as $choice)<button type="button" class="variant {{ $variantId === $choice->id ? 'selected' : '' }}" wire:click="chooseVariant({{ $choice->id }})" aria-pressed="{{ $variantId === $choice->id ? 'true' : 'false' }}"><span>{{ collect([$choice->color, $choice->size])->filter()->join(' · ') ?: $choice->name }}@if($choice->options)<small>@foreach($choice->options as $key => $value){{ $key }}: {{ $value }} @endforeach</small>@endif<small>{{ $choice->sku }}</small></span><span>{{ number_format($choice->price_toman) }} تومان<small>{{ number_format($stock[$choice->id] ?? 0) }} عدد قابل فروش</small></span></button>@endforeach</div>
                    <div class="stockstats"><div class="free"><small>موجودی قابل فروش این انبار</small><b>{{ number_format($stock[$variant->id] ?? 0) }}</b></div></div><p class="variant-help">رزرو موجودی هنوز فعال نیست؛ موجودی هنگام ثبت فاکتور دوباره کنترل می‌شود.</p><div class="variant-price"><span>قیمت این تنوع</span><b>{{ number_format($variant->price_toman) }} <small>تومان</small></b></div>@error('items')<p class="iw-error">{{ $message }}</p>@enderror<button type="button" class="teal full" wire:click="addSelectedVariant" wire:loading.attr="disabled" wire:target="addSelectedVariant,chooseVariant" @disabled(($stock[$variant->id] ?? 0) < 1)>افزودن تنوع به سبد ＋</button>
                </div></div></div>
            </dialog>
        </div>
    @endif
</div>
