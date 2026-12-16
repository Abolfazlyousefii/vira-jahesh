<header class="vd-head">
    <div class="vd-heading"><h1>کالاهای انبار</h1></div>
    <div class="vd-actions">
        @can('catalog.manage')
            <a class="vd-btn primary" title="افزودن محصول جدید" href="{{ route('panel.catalog.create', $this->contextQuery()) }}"><i data-lucide="plus"></i>افزودن کالا</a>
            <button type="button" class="vd-btn vd-export" aria-label="خروجی CSV" @click="$wire.exportCsv(selection,selectionAll,excluded)"><i data-lucide="download"></i><span>خروجی CSV</span></button>
            <a class="vd-btn vd-export vc-print" aria-label="چاپ فهرست" title="چاپ فهرست" target="_blank" :href="catalogOutputUrl(@js(route('panel.catalog.output')),currentCatalogFilters($wire),'list')" href="{{ route('panel.catalog.output',['filters'=>$this->filters(),'selected'=>$selectedRows,'all'=>$allMatching,'output'=>'list']) }}"><i data-lucide="printer"></i><span>چاپ فهرست</span></a>
            @if(auth()->user()->can('settings.manage') && \Modules\Catalog\Support\CatalogFeatures::available())
                <a class="vd-btn vc-config" aria-label="اطلاعات پایه کالا" title="اطلاعات پایه کالا" href="{{ route('panel.goods-settings') }}"><i data-lucide="settings"></i></a>
            @endif
        @endcan
    </div>
</header>
<div class="vd-sheet vc-directory" x-data="{dense:false}">
    <div class="vc-tools" x-data="commerceDialog">
        <div class="vd-line">
            <div class="vd-tabs" role="group" aria-label="نوع نمایش">
                <button type="button" wire:click="$set('mode','products')" aria-pressed="{{ $mode==='products'?'true':'false' }}"><i data-lucide="package"></i>محصولات <span>{{ number_format($productCount) }}</span></button>
                <button type="button" wire:click="$set('mode','variants')" aria-pressed="{{ $mode==='variants'?'true':'false' }}"><i data-lucide="layers-2"></i>تنوع‌ها <span>{{ number_format($skuCount) }}</span></button>
            </div>
            <div class="vd-order">
                <span aria-hidden="true">{{ ['newest'=>'جدیدترین','oldest'=>'قدیمی‌ترین','name'=>'نام کالا','price'=>'قیمت','most'=>'بیشترین','least'=>'کمترین'][$sortBy]??'' }}</span>
                <i data-lucide="arrow-up-down"></i><select aria-label="مرتب‌سازی کالاها" wire:model.live="sortBy"><option value="newest">جدیدترین ابتدا</option><option value="oldest">قدیمی‌ترین ابتدا</option><option value="name">نام کالا</option><option value="price">قیمت</option>@if($canStock)<option value="most">بیشترین موجودی آزاد</option><option value="least">کمترین موجودی آزاد</option>@endif</select>
            </div>
        </div>
        <div class="vd-tools {{ $canStock?'':'vc-no-stock' }}">
            <div class="vd-search" :class="searching?'is-searching':''">
                <i data-lucide="search" x-show="!searching"></i><span class="cp-search-spinner" x-show="searching" x-cloak aria-hidden="true"></span>
                <input data-catalog-search wire:ignore x-ref="catalogSearchInput" x-init="searchValue=$el.value" type="search" value="{{ $search }}"
                    @input="catalogSearch($event.target.value,$wire)" @keydown.enter.prevent="catalogSearch($event.target.value,$wire,true)"
                    @keydown.escape.prevent="resetCatalogSearch($wire)" aria-label="جست‌وجوی محصولات" placeholder="جست‌وجوی نام، کد، برند، بارکد یا ویژگی کالا…">
                <kbd x-show="!searchValue">/</kbd>
                <button type="button" class="vd-icon" x-show="searchValue" x-cloak @click="resetCatalogSearch($wire);$refs.catalogSearchInput.focus()" aria-label="پاک کردن جست‌وجوی کالا"><i data-lucide="x"></i></button>
            </div>
            @if($canStock)<div class="vd-select"><i data-lucide="warehouse"></i><select wire:model.live="warehouse" aria-label="انتخاب انبار"><option value="">همهٔ انبارها</option>@foreach($warehouses as $w)<option value="{{ $w->id }}">{{ $w->name }}</option>@endforeach</select></div>@endif
            <button class="vd-btn filter" @click="open($refs.filters)" aria-label="فیلترهای کالا"><i data-lucide="sliders-horizontal"></i>فیلترها <span>{{ count(array_filter([$categoryFilter,$brand,$stock,$minPrice,$maxPrice,$saleFilter,$imageFilter,$kindFilter,$statusFilter,$lifecycle!=='active'?$lifecycle:''])) ?: '' }}</span></button>
            <button type="button" class="vd-btn vd-density" :class="{'teal':dense}" @click="dense=!dense" :aria-pressed="dense" title="نمایش فشرده" aria-label="نمایش فشرده"><i data-lucide="list"></i></button>
            <button type="button" class="vd-btn vd-density vc-columns" @click="open($refs.display)" title="ستون‌های فهرست" aria-label="ستون‌های فهرست"><i data-lucide="columns-3"></i></button>
        </div>
            <dialog data-commerce-dialog wire:ignore.self x-ref="filters" class="cp-dialog" @close="restore()" @click="if($event.target===$el)$el.close()" aria-labelledby="cp-filter-title"><header><h2 id="cp-filter-title">فیلترهای کالا</h2><button class="cp-button cp-square" @click="$refs.filters.close()" aria-label="بستن فیلترها">×</button></header><div class="cp-fields">
        <label>دسته<select aria-label="دسته کالا" wire:model.live="categoryFilter"><option value="">همه دسته‌ها</option>@foreach($categories as $c)<option>{{ $c }}</option>@endforeach</select></label>
        <label>برند<select aria-label="برند کالا" wire:model.live="brand"><option value="">همه برندها</option>@foreach($brands as $b)<option>{{ $b }}</option>@endforeach</select></label>
        @if($canStock)<label>وضعیت موجودی<select aria-label="وضعیت موجودی" wire:model.live="stock"><option value="">همه وضعیت‌ها</option><option value="available">دارای موجودی آزاد</option><option value="empty">ناموجود</option><option value="enough">موجودی کافی</option><option value="low">در حداقل یا کمتر</option><option value="blocked">دارای مسدودی</option><option value="reserved">دارای رزرو فعال</option></select></label>@endif
        <label>نوع کالا<select aria-label="نوع کالا" wire:model.live="kindFilter"><option value="">همه کالاها</option><option value="simple">ساده</option><option value="variants">دارای تنوع</option></select></label>
        <label>حداقل قیمت (تومان)<input inputmode="numeric" wire:model.live.debounce.350ms="minPrice"></label><label>حداکثر قیمت (تومان)<input inputmode="numeric" wire:model.live.debounce.350ms="maxPrice"></label>
        <label>وضعیت فروش<select aria-label="وضعیت فروش" wire:model.live="saleFilter"><option value="">همه</option><option value="active">فعال</option><option value="inactive">متوقف</option></select></label>
        <label>وضعیت ثبت<select aria-label="وضعیت ثبت" wire:model.live="lifecycle"><option value="active">ثبت‌شده</option><option value="draft">پیش‌نویس</option><option value="archived">بایگانی</option><option value="all">همه وضعیت‌ها</option></select></label>
        <label>تصویر<select aria-label="وضعیت تصویر" wire:model.live="imageFilter"><option value="">همه</option><option value="with">دارای تصویر</option><option value="without">بدون تصویر</option></select></label><label>قیمت<select aria-label="وضعیت قیمت" wire:model.live="statusFilter"><option value="">همه</option><option value="without_price">بدون قیمت</option></select></label>
    </div><footer><button class="vd-btn vc-column-link" type="button" @click="$refs.filters.close();open($refs.display)">ستون‌ها</button><button class="cp-button" wire:click="clearWorkspaceFilters">پاک کردن فیلترها</button><button class="cp-button cp-primary" @click="$refs.filters.close()">نمایش {{ number_format($total) }} نتیجه</button></footer></dialog>
            <dialog data-commerce-dialog wire:ignore.self x-ref="display" class="cp-dialog cp-small-dialog" @close="restore()" aria-labelledby="cp-display-title"><header><h2 id="cp-display-title">ستون‌های فهرست</h2><button class="cp-button" @click="$refs.display.close()">بستن</button></header><div class="cp-fields"><div class="vd-actions" role="group" aria-label="چیدمان کالاها">
                <button class="vd-btn {{ $displayMode==='table'?'teal':'' }}" wire:click="setDisplayMode('table')" aria-pressed="{{ $displayMode==='table'?'true':'false' }}">فهرست</button>
                <button class="vd-btn {{ $displayMode==='grid'?'teal':'' }}" wire:click="setDisplayMode('grid')" aria-pressed="{{ $displayMode==='grid'?'true':'false' }}">کارت‌ها</button>
            </div><div class="cp-columns">@foreach(['ids'=>'شناسه‌ها','variants'=>'تنوع‌ها','price'=>'قیمت', ...($canStock?['stock'=>'موجودی']:[])] as $col=>$label)<label><input type="checkbox" value="{{ $col }}" x-model="columns">{{ $label }}</label>@endforeach</div><p>قیمت فروش جاری · تومان<br>CSV شامل هر SKU مطابق فیلتر است؛ شناسه‌ها را در Excel به‌صورت متن وارد کنید.</p></div></dialog>
    </div>
    @php($chips=['categoryFilter'=>$categoryFilter,'brand'=>$brand,'stock'=>$stock,'minPrice'=>$minPrice,'maxPrice'=>$maxPrice,'saleFilter'=>$saleFilter,'imageFilter'=>$imageFilter,'kindFilter'=>$kindFilter,'statusFilter'=>$statusFilter])
    @if(count(array_filter($chips,fn($v)=>$v!=='')) || $lifecycle!=='active' || $warehouse || $search!=='')
        <div class="vd-active">
            <span role="status">{{ number_format($total) }} نتیجه</span>
            <div class="vc-filter-tags">@foreach($chips as $key=>$value)@if($value!=='')<button  wire:click="$set('{{ $key }}','')">{{ ['categoryFilter'=>'دسته','brand'=>'برند','stock'=>'موجودی','minPrice'=>'حداقل قیمت','maxPrice'=>'حداکثر قیمت','saleFilter'=>'فروش','imageFilter'=>'تصویر','kindFilter'=>'نوع','statusFilter'=>'قیمت'][$key] }}: {{ ['available'=>'موجود','empty'=>'ناموجود','low'=>'کم‌موجود','enough'=>'کافی','blocked'=>'دارای مسدودی','reserved'=>'دارای رزرو','active'=>'فعال','inactive'=>'متوقف','with'=>'دارد','without'=>'ندارد','without_price'=>'بدون قیمت','simple'=>'ساده','variants'=>'متنوع'][$value]??$value }} ×</button>@endif @endforeach</div>
            @if($lifecycle!=='active')<button wire:click="$set('lifecycle','active')">{{ ['draft'=>'پیش‌نویس','archived'=>'بایگانی','all'=>'همه وضعیت‌ها'][$lifecycle] }} ×</button>@endif
            @if($mode==='products' && ($stock || $search || $statusFilter || $minPrice!=='' || $maxPrice!=='' || $saleFilter))<small>قیمت و موجودی مربوط به تنوع‌های منطبق است.</small>@endif
            <button class="vd-link" wire:click="clearWorkspaceFilters">پاک کردن همه</button>
        </div>
    @endif
    <div class="cp-selection" x-show="selection.length || selectionAll" x-cloak><span x-text="(selectionAll?{{$total}}-excluded.length:selection.length)+' ردیف انتخاب شده'"></span>@can('catalog.manage')<button class="cp-button" @click="$wire.exportCsv(selection,selectionAll,excluded)">CSV انتخاب‌ها</button>@endcan<button class="cp-button" x-show="!selectionAll" @click="selectionAll=true;excluded=[]">انتخاب همه {{ $total }} نتیجه</button><button class="cp-button" @click="selection=[];selectionAll=false;excluded=[]">لغو انتخاب</button></div>
    <span x-show="searching" class="cp-sr" role="status">در حال جست‌وجو…</span><p x-show="shortSearch" class="cp-status">برای جست‌وجو دست‌کم دو نویسه بنویسید.</p><p x-show="searchError" class="cp-error" role="alert">دریافت اطلاعات انجام نشد. دوباره جست‌وجو کنید.</p>
    <div class="vd-list {{ $displayMode==='grid'?'vc2-grid':'vc2-table' }}" :class="{'vd-dense':dense, 'vd-by-sku':$wire.mode==='variants'}" :aria-busy="searching" wire:key="catalog-result-{{ $displayMode }}-{{ md5(json_encode($this->filters())) }}" x-data="{more:@js($hasMore),count:@js($products->count()),loading:false,failed:false}" @catalog-chunk.window="more=$event.detail.more;count=$event.detail.count">
        <div role="table" aria-label="کالاهای انبار">
            <div class="vd-row vd-columns" role="row">
                <div role="columnheader">{{ $mode==='products'?'مشخصات کالا':'مشخصات تنوع' }}</div>
                <div role="columnheader" class="vd-id" x-show="columns.includes('ids')">کد کالا</div>
                <div role="columnheader" class="vd-type" x-show="columns.includes('variants')">تنوع‌ها</div>
                <div role="columnheader" class="vd-money" x-show="columns.includes('price')">قیمت فروش <small>(تومان)</small></div>
                @if($canStock)<div role="columnheader" class="vd-stock" x-show="columns.includes('stock')">آزاد / فیزیکی</div>@endif
                <div role="columnheader" class="vd-state">فروش</div>
                <div role="columnheader" class="vd-more"><span class="vd-sr">عملیات</span></div>
            </div>
            <div wire:stream="catalog-rows" id="catalog-rows" role="rowgroup">@include('catalog::livewire.product-rows')</div>
        </div>
        @if($products->isEmpty())<div class="vd-empty"><i data-lucide="search-x"></i><h2>کالایی با این مشخصات پیدا نشد</h2><button class="vd-link" wire:click="clearWorkspaceFilters">نمایش همهٔ کالاها</button></div>@endif
        <footer class="vd-foot" data-catalog-footer><span><b x-text="count"></b> از {{ number_format($total) }} {{ $mode==='products'?'محصول':'تنوع' }}</span><div x-ref="sentinel" x-init="observeCatalog($el,()=>more&&!loading&&!failed&&!searching&&!shortSearch,()=>{loading=true;$wire.loadMore().catch(()=>failed=true).finally(()=>loading=false)})"></div><button x-show="more" class="vd-btn" :disabled="loading||searching||shortSearch" @click="loading=true;failed=false;$wire.loadMore().catch(()=>failed=true).finally(()=>loading=false)" x-text="loading?'در حال بارگیری...':failed?'تلاش دوباره':'بارگیری بیشتر'"></button><small x-show="!more">برای دیدن جزئیات، نام کالا را انتخاب کنید.</small></footer>
    </div>
</div>
@livewire(\Modules\Catalog\Livewire\ProductQuickView::class, ['filters'=>$this->filters(),'warehouse'=>$warehouse,'context'=>$this->contextQuery()], key('catalog-product-quick'))

<dialog data-commerce-dialog class="cp-dialog cp-image-dialog" x-ref="productImage" @close="closeProductImage()" aria-label="تصویر محصول">
    <header><h2 x-text="imagePreview?.name"></h2><button type="button" class="cp-button cp-square" @click="$refs.productImage.close()" aria-label="بستن تصویر محصول">×</button></header>
    <div class="cp-large-image"><template x-if="imagePreview"><img :src="imagePreview.url" :alt="imagePreview.name"></template></div>
</dialog>
<p class="vd-toast" role="status" x-show="copyFeedback" x-cloak x-text="copyFeedback"></p>
