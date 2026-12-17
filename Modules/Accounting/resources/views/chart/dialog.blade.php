<dialog x-ref="modal" aria-labelledby="cl-caption" @click.self="close()" @cancel="if(busy)$event.preventDefault()" @close="dialog=''; backTo?.focus({preventScroll:true})">
    <form @submit.prevent="submit()" @input="error='';tested=false" novalidate>
        <div class="cl-dialog-head">
            <h2 id="cl-caption" x-text="dialog==='templates'?'الگوهای آماده':dialog==='test'?'آزمون ردیف سند':dialog==='archive'?'بایگانی حساب معین':dialog==='restore'?'فعال‌سازی حساب معین':(editing?'ویرایش ':'افزودن ')+(types[kind]||'')"></h2>
            <button type="button" class="cl-small" @click="close()" aria-label="بستن"><i data-lucide="x"></i></button>
        </div>
        <div class="cl-body" x-show="dialog==='editor'">
            <div class="cl-switch" x-show="isAccount && !editing">
                @foreach(['group'=>'گروه حساب','parent'=>'حساب کل','leaf'=>'حساب معین'] as $value=>$label)
                    <button type="button" :aria-pressed="kind==='{{ $value }}'" @click="initForm('{{ $value }}')">{{ $label }}</button>
                @endforeach
            </div>
            <label x-show="kind==='parent'||kind==='leaf'">حساب بالادست
                <select :value="form.parent" :disabled="!!editing" @change="changeParent($event.target.value)" x-model="form.parent">
                    <option value="">انتخاب حساب</option>
                    <template x-for="p in parents" :key="p.code"><option :value="p.code" x-text="p.code+' · '+names(p)"></option></template>
                </select>
            </label>
            <div class="cl-pair code">
                <label>کد<input x-model="form.code" :readonly="!!editing" dir="ltr" inputmode="numeric" maxlength="16" autocomplete="off"></label>
                <label>نام<input x-ref="name" x-model="form.name" placeholder="نام را وارد کنید" maxlength="80" autocomplete="off"></label>
            </div>
            <label x-show="kind==='group'">نوع حساب
                <select x-model="form.kind" :disabled="!!editing">
                    <template x-for="(label,key) in kinds" :key="key"><option :value="key" x-text="label"></option></template>
                </select>
            </label>
            <label x-show="isAccount">ماهیت حساب
                <select x-model="form.nature"><option value="debit">بدهکار</option><option value="credit">بستانکار</option><option value="both">دوماهیتی</option></select>
            </label>
            <div class="cl-pair" x-show="kind==='leaf'">
                @foreach(['detail'=>'تفصیلی شناور','center'=>'مرکز هزینه یا پروژه'] as $field=>$label)
                    <label>{{ $label }}
                        <select x-model="form.{{ $field }}"><option value="off">غیرفعال</option><option value="optional">اختیاری</option><option value="required">الزامی</option></select>
                    </label>
                @endforeach
            </div>
            <fieldset x-show="kind==='detail'||(kind==='leaf'&&form.detail!=='off')">
                <legend>گروه‌های تفصیلی مجاز</legend>
                <div class="cl-checks">
                    <template x-for="g in editableGroups" :key="g.code">
                        <label><input type="checkbox" :value="g.code" x-model="form.groups"><span x-text="g.name"></span></label>
                    </template>
                </div>
            </fieldset>
            <label x-show="kind==='center'">نوع
                <select x-model="form.kind"><option value="center">مرکز هزینه</option><option value="project">پروژه</option></select>
            </label>
            <label x-show="kind==='detail'||kind==='center'">توضیحات
                <input x-model="form.extra" placeholder="اختیاری" maxlength="96">
            </label>
            <p x-show="kind==='family'">بعد از تعریف گروه، آن را در تنظیمات معین و تفصیلی موردنظر انتخاب کنید.</p>
        </div>
        <div class="cl-body" x-show="dialog==='templates'">
            <p>معین‌های الگو به دفتر اضافه می‌شوند. حساب‌های موجود تغییری نمی‌کنند.</p>
            <div class="cl-switch">
                <template x-for="(p,k) in packs" :key="k">
                    <button type="button" :aria-pressed="pack===k" @click="pack=k" x-text="p.name"></button>
                </template>
            </div>
            <strong x-text="packs[pack].desc"></strong>
            <div class="cl-samples">
                <template x-for="a in packRows" :key="a.code">
                    <div><bdi x-text="a.code"></bdi><span x-text="a.name"></span><small x-text="additions.some(b=>b.code===a.code)?'جدید':'کد یا نام تکراری'"></small></div>
                </template>
            </div>
        </div>
        <div class="cl-body" x-show="dialog==='test'">
            <p>انتخاب‌های این ردیف با تنظیمات معین بررسی می‌شوند. سندی ثبت نمی‌شود.</p>
            <label>حساب معین
                <select :value="leaf?.code" @change="pick($event.target.value);testDetail='';testCenter='';tested=false;error=''">
                    <template x-for="a in visibleLeaves" :key="a.code">
                        <option :value="a.code" :selected="a.code===leaf?.code" x-text="a.code+' · '+a.name"></option>
                    </template>
                </select>
            </label>
            <label>تفصیلی شناور <span x-text="rule[leaf?.detail]"></span>
                <select x-model="testDetail" :disabled="leaf?.detail==='off'">
                    <option value="">بدون تفصیلی</option>
                    <template x-for="d in options" :key="d.code"><option :value="d.code" x-text="d.code+' · '+d.name"></option></template>
                </select>
            </label>
            <label>مرکز هزینه یا پروژه <span x-text="rule[leaf?.center]"></span>
                <select x-model="testCenter" :disabled="leaf?.center==='off'">
                    <option value="">بدون مرکز یا پروژه</option>
                    <template x-for="c in centers" :key="c.code"><option :value="c.code" x-text="c.code+' · '+c.name"></option></template>
                </select>
            </label>
            <div class="cl-feedback" role="status" x-show="tested">انتخاب‌ها با تنظیمات این معین سازگارند.</div>
        </div>
        <div class="cl-body" x-show="dialog==='archive'||dialog==='restore'">
            <strong x-text="leaf?.code+' · '+leaf?.name"></strong>
            <p x-text="dialog==='archive'?'این حساب از فهرست ثبت سند جدید کنار می‌رود. سوابق آن حفظ می‌شود.':'این معین دوباره برای ثبت سند قابل انتخاب می‌شود.'"></p>
        </div>
        <div class="cl-feedback error" role="alert" x-text="error" x-show="error"></div>
        <footer>
            <button type="button" class="cl-btn" @click="close()" x-text="dialog==='test'?'بستن':'انصراف'"></button>
            <button type="submit" class="cl-btn main" :disabled="busy || (dialog==='templates' && !additions.length)"
                    x-text="busy?'در حال ذخیره…':dialog==='templates'?(additions.length?'افزودن '+additions.length+' معین':'مورد جدیدی نیست'):dialog==='test'?'بررسی ردیف':dialog==='archive'?'بایگانی حساب':dialog==='restore'?'فعال‌سازی حساب':'ذخیره تغییرات'"></button>
        </footer>
    </form>
</dialog>
