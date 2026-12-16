<template x-if="step==='options'">
    <section class="vd-pad vd-options">
        <div class="vd-split">
            <div><h2>ترکیب‌های کالا</h2><p x-text="form.code?'برای حفظ کدهای قبلی، ساختار تنوع‌ها در ویرایش ثابت است.':'برای حذف یا اضافه کردن یک گروه، نام آن را انتخاب کنید.'"></p></div>
            <button class="vd-btn primary" @click="go('prices')" :disabled="!selected.length">قیمت‌گذاری <span x-text="number(selected.length)+' قلم'"></span> ←</button>
        </div>
        <div class="vd-axes">
            <template x-for="(a,i) in form.axes" :key="a.name">
                <span><b x-text="a.name"></b><small x-text="number(a.values.length)+' مقدار'"></small>
                    <button x-show="!form.code" @click="removeAxis(i)" :aria-label="'حذف ویژگی '+a.name">×</button></span>
            </template>
        </div>
        <details x-show="!form.code" class="vd-extra" :open="!form.axes.length">
            <summary>افزودن ویژگی دلخواه</summary>
            <div class="vd-values"><label>نام ویژگی<input x-model="axisName" maxlength="40" placeholder="مثلاً ظرفیت"></label>
                <label>مقادیر با ویرگول یا خط جدید<textarea rows="1" x-model="axisValues" maxlength="4000" placeholder="مثلاً ۶۴ گیگ، ۱۲۸ گیگ"></textarea></label>
                <button class="vd-btn teal" @click="addAxis()">افزودن ویژگی</button>
            </div>
        </details>
        <div class="vd-split vd-find" x-show="form.rows.length">
            <input type="search" aria-label="جست‌وجوی ترکیب‌ها" x-model.debounce.120ms="groupSearch" placeholder="جست‌وجو در ترکیب‌ها…">
            <div class="vd-actions" x-show="!form.code">
                <button class="vd-link" @click="selectRows(groups.flatMap(g=>g.rows),true)">انتخاب همهٔ نتایج</button>
                <button class="vd-link" @click="selectRows(groups.flatMap(g=>g.rows),false)">لغو انتخاب نتایج</button>
            </div>
        </div>
        <p x-show="form.rows.length" class="vd-count" x-text="number(selected.length)+' از '+number(form.rows.length)+' ترکیب انتخاب شده'"></p>
        <div class="vd-groups">
            <template x-for="g in groups" :key="g.name">
                <div class="vd-combo">
                    <button class="vd-group" :disabled="!!form.code" @click="selectRows(g.rows,!g.rows.every(r=>chosen(r)))" :aria-pressed="g.rows.every(r=>chosen(r))">
                        <bdi data-number-format="latin" x-text="g.name"></bdi>
                        <small x-text="number(g.rows.filter(r=>chosen(r)).length)+' از '+number(g.rows.length)"></small>
                    </button>
                    <div class="vd-picks">
                        <template x-for="r in g.rows" :key="keyOf(r.options)">
                            <button :disabled="!!form.code" :aria-label="r.options.join(' / ')" :aria-pressed="chosen(r)" @click="selectRows([r],!chosen(r))">
                                <span class="vd-tick" aria-hidden="true" x-text="chosen(r)?'✓':'+'"></span>
                                <bdi data-number-format="latin" x-text="r.options.slice(1).join(' / ')||r.options[0]"></bdi>
                            </button>
                        </template>
                    </div>
                </div>
            </template>
        </div>
        <p class="vd-empty" x-show="form.rows.length&&!groups.length">ترکیبی پیدا نشد.</p>
    </section>
</template>
<template x-if="step==='prices'">
    <section class="vd-pad vd-prices">
        <div class="vd-split">
            <div><h2>قیمت‌گذاری تنوع‌ها</h2><p x-text="number(selected.length)+' قلم انتخاب‌شده · '+number(unpriced)+' قلم بدون قیمت'"></p></div>
            <button class="vd-btn" @click="go('options')">بازبینی ترکیب‌ها</button>
        </div>
        <div class="vd-bulk" x-show="selected.length">
            <label>جست‌وجو در اقلام<input type="search" x-model.debounce.100ms="priceSearch" @input="priceLimit=24" placeholder="مثلاً نام مدل یا رنگ…"></label>
            <label class="vd-check"><input type="checkbox" x-model="onlyEmpty">فقط بدون قیمت</label>
            <label>قیمت گروهی (تومان)<input inputmode="numeric" dir="ltr" x-model="bulk" @blur="if(amount(bulk)!==null) bulk=number(amount(bulk))" @keydown.enter.prevent="fillPrices()"></label>
            <button class="vd-btn teal" :disabled="!priceRows.length||bulk===''" @click="fillPrices()" x-text="'اعمال بر '+number(priceRows.length)+' قلم'"></button>
        </div>
        <p x-show="!visiblePrices.length" class="vd-empty" x-text="selected.length?'قلمی با این شرایط پیدا نشد.':'ابتدا ترکیب‌های کالا را انتخاب کنید.'"></p>
        <div class="vd-lines" x-show="visiblePrices.length">
            <div class="vd-price-row"><span>تنوع</span><span>قیمت فروش (تومان)</span><span>فروش</span></div>
            <template x-for="r in visiblePrices.slice(0,priceLimit)" :key="keyOf(r.options)">
                <div class="vd-price-row">
                    <bdi data-number-format="latin" x-text="r.options.join(' / ')"></bdi>
                    <input type="text" inputmode="numeric" dir="ltr" x-model="r.price"
                           @focus="focusedPrice=keyOf(r.options)"
                           @blur="if (amount(r.price)!==null) r.price=number(amount(r.price)); focusedPrice=''"
                           placeholder="بدون قیمت" :aria-label="'قیمت '+r.options.join(' / ')">
                    <input type="checkbox" x-model="r.sale" :aria-label="'فروش '+r.options.join(' / ')">
                </div>
            </template>
        </div>
        <button class="vd-btn" x-show="priceLimit<priceRows.length" @click="priceLimit+=24">نمایش بیشتر</button>
    </section>
</template>
