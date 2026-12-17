<section class="cl-board" x-show="tab==='details'||tab==='centers'" aria-label="فهرست اطلاعات پایه">
    <div class="cl-tools">
        <label class="cl-field">
            <i data-lucide="search"></i>
            <input type="search" aria-label="جست‌وجو در فهرست" x-model="term" placeholder="جست‌وجوی کد، نام یا توضیح…" autocomplete="off">
        </label>
        <select x-show="tab==='details'" x-model="family" aria-label="گروه تفصیلی">
            <option value="all">همه گروه‌ها</option>
            <template x-for="f in families" :key="f.code"><option :value="f.code" x-text="f.name"></option></template>
        </select>
        <select x-show="tab==='centers'" x-model="filter" aria-label="نوع مرکز">
            <option value="all">همه موارد</option><option value="center">مراکز هزینه</option><option value="project">پروژه‌ها</option>
        </select>
        @if($canConfigure)<button class="cl-btn soft" x-show="tab==='details'" @click="openEditor('family')"><i data-lucide="plus"></i>گروه تفصیلی</button>@endif
    </div>
    <div class="cl-directory" x-show="tab==='details'">
        <div class="cl-row cl-heading"><span>کد و نام تفصیلی</span><span>گروه‌های تفصیلی</span><span>معین‌های مرتبط</span>@if($canConfigure)<span>عملیات</span>@endif</div>
        <template x-for="d in displayedDetails" :key="d.code">
            <div class="cl-row">
                <div><strong><bdi x-text="d.code"></bdi> · <span x-text="d.name"></span></strong><small x-text="d.extra"></small></div>
                <div class="cl-tags">
                    <template x-for="g in d.groups" :key="g"><span class="cl-tag" x-text="familyNames([g])"></span></template>
                </div>
                <div class="cl-tags">
                    <template x-for="a in forDetail(d)" :key="a.code">
                        <button class="cl-link" @click="visit(a);chooseDetail(d.code)" x-text="a.name"></button>
                    </template>
                    <small x-show="!forDetail(d).length">بدون معین مرتبط</small>
                </div>
                @if($canConfigure)<button x-show="!d.party" class="cl-small" :aria-label="'ویرایش '+d.name" title="ویرایش" @click="openEditor('detail',d)">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M4 16 17 3l4 4L8 20l-5 1zM14 6l4 4"/></svg>
                </button>@endif
            </div>
        </template>
        <button class="cl-btn cl-more" x-show="familyRows.length > directoryLimit" @click="directoryLimit+=40">نمایش بیشتر</button>
    </div>
    <div class="cl-directory" x-show="tab==='centers'">
        <div class="cl-row cl-heading"><span>کد و نام</span><span>نوع</span><span>توضیحات</span>@if($canConfigure)<span>عملیات</span>@endif</div>
        <template x-for="c in centerRows" :key="c.code">
            <div class="cl-row">
                <strong><bdi x-text="c.code"></bdi> · <span x-text="c.name"></span></strong>
                <div><span class="cl-tag" :class="{project:c.kind==='project'}" x-text="c.kind==='center'?'مرکز هزینه':'پروژه'"></span></div>
                <p x-text="c.extra||'—'"></p>
                @if($canConfigure)<button class="cl-small" :aria-label="'ویرایش '+c.name" title="ویرایش" @click="openEditor('center',c)">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M4 16 17 3l4 4L8 20l-5 1zM14 6l4 4"/></svg>
                </button>@endif
            </div>
        </template>
    </div>
    <div class="cl-blank" x-show="!(tab==='details'?familyRows:centerRows).length">
        <i data-lucide="search"></i><p>موردی با این مشخصات پیدا نشد.</p>
        <button class="cl-link" @click="term='';family='all';filter='all'">نمایش همه</button>
    </div>
</section>
<section class="cl-board" x-show="tab==='defaults'" aria-label="حساب‌های پیش‌فرض">
    <div class="cl-tools">
        <p>قواعد اختصاصی بر پیش‌فرض‌های دفتر اولویت دارند. اسناد قبلی تغییر نمی‌کنند.</p>
        @if($canConfigure)
            <a class="cl-btn cl-line" href="{{ route('panel.accounting.rules') }}" @click="if(changed && !confirm('از تغییرات ذخیره‌نشده خارج می‌شوید؟')) $event.preventDefault()">
                <i data-lucide="sliders-horizontal"></i>قواعد صدور سند
            </a>
        @endif
        @if($canConfigure)<button class="cl-btn" :disabled="!changed||busy" @click="restoreMap()">لغو تغییرات</button>
        <button class="cl-btn main" :disabled="!changed||busy" @click="saveMap()"><i data-lucide="save"></i><span x-text="busy?'در حال ذخیره…':'ذخیره تغییرات'"></span></button>@endif
    </div>
    <div class="cl-row cl-map cl-heading"><span>کاربرد</span><span>ماهیت</span><span>حساب معین</span></div>
    <template x-for="d in defaults" :key="d.key">
        <div class="cl-row cl-map">
            <div><strong x-text="d.title"></strong><small x-text="d.area"></small></div>
            <div><span class="cl-tag" x-text="signs[d.nature]"></span></div>
            <select @disabled(!$canConfigure) :aria-label="d.title" :disabled="!canConfigure || busy" x-model="mapping[d.key]">
                <template x-for="a in allowedFor(d.key)" :key="a.code">
                    <option :value="a.code" x-text="a.code+' · '+a.name"></option>
                </template>
            </select>
        </div>
    </template>
</section>
