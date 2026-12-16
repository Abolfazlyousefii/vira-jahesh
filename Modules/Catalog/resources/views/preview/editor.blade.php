<header class="vd-head vd-editor-head">
    <div><button class="vd-back" @click="cancel()"><i data-lucide="arrow-right"></i>کالاهای انبار</button>
    <div class="vd-heading"><h1 x-text="form.code?'ویرایش کالا':'افزودن کالا'"></h1><span class="vd-demo">دموی تعاملی</span></div></div>
    <div class="vd-actions">
        <button class="vd-btn primary" @click="save(false)"><i data-lucide="check"></i><span x-text="form.code?'ذخیرهٔ تغییرات':'ثبت کالا'"></span></button>
        <button class="vd-btn" @click="save(true)"><i data-lucide="save"></i>ذخیرهٔ پیش‌نویس</button>
    </div>
</header>
<p role="alert" class="vd-error" x-ref="problem" x-show="error" tabindex="-1" x-text="error"></p>
<div class="vd-editor" :class="{'vd-full':step==='options'||step==='prices'}" @input="if ($event.target.type!=='search') { dirty=true; error='' }" @change="if ($event.target.type!=='search') dirty=true">
    <div class="vd-sheet">
        <div class="vd-tabs">
            <button :aria-pressed="step==='main'" @click="go('main')"><i data-lucide="package"></i>اطلاعات اصلی</button>
            <button :aria-pressed="step==='options'" x-show="form.kind==='variants'" @click="go('options')"><i data-lucide="layers-2"></i>تنوع‌ها <span x-text="number(selected.length)"></span></button>
            <button :aria-pressed="step==='prices'" x-show="form.kind==='variants'" @click="go('prices')"><i data-lucide="receipt-text"></i>قیمت‌گذاری</button>
            <button :aria-pressed="step==='details'" @click="go('details')"><i data-lucide="sliders-horizontal"></i>تکمیلی</button>
        </div>
        <section class="vd-pad" x-show="step==='main'">
            <div class="vd-fields">
                <label>نام کالا <em>*</em><input x-ref="name" x-model="form.name" maxlength="160" placeholder="مثلاً قاب سیلیکونی مات" required></label>
                <label>دستهٔ کالا<select aria-label="دستهٔ کالا" :value="form.category" @change="chooseCategory($event.target.value,$el)">
                    <option value="">بدون دسته</option>
                    @foreach(['لوازم جانبی موبایل'=>['گارد و قاب','محافظ صفحه','کابل شارژ'],'روشنایی'=>['لامپ LED','چراغ مطالعه'],'پوشاک'=>['تیشرت','شلوار جین']] as $group=>$categories)
                        <optgroup label="{{ $group }}">@foreach($categories as $cat)<option value="{{ $cat }}">{{ $cat }}</option>@endforeach</optgroup>
                    @endforeach
                </select></label>
                <label>برند <small>اختیاری</small><input list="vc-brands" x-model="form.brand" placeholder="انتخاب یا وارد کردن برند" maxlength="70"></label>
                <datalist id="vc-brands"><option>آوا تک</option><option>نورآرا</option><option>نخ‌نما</option></datalist>
                <label>واحد شمارش<input list="vc-units" x-model="form.unit" maxlength="30"><datalist id="vc-units"><option>عدد</option><option>جفت</option><option>بسته</option><option>متر</option></datalist></label>
            </div>
            <h3 class="vd-subtitle">نوع کالا</h3>
            <div class="vd-kinds">
                <button :aria-pressed="form.kind==='simple'" @click="chooseKind('simple')" :disabled="!!form.code"><i data-lucide="package"></i><span>کالای ساده<small>یک قلم با یک قیمت</small></span><i class="vd-radio"></i></button>
                <button :aria-pressed="form.kind==='variants'" @click="chooseKind('variants')" :disabled="!!form.code"><i data-lucide="layers-2"></i><span>دارای تنوع<small>قیمت و موجودی مستقل</small></span><i class="vd-radio"></i></button>
            </div>
            <div class="vd-fields vd-mainprice" x-show="form.kind==='simple'">
                <template x-if="form.kind==='simple' && form.rows.length"><label>قیمت فروش <small>تومان</small><input inputmode="numeric" x-model="form.rows[0].price" placeholder="بدون قیمت" dir="ltr" @blur="if(amount($el.value)!==null) form.rows[0].price=number(amount($el.value))"></label></template>
                <label class="vd-check"><input type="checkbox" x-model="form.sale">فروش کالا فعال باشد</label>
            </div>
            <div class="vd-template" x-show="form.kind==='variants'">
                <div><strong x-text="form.axes.length?(form.category?'الگوی '+form.category:'ویژگی‌های اختصاصی'):'تنوع‌های این کالا'"></strong>
                <p x-text="form.axes.map(a=>a.name+' ('+number(a.values.length)+')').join('  ·  ')||'ویژگی‌ها و مقادیر دلخواه را تعریف کنید.'"></p></div>
                <button class="vd-btn teal" @click="go('options')">انتخاب ترکیب‌ها<i data-lucide="arrow-left"></i></button>
            </div>
            <details class="vd-extra" :open="notesOpen" @toggle="notesOpen=$el.open">
                <summary>توضیحات و مشخصات ثابت <small>اختیاری</small></summary>
                <div class="vd-fields"><label>نام مشخصه<input x-model="form.spec" placeholder="مثلاً جنس بدنه"></label><label>مقدار<input x-model="form.value" placeholder="مقدار مشترک برای این کالا"></label></div>
                <label>توضیحات<textarea maxlength="2000" rows="2" x-model="form.description"></textarea></label>
            </details>
        </section>
        <section class="vd-pad" x-show="step==='details'">
            <h2>شناسه‌ها و تنظیمات فروش</h2>
            <p>کدهای این پیش‌نمایش موقت‌اند و در انبار ثبت نمی‌شوند.</p>
            <div class="vd-fields">
                <label>کد داخلی<input readonly dir="ltr" :value="form.code||''" placeholder="تخصیص هنگام ثبت"></label>
                <label>کد سازنده (MPN)<input x-model="form.mpn" maxlength="80" dir="ltr"></label>
                <label x-show="form.kind==='simple'">بارکد<input x-model="form.barcode" dir="ltr" inputmode="numeric" maxlength="60"></label>
                <label>حداقل موجودی هر قلم<input x-model="form.min" inputmode="numeric" dir="ltr"></label>
                <label class="vd-check" x-show="form.kind==='variants'"><input type="checkbox" x-model="form.sale">فروش کل محصول فعال باشد</label>
            </div>
            <div class="vd-bottom"><button class="vd-btn" @click="go('main')">بازگشت به اطلاعات اصلی</button></div>
        </section>
        @include('catalog::preview.combinations')
    </div>
    <aside x-show="step==='main'||step==='details'">
        <section class="vd-sheet vd-upload">
            <div class="vd-split"><h3>تصویر کالا</h3><small>اختیاری</small></div>
            <input hidden x-ref="image" type="file" accept="image/png,image/jpeg,image/webp,image/gif" @change="upload($el)">
            <button class="vd-drop" @click="$refs.image.click()">
                <template x-if="picture(form)"><img alt="پیش‌نمایش تصویر" :src="picture(form)"></template>
                <span x-show="!picture(form)"><i data-lucide="image-plus"></i></span>
                <b x-text="picture(form)?'تغییر تصویر':'انتخاب تصویر'"></b>
            </button>
            <p>JPG، PNG، GIF یا WebP تا ۵ مگابایت</p>
            <button class="vd-link" x-show="picture(form)" @click="releaseImage();form.image='';form.key='';dirty=true">حذف تصویر</button>
        </section>
        <section class="vd-sheet vd-summary">
            <h3>خلاصهٔ کالا</h3>
            <div class="vd-split"><span>تعداد اقلام</span><b x-text="number(selected.length)"></b></div>
            <div class="vd-split"><span>بدون قیمت</span><b x-text="number(unpriced)"></b></div>
            <div class="vd-split"><span>وضعیت فروش</span><span class="vd-badge" :class="{'enabled':form.sale}" x-text="form.sale?'فعال':'متوقف'"></span></div>
            <p>تغییرات فقط تا بازخوانی همین صفحه باقی می‌مانند.</p>
        </section>
    </aside>
</div>
