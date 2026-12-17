<form x-data="{tab:'main', pickCount:0, canPrice:false, go(name){this.tab=name;window.scrollTo({top:0,behavior:'instant'})}}"
      @catalog-selection="pickCount=$event.detail.count;canPrice=$event.detail.ready"
      @submit.prevent="saveCatalog($wire,'save')" @input="dirty=true" @change="dirty=true"
      @catalog-saved.window="dirty=false" @catalog-prices-ready.window="dirty=true; go('prices')">
    <header class="vd-head vd-editor-head">
        <div>
            <a class="vd-back" href="{{ $this->listUrl() }}"><i data-lucide="arrow-right"></i>کالاهای انبار</a>
            <div class="vd-heading"><h1 title="{{ $editingId?'ویرایش محصول':'افزودن محصول جدید' }}">{{ $editingId?'ویرایش کالا':'افزودن کالا' }}</h1></div>
        </div>
        <div class="vd-actions">
            @if($matrix)
                <button class="vd-btn primary" type="button" :disabled="!canPrice && tab==='variants'" @click="if(tab==='variants') $dispatch('catalog-apply');else go('variants')">
                    <span x-text="tab!=='variants'?'انتخاب تنوع‌ها':'ادامه به قیمت‌گذاری'+(pickCount?' ('+pickCount.toLocaleString('fa-IR')+')':'')"></span>
                    <i data-lucide="arrow-left"></i>
                </button>
            @elseif($kind==='variants' && !$variants && $features['matrix'])
                <button type="button" class="vd-btn primary" wire:loading.attr="disabled"
                        @click="if(tab==='variants') { if($wire.variantFeatures.length) $wire.prepareMatrix(); } else { go('variants'); if({{ $possible ? 'true':'false' }}) $wire.prepareMatrix() }"
                        :disabled="tab==='variants' && !$wire.variantFeatures.length">
                    <span x-text="tab==='variants'?'انتخاب گزینه‌ها':'انتخاب تنوع‌ها'"></span><i data-lucide="arrow-left"></i>
                </button>
            @else
                <button class="vd-btn primary" type="submit" wire:loading.attr="disabled" :disabled="saving"><i data-lucide="check"></i>{{ $editingId?'ذخیره تغییرات':'ثبت کالا' }}</button>
                @if(!$editingId || ($form['lifecycle']??'active')==='draft')
                    <button class="vd-btn" type="button" @click="saveCatalog($wire,'saveDraft')" wire:loading.attr="disabled" :disabled="saving"><i data-lucide="save"></i>ذخیره پیش‌نویس</button>
                @endif
            @endif
        </div>
    </header>
    @if($errors->any())
        <div class="vd-error" role="alert" tabindex="-1" x-init="$nextTick(()=>$el.focus())" wire:key="catalog-errors-{{ md5(json_encode($errors->all())) }}">
            @foreach(array_unique($errors->all()) as $error)<p>{{ $error }}</p>@endforeach
        </div>
    @endif
    <div class="vd-editor" :class="{'vd-full':tab==='variants'||tab==='prices'}">
        <div class="vd-sheet">
            <div class="vd-tabs">
                <button type="button" :aria-pressed="tab==='main'" @click="go('main')"><i data-lucide="package"></i>اطلاعات اصلی</button>
                @if($kind==='variants')
                    <button type="button" :aria-pressed="tab==='variants'" @click="go('variants')" @if(!$matrix && $features['matrix'] && $possible) wire:click="prepareMatrix" @endif>
                        <i data-lucide="layers-2"></i>تنوع‌ها <span @if($matrix) x-text="pickCount.toLocaleString('fa-IR')" @endif>{{ count($variants) }}</span>
                    </button>
                    <button type="button" :aria-pressed="tab==='prices'" @if($matrix) :disabled="!canPrice" @else @disabled(!$variants) @endif @click="{{ $matrix ? "go('variants'); \$dispatch('catalog-apply')" : "go('prices')" }}"><i data-lucide="receipt-text"></i>قیمت‌گذاری</button>
                @endif
                <button type="button" :aria-pressed="tab==='ids'" @click="go('ids')"><i data-lucide="sliders-horizontal"></i>تکمیلی</button>
            </div>
            <section class="vd-pad" x-show="tab==='main'">
                <div class="vd-fields">
                    <label>نام کالا <em>*</em><input wire:model="form.name" aria-required="true" maxlength="160" placeholder="مثلاً قاب سیلیکونی مات">@error('form.name')<small class="cp-error">{{ $message }}</small>@enderror</label>
                    <label>دستهٔ کالا@if($features['library'] && $library->where('kind','category')->isNotEmpty())
<select wire:model.live="form.category"><option value="">بدون دسته</option>
@if($form['category'] && !$library->where('kind','category')->contains('name',$form['category']))<option value="{{ $form['category'] }}">{{ $form['category'] }}</option>@endif
@foreach($library->where('kind','category')->sortBy(fn($d)=>\Modules\Catalog\Models\CatalogDefinition::pathFor($d,$library)) as $c)<option value="{{ $c->name }}">{{ \Modules\Catalog\Models\CatalogDefinition::pathFor($c,$library) }}</option>@endforeach
</select>
@else<input wire:model.live="form.category" list="product-categories">@endif@error('form.category')<small class="cp-error">{{ $message }}</small>@enderror<datalist id="product-categories">@foreach($categories as $c)<option>{{ $c }}</option>@endforeach</datalist></label>
                    <label>برند <small>اختیاری</small><input wire:model="form.brand" list="product-brands" placeholder="انتخاب یا وارد کردن برند">@error('form.brand')<small class="cp-error">{{ $message }}</small>@enderror<datalist id="product-brands">@foreach(($features['library']?$library->where('kind','brand')->pluck('name'):$brands) as $b)<option>{{ $b }}</option>@endforeach</datalist></label>
                    <label>واحد شمارش<input wire:model="form.unit" maxlength="30" list="product-units"><datalist id="product-units">@foreach($library->where('kind','unit') as $unit)<option>{{ $unit->name }}</option>@endforeach</datalist>@error('form.unit')<small class="cp-error">{{ $message }}</small>@enderror</label>
                </div>
                <h3 class="vd-subtitle">نوع کالا</h3>
                <div class="vd-kinds">
                    @foreach(['simple'=>['package','کالای ساده','یک قلم با یک قیمت'],'variants'=>['layers-2','دارای تنوع','قیمت و موجودی مستقل']] as $type=>[$icon,$title,$hint])
                        <button type="button" aria-pressed="{{ $kind===$type?'true':'false' }}" wire:click="chooseKind('{{ $type }}')" @click="dirty=true" @disabled($editingId || $matrix)>
                            <i data-lucide="{{ $icon }}"></i><span>{{ $title }}<small>{{ $hint }}</small></span><i class="vd-radio"></i>
                        </button>
                    @endforeach
                </div>
                @if($kind==='simple')
                    <div class="vd-fields vd-mainprice" wire:key="simple-price">
                        <label>قیمت فروش <small>تومان</small><input inputmode="numeric" wire:model="form.price_toman" dir="ltr" placeholder="بدون قیمت">@error('form.price_toman')<small class="cp-error">{{ $message }}</small>@enderror</label>
                        <label class="vd-check"><input type="checkbox" wire:model="form.sale_enabled">فروش کالا فعال باشد</label>
                    </div>
                @else
                    <div class="vd-template" wire:key="variant-callout">
                        <div><strong>{{ $templateName?:'تنوع‌های این کالا' }}</strong>
                            <p>{{ implode(' · ',array_filter(array_column($variantFeatures,'name'))) ?: 'مشخص کنید این کالا با چه مدل، رنگ یا ویژگی دیگری عرضه می‌شود.' }}@if($possible) · {{ $possible>1000?'بیش از ۱۰۰۰':number_format($possible) }} حالت ممکن@endif</p>
                        </div>
                        <button type="button" class="vd-btn teal" @click="go('variants')" @if(!$matrix && $features['matrix'] && $possible) wire:click="prepareMatrix" @endif>{{ $possible?'انتخاب تنوع‌ها':'تعریف ویژگی‌ها' }}<i data-lucide="arrow-left"></i></button>
                    </div>
                @endif
                <details class="vd-extra" @if($errors->hasAny(['form.description','form.specs.*','form.aliases'])) open @endif>
                    <summary>توضیحات و مشخصات ثابت</summary>
                    <label>توضیحات<textarea wire:model="form.description" rows="3" maxlength="5000"></textarea></label>
                    @include('catalog::livewire.product-specs')
                    @if($features['library'] && auth()->user()->can('settings.manage'))
                        <a class="vd-link" href="{{ route('panel.goods-settings') }}" target="_blank" rel="noopener">مدیریت دسته‌ها و ویژگی‌ها</a>
                    @endif
                </details>
            </section>
            <section x-cloak x-show="tab==='ids'" class="vd-pad vc-details">
                <h2>شناسه‌های محصول</h2>
                <div class="vd-fields">
                    <label>کد داخلی / SKU<input value="{{ $form['sku']?:'تخصیص هنگام ذخیره' }}" readonly dir="ltr"></label><label>پارت‌نامبر سازنده (MPN)<input wire:model="form.mpn" dir="ltr">@error('form.mpn')<small class="cp-error">{{ $message }}</small>@enderror</label>@if($kind==='simple')<label>بارکد داخلی<input wire:model="form.barcode" dir="ltr">@error('form.barcode')<small class="cp-error">{{ $message }}</small>@enderror<small>برای مقدار خالی، EAN-13 داخلی ساخته می‌شود.</small></label><label>GTIN بیرونی (اختیاری)<input wire:model="form.gtin" dir="ltr" inputmode="numeric">@error('form.gtin')<small class="cp-error">{{ $message }}</small>@enderror<small>شناسه تأمین‌شده از سازنده؛ خودکار تولید نمی‌شود.</small></label>@else<p>شناسهٔ هر تنوع در جدول تنوع‌ها و برچسب همان قلم نگه‌داری می‌شود.</p>@endif
                    @if($kind==='simple')<label>حداقل موجودی<input type="number" min="0" wire:model="form.minimum_stock"></label>@endif
                </div>
                <h3 class="vd-subtitle">تنظیمات فروش</h3>
                @if($kind==='variants')<label class="vd-check"><input type="checkbox" wire:model="form.sale_enabled">فروش کل محصول فعال باشد</label>@endif
                @if($kind==='simple')<label class="vd-check"><input type="checkbox" wire:model="form.is_active">این قلم برای فروش فعال باشد</label>@endif<label>علت تغییر وضعیت فروش<textarea wire:model="form.status_reason" maxlength="255" rows="2" placeholder="در صورت تغییر وضعیت فروش تکمیل کنید"></textarea>@error('form.status_reason')<small class="cp-error">{{ $message }}</small>@enderror</label><p>توقف فروش، مقدار فیزیکی و سابقهٔ کالا را تغییر نمی‌دهد. بایگانی عملیات جداگانه است.</p>
                <div class="vd-bottom"><button type="button" class="vd-btn" @click="go('main')">بازگشت به اطلاعات اصلی</button></div>
            </section>
            @if($kind==='variants')
                <section x-cloak x-show="tab==='variants'" class="vd-pad vc-variants">
                    <p role="status" wire:loading wire:target="prepareMatrix,applyTemplate,useAttribute,addAttribute,removeAttribute,closeMatrix">در حال آماده‌سازی گزینه‌ها…</p>
                    @include('catalog::livewire.variant-builder')
                </section>
                <section x-cloak x-show="tab==='prices'" class="vd-pad vd-prices">
                    @include('catalog::livewire.product-pricing')
                </section>
            @endif
        </div>
        <aside x-show="tab==='main'||tab==='ids'">
            <section class="vd-sheet vd-upload">
                <div class="vd-split"><h3>تصویر کالا</h3><small>اختیاری</small></div>
                <div x-data="{preview:null,fileName:'',choose(e){this.fileName=e.target.files[0]?.name||'';if(this.preview)URL.revokeObjectURL(this.preview);this.preview=e.target.files[0]?URL.createObjectURL(e.target.files[0]):null},destroy(){if(this.preview)URL.revokeObjectURL(this.preview)}}">
                    <input hidden x-ref="image" type="file" wire:model="productImage" @change="choose($event)" accept="image/jpeg,image/png,image/webp,image/gif" aria-label="انتخاب تصویر کالا">
                    <button type="button" class="vd-drop" @click="$refs.image.click()">
                        <template x-if="preview"><img :src="preview" alt="پیش‌نمایش تصویر"></template>
                        @if($editedImageUrl)<img x-show="!preview" src="{{ $editedImageUrl }}" alt="تصویر فعلی کالا">
                        @else<span x-show="!preview"><i data-lucide="image-plus"></i></span>@endif
                        <b x-text="preview||@js((bool)$editedImageUrl)?'تغییر تصویر':'انتخاب تصویر'"></b>
                    </button>
                    <button type="button" x-show="preview" class="vd-link" @click="$refs.image.value='';choose({target:$refs.image});$wire.set('productImage',null)">لغو انتخاب تصویر</button>
                    @if($editedImageUrl)<button x-show="!preview" type="button" class="vd-link" wire:click="removeImage" wire:confirm="تصویر فعلی حذف شود؟">حذف تصویر</button>@endif
                </div>
                <p>JPG، PNG، GIF یا WebP تا ۵ مگابایت</p>
                <span wire:loading wire:target="productImage">در حال بارگذاری…</span>
                @error('productImage')<small class="cp-error">{{ $message }}</small>@enderror
            </section>
            <section class="vd-sheet vd-summary">
                <h3>خلاصهٔ کالا</h3>
                <div class="vd-split"><span>تعداد اقلام</span><b>{{ $kind==='variants'?count($variants):1 }}</b></div>
                <div class="vd-split"><span>بدون قیمت</span><b x-text="$wire.kind==='variants' ? unpricedCount($wire.variants) : (String($wire.form.price_toman??'').trim() ? '۰' : '۱')"></b></div>
                <div class="vd-split"><span>وضعیت فروش</span><span class="vd-badge" :class="{'enabled':$wire.form.sale_enabled}" x-text="$wire.form.sale_enabled?'فعال':'متوقف'"></span></div>
                <div class="vd-split"><span>کد داخلی</span><bdi data-number-format="latin">{{ $form['sku']?:'پس از ذخیره' }}</bdi></div>
                <p>موجودی از اسناد انبار مدیریت می‌شود.</p>
            </section>
        </aside>
    </div>
</form>
