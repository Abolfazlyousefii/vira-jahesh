@php
    $purchase = $kind === 'purchase';
    $transfer = in_array($kind, \Modules\Inventory\Models\WarehouseDocument::TRANSFERS, true);
    $tracksFree = in_array($kind, \Modules\Inventory\Models\WarehouseDocument::STOCK_OUT, true);
    $archiveKind = $returnArchive ?: ($returnPurchases || ($purchase && !$returnFilters) ? 'purchase' : '');
    $archive = \Modules\Inventory\Actions\WarehouseDocumentDirectory::archiveUrl($archiveKind, $returnFilters ?: ['kind' => $kind]).$returnAnchor;
    $validCentral = $central && $warehouseId === (string) $central->id;
    $moneyFields = ['discountToman'=>['تخفیف کل','discount_toman'], 'shippingToman'=>['کرایه حمل','shipping_toman'], 'taxToman'=>['مالیات','tax_toman']];
@endphp
<div @class(['wd-workspace', 'wd-purchase-editor'=>$purchase]) x-data="commerceDialog" @warehouse-picker.window="$nextTick(() => open($refs.picker, opener))" @warehouse-review.window="$nextTick(() => open($refs.review, opener))" @warehouse-paste-close.window="$refs.paste.close()">

    <header class="wd-heading"><div><h1>{{ $documentId ? 'ویرایش پیش‌نویس حواله' : ($purchase ? 'ثبت خرید کالا' : 'ثبت '.$types[$kind]) }}</h1><p>{{ $purchase ? 'دریافت کالا از تأمین‌کننده در انبار مرکزی' : 'مسیر و کالاها را برای ثبت حواله تکمیل کنید.' }}</p></div><a class="wd-btn" href="{{ $archive }}" @click="if ($wire.lines.length && !confirm('تغییرات ذخیره‌نشده باقی می‌ماند. از صفحه خارج می‌شوید؟')) $event.preventDefault()"><i data-lucide="arrow-right"></i>بازگشت به آرشیو</a></header>
    @if($errors->any())<div class="wd-error-box" role="alert">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
    <div class="wd-editor-grid"><div class="wd-editor-main">
        <section class="wd-panel wd-section">
            <h2><span class="wd-step">۱</span>{{ $purchase ? 'تأمین‌کننده و مقصد دریافت' : 'مشخصات و مسیر حواله' }}</h2>
            <div class="wd-fields">
                @unless($purchase)
                    <label class="wd-field">نوع حواله<select wire:model.live="kind" aria-label="نوع حواله">@foreach($types as $key=>$name)@if($key !== 'showroom' || $kind === 'showroom')<option value="{{ $key }}">{{ $name }}</option>@endif@endforeach</select></label>
                    <label class="wd-field">تاریخ ثبت<input value="{{ \Morilog\Jalali\Jalalian::fromCarbon(now('Asia/Tehran'))->format('Y/m/d') }}" readonly aria-label="تاریخ ثبت"></label>
                    <label class="wd-field">{{ $kind === 'receipt' ? 'انبار دریافت' : 'انبار مبدأ' }} <span aria-hidden="true">*</span><select wire:model.live="warehouseId" aria-label="{{ $kind === 'receipt' ? 'انبار دریافت' : 'انبار مبدأ' }}"><option value="">انتخاب انبار</option>@foreach($warehouses as $w)<option value="{{ $w->id }}">{{ $w->name }}</option>@endforeach</select></label>
                    @if($transfer)<label class="wd-field">انبار مقصد <span aria-hidden="true">*</span><select wire:model.live="targetWarehouseId" aria-label="انبار مقصد"><option value="">انتخاب مقصد</option>@foreach($warehouses as $w)<option value="{{ $w->id }}">{{ $w->name }}</option>@endforeach</select></label>@endif
                @else
                    @include('inventory::partials.purchase-supplier-picker')
                    <div class="wd-field"><span class="wd-field-label">انبار دریافت خرید</span>
                        <div class="wd-receipt-destination"><i data-lucide="warehouse" aria-hidden="true"></i><strong>{{ $central?->name ?? 'تعیین نشده' }}</strong>
                            @if($central)<span class="wd-pill green">مرکزی</span>@endif
                        </div>
                        @if(!$central)
                            <p class="wd-error" role="status">برای ثبت خرید، انبار مرکزی را در تنظیمات انبار تعیین کنید.</p>
                            @can('settings.manage')<a class="wd-party-link" href="{{ route('panel.warehouse-settings') }}">تنظیمات انبار</a>@endcan
                        @elseif(!$validCentral)
                            <p class="wd-error" role="status">مقصد این پیش‌نویس با انبار مرکزی فعلی فرق دارد.</p>
                            <button type="button" class="wd-btn" wire:click="useCentralWarehouse">اعمال انبار مرکزی فعلی</button>
                        @endif
                    </div>
                @endunless
            </div>
        </section>
        <section class="wd-panel wd-editor-items"><div class="wd-panel-head"><h2><span class="wd-step">۲</span>{{ $purchase ? 'اقلام خرید' : 'اقلام حواله' }} <small>{{ count($lines) }} ردیف</small></h2><button class="wd-btn wd-teal" type="button" @click.capture="opener=$event.currentTarget" wire:click="openPicker" wire:loading.attr="disabled"><i data-lucide="plus"></i>انتخاب کالا</button></div>
        @if(count($lines))<div class="wd-table-wrap"><table class="wd-table"><thead><tr><th>کالا / تنوع</th><th>{{ $tracksFree ? 'آزاد مبدأ' : 'واحد' }}</th><th>{{ $purchase ? 'مقدار دریافت' : 'مقدار حواله' }}</th>@if($kind==='purchase')<th>بهای واحد / تومان</th><th>جمع ردیف / تومان</th>@endif<th></th></tr></thead><tbody>
        @foreach($lines as $index=>$line)
            @php
                $p = $products->get($line['product_id']);
                $image = $p?->imageUrl();
            @endphp
            <tr wire:key="line-{{ $line['product_id'] }}-{{ $index }}"><td><div class="wd-product">@if($image)<img src="{{ $image }}" alt="" width="44" height="44">@else<span class="wd-image"><i data-lucide="package"></i></span>@endif<div><b>{{ $p?->name ?: 'کالای حذف‌شده' }}</b><small><bdi>{{ $p?->sku }}</bdi> · {{ implode(' · ',array_filter([$p?->color,$p?->size])) }}</small></div></div><input class="wd-line-note" wire:model="lines.{{ $index }}.note" aria-label="توضیح ردیف {{ $index+1 }}" placeholder="توضیح ردیف · اختیاری" maxlength="255"></td><td><span class="wd-free">{{ $tracksFree ? ($free[$line['product_id']] ?? 0) : '' }}</span><small>{{ $p?->unit ?: 'عدد' }}</small></td><td><x-workspace.quantity :model="'lines.'.$index.'.quantity'" :value="$line['quantity']" :label="'مقدار '.($p?->sku ?: $index+1)" :max="$tracksFree ? max(1,$free[$line['product_id']] ?? 0) : 1000000" /></td>@if($kind==='purchase')<td><input class="wd-cost" inputmode="numeric" wire:model.live.debounce.300ms="lines.{{ $index }}.unit_cost_toman" aria-label="بهای واحد {{ $p?->sku }}" placeholder="تومان"></td>
                <td data-field="line-total">{{ ($lineTotal = \Modules\Inventory\Support\PurchaseAmounts::subtotal([$purchaseLines[$index]])) === null ? '—' : number_format($lineTotal) }}</td>@endif<td><button class="wd-btn wd-delete" type="button" wire:click="removeProduct({{ $line['product_id'] }})" aria-label="حذف {{ $p?->name }}"><i data-lucide="trash-2"></i></button></td></tr>
        @endforeach
        </tbody></table></div>@else<div class="wd-empty"><i data-lucide="package-search"></i><h3>اولین کالا را انتخاب کنید</h3><p>محصول، تنوع و موجودی آزاد را یکجا ببینید.</p><button class="wd-btn wd-teal" @click.capture="opener=$event.currentTarget" wire:click="openPicker" type="button">انتخاب از کالاهای انبار</button></div>@endif
        <div class="wd-item-footer"><button type="button" class="wd-btn" @click="open($refs.paste)"><i data-lucide="clipboard-paste" aria-hidden="true"></i>ورود از اکسل</button><button type="button" class="wd-btn" @click.capture="opener=$event.currentTarget" wire:click="openPicker">افزودن کالای دیگر</button></div></section>
        @if($purchase)
            <section class="wd-panel wd-section wd-receipt-adjustments">
                <h2><span class="wd-step">۳</span>مبالغ رسید <small>تومان</small></h2>
                <div class="wd-adjustment-fields">
                    @foreach($moneyFields as $property => [$label,$field])
                        <label class="wd-field"><span>{{ $label }}</span><input type="text" dir="ltr" inputmode="numeric" wire:model.live.debounce.300ms="{{ $property }}" placeholder="۰" maxlength="24">
                            @error($field)<small class="wd-error" role="alert">{{ $message }}</small>@enderror
                            @error($property)<small class="wd-error" role="alert">{{ $message }}</small>@enderror
                        </label>
                    @endforeach
                </div>
            </section>
        @endif
        <section class="wd-panel wd-section"><h2><span class="wd-step">{{ $purchase ? '۴' : '۳' }}</span>توضیحات و ارجاع</h2><div class="wd-field"><label>علت و توضیحات حواله *</label><textarea wire:model="reason" aria-label="علت حواله" maxlength="255" placeholder="{{ $purchase ? 'مثلاً خرید دوره‌ای کالا' : 'مثلاً تکمیل موجودی شعبه…' }}"></textarea></div><div class="wd-field"><label>{{ $purchase ? 'شماره فاکتور تأمین‌کننده' : 'شماره مرجع' }} · اختیاری</label><input wire:model="reference" aria-label="{{ $purchase ? 'شماره فاکتور تأمین‌کننده' : 'شماره مرجع' }}" maxlength="100"></div></section>
    </div><aside class="wd-panel wd-checkout"><header><small>{{ $purchase ? 'خلاصه خرید' : 'خلاصه حواله' }}</small><h2>{{ $types[$kind] }}</h2><span class="wd-pill amber">پیش‌نویس · هنوز نهایی نشده</span></header><div class="wd-checkout-body"><div class="wd-checkout-route"><p><small>{{ $tracksFree ? 'مبدأ' : 'دریافت در' }}</small><b>{{ $warehouses->firstWhere('id',(int)$warehouseId)?->name ?: 'انتخاب نشده' }}</b></p>@if($transfer)<p><small>مقصد</small><b>{{ $warehouses->firstWhere('id',(int)$targetWarehouseId)?->name ?: 'انتخاب نشده' }}</b></p>@endif</div><p><span>ردیف کالا</span><strong>{{ count($lines) }}</strong></p><div class="wd-unit-totals"><small>مقدار به تفکیک واحد</small>@forelse($totals as $unit=>$n)<b>{{ number_format($n) }} {{ $unit }}</b>@empty<span>بدون کالا</span>@endforelse</div>@if($purchase)@include('inventory::partials.purchase-amounts',['amounts'=>$purchaseTotals])@endif<button type="button" class="wd-btn wd-primary" @disabled($purchase && !$validCentral) @click.capture="opener=$event.currentTarget" wire:click="review" wire:loading.attr="disabled"><i data-lucide="check"></i>بررسی و ثبت نهایی</button><button type="button" class="wd-btn" @disabled($purchase && !$validCentral) wire:click="save(false)" wire:loading.attr="disabled">ذخیره پیش‌نویس</button><small class="wd-note">{{ $purchase ? 'موجودی با ثبت نهایی رسید در انبار مرکزی افزایش پیدا می‌کند.' : 'پیش‌نویس موجودی را تغییر نمی‌دهد. مقدار آزاد هنگام ثبت نهایی دوباره کنترل می‌شود.' }}</small></div></aside></div>
    <dialog class="wd-dialog wd-picker" x-ref="picker" wire:ignore.self data-commerce-dialog @close="restore()" aria-labelledby="picker-title"><header><div><h2 id="picker-title">افزودن کالا به حواله</h2><small>انتخاب سریع کالا و تنوع · {{ $warehouses->firstWhere('id',(int)$warehouseId)?->name }}</small></div><button type="button" class="wd-btn" @click="$refs.picker.close()" aria-label="بستن انتخاب کالا">×</button></header>
        <div class="wd-picker-tools"><label class="wd-search"><i data-lucide="search"></i><input autofocus wire:model.live.debounce.250ms="pickerSearch" aria-label="جست‌وجوی کالا و تنوع" placeholder="نام، کد، بارکد یا مشخصات تنوع…" @keydown.enter.prevent="const buttons=$refs.picker.querySelectorAll('[data-add-product]:not(:disabled)'); if(buttons.length===1) buttons[0].click(); else buttons[0]?.focus()" @keydown.arrow-down.prevent="$refs.picker.querySelector('[data-add-product]:not(:disabled)')?.focus()"></label><small>مثلاً «چراغ مشکی» یا کد تنوع · Enter برای افزودن نتیجه یکتا</small><div class="wd-picker-flags">@if($tracksFree)<label><input type="checkbox" wire:model.live="stockOnly">فقط کالاهای موجود</label>@endif<label><input type="checkbox" wire:model.live="selectedOnly">انتخاب‌شده‌ها</label><span>{{ $optionCount }} نتیجه</span><span wire:loading wire:target="pickerSearch">در حال جست‌وجو…</span></div>@error('quantity')<p class="wd-error" role="alert">{{ $message }}</p>@enderror</div>
        <div class="wd-picker-results">
        @forelse($options->groupBy(fn($p)=>$p->group_id?'g-'.$p->group_id:'p-'.$p->id) as $family)
            <section class="wd-picker-group"><header><div class="wd-product">@if($image=$family->first()->imageUrl())<img src="{{ $image }}" alt="" width="36" height="36">@else<span class="wd-image"><i data-lucide="package"></i></span>@endif<div><h3>{{ $family->first()->group?->name ?: $family->first()->name }}</h3><small>{{ $family->count() }} تنوع نمایش‌داده‌شده</small></div></div></header>
            @foreach($family as $p)
                @php
                    $selectedIndex = collect($lines)->search(fn($l)=>(int)$l['product_id']===$p->id);
                    $selected = $selectedIndex !== false;
                    $value = $selected ? $lines[$selectedIndex]['quantity'] : ($pickQuantities[$p->id] ?? '1');
                    $model = $selected ? 'lines.'.$selectedIndex.'.quantity' : 'pickQuantities.'.$p->id;
                    $available = $free[$p->id] ?? 0;
                @endphp
                <div @class(['wd-picker-row','wd-picked'=>$selected]) wire:key="pick-{{ $p->id }}-{{ $selected?'line-'.$selectedIndex:'new' }}"><div class="wd-pick-name"><b>{{ implode(' · ',array_filter([$p->color,$p->size])) ?: $p->name }}</b><small><bdi>{{ $p->sku }}</bdi></small>@if($p->description)<details><summary>توضیحات</summary><p>{{ $p->description }}</p></details>@endif</div><div class="wd-pick-stock"><small>{{ $tracksFree ? 'آزاد مبدأ' : 'واحد کالا' }}</small><b class="wd-free">{{ $tracksFree ? $available : '' }} {{ $p->unit ?: 'عدد' }}</b></div><div class="wd-pick-qty"><x-workspace.quantity :model="$model" :value="$value" :label="'مقدار '.$p->sku" :max="$tracksFree ? max(1,$available) : 1000000" :disabled="$tracksFree && $available<1" /><small>{{ $p->unit ?: 'عدد' }}</small></div><button type="button" @class(['wd-btn','wd-primary'=>!$selected,'wd-teal'=>$selected]) wire:click="addProduct({{ $p->id }})" data-add-product wire:loading.attr="disabled" @disabled($selected||($tracksFree&&$available<1)) aria-label="افزودن {{ $p->name }}">{{ $selected?'✓ در حواله':($tracksFree&&$available<1?'ناموجود':'+ افزودن') }}</button></div>
            @endforeach</section>
        @empty<div class="wd-empty"><i data-lucide="search-x"></i><h3>کالایی پیدا نشد</h3><p>نام کوتاه‌تر یا کد را امتحان کنید؛ فیلتر موجودی را می‌توانید بردارید.</p></div>@endforelse
        @if($options->count()<$optionCount)<div class="wd-more"><button type="button" class="wd-btn" wire:click="moreProducts">نمایش کالاهای بیشتر</button></div>@endif
        </div><footer><div><b>{{ count($lines) }} ردیف انتخاب شده</b><small>@foreach($totals as $unit=>$n){{ number_format($n) }} {{ $unit }} @unless($loop->last) + @endunless @endforeach</small></div><button type="button" class="wd-btn wd-primary" @click="$refs.picker.close()">بازگشت به حواله <i data-lucide="check"></i></button></footer>
    </dialog>
    <dialog class="wd-dialog" x-ref="paste" wire:ignore.self data-commerce-dialog @close="restore()" aria-labelledby="warehouse-paste-title">
        <header><h2 id="warehouse-paste-title">ورود اقلام از اکسل</h2><button class="wd-btn" type="button" @click="$refs.paste.close()" aria-label="بستن ورود از اکسل">×</button></header>
        <form wire:submit="applyPastedRows">
            <div class="wd-dialog-body">
                <label class="wd-field">دو ستون SKU و تعداد را بدون سربرگ جای‌گذاری کنید.<textarea autofocus wire:model="pasteRows" dir="ltr" rows="7" maxlength="8192"></textarea></label>
                <small>برای SKU موجود در حواله، مقدار جایگزین می‌شود.</small>
                @foreach($errors->all() as $error)<p class="wd-error" role="alert">{{ $error }}</p>@endforeach
            </div>
            <footer><button class="wd-btn wd-primary" type="submit" wire:loading.attr="disabled">اعمال اقلام</button></footer>
        </form>
    </dialog>
    <dialog class="wd-dialog" x-ref="review" wire:ignore.self data-commerce-dialog @close="restore()" aria-labelledby="review-title"><header><h2 id="review-title">{{ $purchase ? 'بررسی نهایی خرید' : 'بررسی نهایی حواله' }}</h2><button type="button" class="wd-btn" @click="$refs.review.close()" aria-label="بستن بررسی نهایی">×</button></header><div class="wd-dialog-body">
        @if($purchase)
            <p><strong>تأمین‌کننده</strong> {{ $selectedSupplier?->name }}</p>
            @if($reference)<p><strong>مرجع</strong> <bdi>{{ $reference }}</bdi></p>@endif
            @if($duplicateReference)<p class="wd-reference-warning" role="status">این شماره فاکتور برای همین تأمین‌کننده در یک رسید نهایی دیگر ثبت شده است. اگر این دریافت جداگانه است می‌توانید ادامه دهید.</p>@endif
        @endif
        <p>{{ $types[$kind] }} · {{ $warehouses->firstWhere('id',(int)$warehouseId)?->name }} @if($transfer) ← {{ $warehouses->firstWhere('id',(int)$targetWarehouseId)?->name }}@endif</p><p>{{ count($lines) }} ردیف · @foreach($totals as $unit=>$n){{ number_format($n) }} {{ $unit }} @endforeach</p><div class="wd-review-lines"><table class="wd-table"><thead><tr><th>کالا / تنوع</th><th>مقدار</th>@if($kind==='purchase')<th>بهای واحد / تومان</th>@endif</tr></thead><tbody>@foreach($lines as $l)@php($rp=$products->get($l['product_id']))<tr><td>{{ $rp?->name }}<small><bdi>{{ $rp?->sku }}</bdi> · {{ $l['note'] }}</small></td><td>{{ $l['quantity'] }} {{ $rp?->unit ?: 'عدد' }}</td>@if($kind==='purchase')<td>{{ ($l['unit_cost_toman'] ?? '') !== '' ? $l['unit_cost_toman'] : 'وارد نشده' }}</td>@endif</tr>@endforeach</tbody></table></div>@if($purchase)@include('inventory::partials.purchase-amounts',['amounts'=>$purchaseTotals])@endif<p>{{ $reason }}</p><p class="wd-note">با ثبت نهایی، موجودی کالاها تغییر می‌کند. سند نهایی قابل ویرایش نیست؛ اصلاح آن به سند مرتبط نیاز دارد.</p>@foreach($errors->all() as $error)<p class="wd-error" role="alert">{{ $error }}</p>@endforeach</div><footer><button type="button" class="wd-btn" @click="$refs.review.close()">بازگشت و ویرایش</button><button type="button" class="wd-btn wd-primary" wire:click="save(true)" wire:loading.attr="disabled">{{ $purchase ? 'ثبت نهایی و ورود به انبار' : 'ثبت نهایی حواله' }}</button></footer></dialog>
</div>
