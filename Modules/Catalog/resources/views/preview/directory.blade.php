<header class="vd-head">
    <div>
        <div class="vd-heading"><h1>کالاهای انبار</h1><span class="vd-demo">دموی تعاملی</span></div>
        <p>اطلاعات نمونه‌اند و با بازخوانی صفحه بازنشانی می‌شوند.</p>
    </div>
    <div class="vd-actions">
        <button class="vd-btn primary" x-ref="add" @click="start()"><i data-lucide="plus"></i>افزودن کالا</button>
        <button class="vd-btn vd-export" :disabled="!list.length" @click="download()" aria-label="خروجی CSV از فهرست دمو"><i data-lucide="download"></i><span>خروجی CSV</span></button>
    </div>
</header>
<div class="vd-sheet">
    <div class="vd-line">
        <div class="vd-tabs" role="group" aria-label="نوع نمایش">
            <button :aria-pressed="view==='products'" @click="view='products'"><i data-lucide="package"></i>محصولات <span x-text="number(families)"></span></button>
            <button :aria-pressed="view==='variants'" @click="view='variants'"><i data-lucide="layers-2"></i>تنوع‌ها <span x-text="number(units)"></span></button>
        </div>
        <div class="vd-order">
            <span aria-hidden="true" x-text="({default:'پیش‌فرض',name:'نام کالا',stock:'بیشترین',low:'کمترین'})[filters.sort]"></span>
            <i data-lucide="arrow-up-down"></i><select aria-label="ترتیب فهرست" x-model="filters.sort"><option value="default">ترتیب پیش‌فرض</option><option value="name">نام کالا</option><option value="stock">بیشترین موجودی آزاد</option><option value="low">کمترین موجودی آزاد</option></select>
        </div>
    </div>
    <div class="vd-tools">
        <div class="vd-search">
            <i data-lucide="search"></i><input aria-label="جست‌وجوی کالا" type="search" x-ref="lookup" x-model.debounce.120ms="filters.q" placeholder="جست‌وجوی نام، کد، برند یا ویژگی کالا…" @keydown.escape="filters.q=''">
            <kbd x-show="!filters.q">/</kbd>
        </div>
        <div class="vd-select"><i data-lucide="warehouse"></i><select aria-label="انتخاب انبار" x-model="filters.wh">
            <option value="">همهٔ انبارها</option><template x-for="(w,i) in warehouses"><option :value="String(i)" x-text="w"></option></template>
        </select></div>
        <button class="vd-btn filter" :class="{'teal':filters.cat||filters.state||filters.stock}" @click="$refs.filters.showModal()">
            <i data-lucide="sliders-horizontal"></i>فیلترها <b x-show="filters.cat||filters.state||filters.stock" x-text="number([filters.cat,filters.state,filters.stock].filter(Boolean).length)"></b>
        </button>
        <button class="vd-btn vd-density" :aria-pressed="dense" :class="{'teal':dense}" @click="dense=!dense" aria-label="نمایش فشرده" title="نمایش فشرده"><i data-lucide="list"></i></button>
    </div>
    <div class="vd-active" x-show="filtered">
        <span role="status" x-text="number(list.length)+' نتیجه'"></span>
        <small x-show="view==='products' && list.some(item=>item.partial.length)">قیمت و موجودی فقط برای تنوع‌های منطبق است.</small>
        <template x-for="entry in [['cat',filters.cat],['state',({active:'فعال',off:'متوقف',draft:'پیش‌نویس'})[filters.state]],['stock',({yes:'موجود',no:'ناموجود',low:'کم‌موجود',held:'دارای رزرو'})[filters.stock]]].filter(x=>x[1])">
            <button @click="filters[entry[0]]=''" x-text="entry[1]+'  ×'"></button>
        </template>
        <button class="vd-link" @click="reset()">پاک کردن همه</button>
    </div>
    <div class="vd-list" :class="{'vd-dense':dense,'vd-by-sku':view==='variants'}" role="table" aria-label="فهرست کالاهای نمونه">
        <div class="vd-row vd-columns" role="row">
            <div role="columnheader" x-text="view==='products'?'مشخصات کالا':'مشخصات تنوع'"></div>
            <div role="columnheader" class="vd-id">کد کالا</div>
            <div role="columnheader" class="vd-type">تنوع‌ها</div>
            <div role="columnheader" class="vd-money">قیمت فروش <small>(تومان)</small></div>
            <div role="columnheader" class="vd-stock">آزاد / فیزیکی</div>
            <div role="columnheader" class="vd-state">فروش</div>
            <div role="columnheader"><span class="vd-sr">مشاهدهٔ جزئیات</span></div>
        </div>
        <template x-for="item in list.slice(0,limit)" :key="view+item.code">
            <div role="row" class="vd-row vd-data">
                <div role="cell" class="vd-ident">
                    <button class="vd-identity" @click="openProfile(item)">
                        <span class="vd-thumb"><template x-if="picture(item.p)"><img :src="picture(item.p)" alt=""></template><span x-show="!picture(item.p)" x-text="item.p.name.slice(0,1)"></span></span>
                        <span class="vd-text">
                            <strong data-number-format="latin" dir="auto" x-text="item.identity"></strong>
                            <small x-text="item.meta"></small>
                        </span>
                    </button>
                </div>
                <div role="cell" class="vd-id">
                    <button class="vd-code" :aria-label="'کپی کد '+item.code" @click="copyCode(item.code)">
                        <bdi dir="ltr" data-number-format="latin" x-text="item.code"></bdi>
                        <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="8" y="8" width="13" height="13" rx="3"/><path d="M15 5V4a2 2 0 0 0-2-2H5a3 3 0 0 0-3 3v8a2 2 0 0 0 2 2h1"/></svg>
                    </button>
                </div>
                <div role="cell" class="vd-type">
                    <button class="vd-variant" x-show="item.p.kind==='variants'" @click="openProfile(item,'variants')" :aria-label="'نمایش تنوع‌های '+item.p.name">
                        <span x-text="item.partial.length?number(item.count)+' از '+number(item.p.rows.length):number(item.p.rows.length)+' تنوع'"></span><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m15 6-6 6 6 6"/></svg>
                    </button>
                    <span class="vd-muted" x-show="item.p.kind==='simple'">ساده</span>
                </div>
                <div role="cell" class="vd-money"><bdi dir="ltr" x-text="item.price"></bdi><small x-show="item.price!=='بدون قیمت'"> تومان</small></div>
                <div role="cell" class="vd-stock">
                    <button @click="openProfile(item,'stock')" :aria-label="'جزئیات موجودی '+item.identity" :class="item.free===0?'empty':item.low?'low':'ok'">
                        <span><b x-text="number(item.free)"></b><span> / </span><span x-text="number(item.physical)"></span> <small x-text="item.p.unit"></small></span>
                        <span class="vd-bar" aria-hidden="true"><i :style="{width:(item.physical?item.free/item.physical*100:0)+'%'}"></i></span>
                        <small class="vd-warning" x-show="!item.free || item.low" x-text="!item.free?'ناموجود':item.count>1?number(item.low)+' قلم کم‌موجود':'کم‌موجود'"></small>
                    </button>
                </div>
                <div role="cell" class="vd-state"><span class="vd-badge" :class="item.p.draft?'draft':item.status==='فعال'?'enabled':''" x-text="item.status"></span></div>
                <div role="cell" class="vd-more">
                    <button class="vd-icon" :aria-label="'پروندهٔ '+item.identity" @click="openProfile(item)"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m15 6-6 6 6 6"/></svg></button>
                </div>
            </div>
        </template>
    </div>
    <div class="vd-empty" x-show="!list.length"><i data-lucide="search-x"></i><h3>کالایی با این مشخصات پیدا نشد</h3><button class="vd-link" @click="reset();$refs.lookup.focus()">نمایش همهٔ کالاها</button></div>
    <footer class="vd-foot" x-show="list.length">
        <span x-text="number(Math.min(limit,list.length))+' از '+number(list.length)+(view==='products'?' محصول':' قلم')"></span>
        <button class="vd-btn" x-show="limit<list.length" @click="limit+=40">نمایش بیشتر</button>
        <small>برای دیدن جزئیات، نام کالا را انتخاب کنید.</small>
    </footer>
</div>
<dialog class="vd-modal vd-filter" x-ref="filters" aria-labelledby="vd-filter-title">
    <div class="vd-line"><h2 id="vd-filter-title">فیلتر کالاها</h2><button class="vd-icon" aria-label="بستن فیلترها" @click="$refs.filters.close()"><i data-lucide="x"></i></button></div>
    <label>دستهٔ کالا<select x-model="filters.cat"><option value="">همهٔ دسته‌ها</option><template x-for="p in presets"><option :value="p.category" x-text="p.category"></option></template></select></label>
    <label>موجودی هر قلم<select x-model="filters.stock"><option value="">همهٔ وضعیت‌ها</option><option value="yes">دارای موجودی آزاد</option><option value="no">ناموجود</option><option value="low">کم‌موجود</option><option value="held">دارای رزرو فعال</option></select></label>
    <label>وضعیت فروش<select x-model="filters.state"><option value="">همه</option><option value="active">فعال</option><option value="off">متوقف</option><option value="draft">پیش‌نویس</option></select></label>
    <p>در نمای محصولات، قیمت و موجودی مربوط به قلم‌های مطابق فیلتر است.</p>
    <div class="vd-actions"><button class="vd-btn primary" @click="$refs.filters.close()" x-text="'نمایش '+number(list.length)+' نتیجه'"></button><button class="vd-btn" @click="reset()">پاک کردن همه</button></div>
</dialog>
