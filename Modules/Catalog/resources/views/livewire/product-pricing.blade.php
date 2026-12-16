<div class="vd-split">
    <div><h2>قیمت‌گذاری تنوع‌ها</h2><p>{{ count($variants) }} قلم · <span x-text="unpricedCount($wire.variants)">{{ $unpriced }}</span> بدون قیمت</p></div>
    <button class="vd-btn" type="button" @click="go('variants')" @if(!$matrix && $features['matrix'] && $possible) wire:click="prepareMatrix" @endif><i data-lucide="layers-2"></i>انتخاب ترکیب‌ها</button>
</div>
@if(count($variants) && !$matrix)
    <div class="vd-bulk" @keydown.enter.prevent>
        <label>جست‌وجو در تنوع‌ها<input type="search" wire:model.live.debounce.300ms="variantSearch" placeholder="ویژگی، نام یا کد…"></label>
        <label class="vd-check"><input type="checkbox" wire:model.live="onlyUnpriced">فقط بدون قیمت</label>
        <label>قیمت گروهی <small>تومان</small><input dir="ltr" wire:model="bulkPrice" inputmode="numeric" placeholder="مبلغ" @keydown.enter.prevent="$refs.applyPrices.click()"></label>
        <button type="button" class="vd-btn teal" wire:key="prices-{{ (int)$onlyUnpriced }}-{{ count($selectedVariants) }}"
                x-ref="applyPrices" @click="dirty=true" wire:click="{{ $selectedVariants ? 'applyVariantBulk' : 'applyMatchingPrices' }}"
                @if($selectedVariants) wire:confirm="تغییرات فقط روی ردیف‌های انتخاب‌شده، حتی خارج از جست‌وجوی فعلی، اعمال شود؟"
                @elseif(!$onlyUnpriced) wire:confirm="قیمت تمام اقلام مطابق جست‌وجو در همهٔ صفحه‌ها جایگزین شود؟" @endif
                wire:loading.attr="disabled" @disabled(!$matchingCount && !$selectedVariants)>
            اعمال بر {{ count($selectedVariants) ?: $matchingCount }} قلم
        </button>
    </div>
    @error('bulkPrice')<p class="cp-error" role="alert">{{ $message }}</p>@enderror
    <details class="vd-extra vc-price-tools" wire:ignore.self>
        <summary>انتخاب ردیف و تغییر گروهی حداقل موجودی یا فروش @if($selectedVariants) · {{ count($selectedVariants) }} انتخاب شده @endif</summary>
        <div class="vd-actions">
            <button type="button" class="vd-link" wire:click="selectMatchingVariants">انتخاب مطابق‌ها</button>
            @if($selectedVariants)<button type="button" class="vd-link" wire:click="$set('selectedVariants',[])">لغو انتخاب ({{ count($selectedVariants) }})</button>@endif
        </div>
        @if($selectedVariants)
            <div class="vd-fields">
                <label>حداقل موجودی<input wire:model="bulkMinimum" inputmode="numeric" placeholder="بدون تغییر"></label>
                <label>فروش<select wire:model="bulkActive"><option value="">بدون تغییر</option><option value="yes">فعال</option><option value="no">متوقف</option></select></label>
            </div>
        @endif
    </details>
    @if($selectedVariants)
        <p class="vc-selection-note">تغییرات گروهی روی {{ count($selectedVariants) }} قلم انتخاب‌شده اعمال می‌شود.
            <button class="vd-link" type="button" wire:click="$set('selectedVariants',[])">لغو انتخاب</button>
        </p>
    @endif
    @if($pageRows)
        <div class="vd-lines vc-price-lines" @keydown.enter.prevent="nextVariantInput($event)">
            <div class="vd-price-row"><span>تنوع</span><span>قیمت فروش (تومان)</span><span>فروش</span></div>
            @foreach($pageRows as $i=>$v)
                @php($label=implode(' / ',array_values($v['options']??array_filter([$v['color']??'',$v['size']??'']))))
                <div wire:key="variant-{{ $v['id']??'new-'.$i }}-{{ md5($label) }}" class="vc-price-item" x-data="{expanded:@js($errors->has('variants.'.$i.'.*'))}">
                    <div class="vd-price-row">
                        <div class="vc-variant-name">
                            <input type="checkbox" class="vc-line-check" value="{{ $i }}" wire:model.live="selectedVariants" aria-label="انتخاب تنوع {{ $i+1 }}">
                            <button type="button" @click="expanded=!expanded" :aria-expanded="expanded" aria-controls="vc-options-{{ $i }}" title="شناسه‌ها و حداقل موجودی">
                                <bdi data-number-format="latin">{{ $label }}</bdi><i data-lucide="chevron-down"></i>
                                @if($v['sku'])<small data-number-format="latin">{{ $v['sku'] }}</small>@endif
                            </button>
                        </div>
                        <input type="text" inputmode="numeric" dir="ltr" placeholder="بدون قیمت" wire:model="variants.{{ $i }}.price_toman" aria-label="قیمت تنوع {{ $i+1 }}">
                        <input type="checkbox" wire:model="variants.{{ $i }}.is_active" aria-label="فروش تنوع {{ $i+1 }}">
                    </div>
                    <div class="vd-fields vc-variant-extra" id="vc-options-{{ $i }}" x-show="expanded" x-cloak>
                        <label>حداقل موجودی<input inputmode="numeric" wire:model="variants.{{ $i }}.minimum_stock" aria-label="حداقل موجودی تنوع {{ $i+1 }}"></label>
                        <label>پارت‌نامبر سازنده<input wire:model="variants.{{ $i }}.mpn" dir="ltr" placeholder="MPN"></label>
                        <label>بارکد داخلی<input wire:model="variants.{{ $i }}.barcode" inputmode="numeric" dir="ltr" placeholder="تخصیص هنگام ثبت"></label>
                        <label>شناسهٔ بیرونی<input wire:model="variants.{{ $i }}.gtin" inputmode="numeric" dir="ltr" placeholder="GTIN"></label>
                        @if($features['compatibility'])<label>نام‌های سازگار<input wire:model="variants.{{ $i }}.aliases"></label>@endif
                        @if(!isset($v['id']))<button type="button" class="vd-link cp-text-danger" wire:click="removeVariant({{ $i }})" wire:confirm="این ترکیب از فهرست ثبت حذف شود؟">حذف ترکیب</button>@endif
                    </div>
                    @foreach($errors->get('variants.'.$i.'.*') as $messages)
                        @foreach($messages as $message)<p class="cp-error">تنوع {{ $i+1 }} · {{ $message }}</p>@endforeach
                    @endforeach
                </div>
            @endforeach
        </div>
    @else
        <p class="vd-empty">تنوعی با این عبارت پیدا نشد.</p>
    @endif
    @if($pages>1)<div class="cd-row cd-between">
<button type="button" class="cp-button" wire:click="$set('variantPage',{{ $variantPage-1 }})" @disabled($variantPage<=1)>قبلی</button>
<span>صفحه {{ $variantPage }} از {{ $pages }}</span>
<button type="button" class="cp-button" wire:click="$set('variantPage',{{ $variantPage+1 }})" @disabled($variantPage>=$pages)>بعدی</button>
    </div>@endif
@else
    <div class="vd-empty"><i data-lucide="layers-2"></i><h3>ابتدا ترکیب‌های کالا را انتخاب کنید.</h3></div>
@endif
