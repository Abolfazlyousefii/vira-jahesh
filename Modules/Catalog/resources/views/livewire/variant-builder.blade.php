<div class="cd-builder {{ $matrix?'cd-open':'' }}">
    @if(!$matrix)
        <div class="cd-row cd-between">
            <div><h3>ویژگی‌های تنوع‌ساز</h3><p>{{ $templateName ? 'بر اساس الگوی «'.$templateName.'»' : 'برای هر ترکیب انتخابی، یک کد و موجودی مستقل خواهید داشت.' }}</p></div>
            @if($features['library'] && $library->where('type','list')->isNotEmpty())
                <select aria-label="فراخوانی ویژگی مشترک" @change="if($el.value) $wire.useAttribute(Number($el.value),'axis'); $el.value=''">
                    <option value="">فراخوانی ویژگی مشترک</option>
                    @foreach($library->where('type','list') as $a)
                        @if((!$editingId && !$variants)||in_array($a->name,array_column($variantFeatures,'name'),true))
                            <option value="{{ $a->id }}">{{ $a->name }} · {{ count($a->values) }} مقدار</option>
                        @endif
                    @endforeach
                </select>
            @endif
        </div>
        @foreach($variantFeatures as $i=>$attribute)
            <div class="cd-axis" wire:key="axis-{{ $i }}">
                <label>نام ویژگی {{ $i+1 }}<input wire:model="variantFeatures.{{ $i }}.name" maxlength="40" @readonly($editingId||$variants) placeholder="عنوان دلخواه">@error('variantFeatures.'.$i.'.name')<small class="cp-error">{{ $message }}</small>@enderror</label>
                <label>مقادیر <small>با ویرگول یا سطر جدید</small><textarea wire:model="variantFeatures.{{ $i }}.values" rows="2" placeholder="مقادیر قابل انتخاب"></textarea>@error('variantFeatures.'.$i.'.values')<small class="cp-error">{{ $message }}</small>@enderror</label>
                @unless($editingId || $variants)<button class="cp-button" type="button" wire:click="removeAttribute({{ $i }})" aria-label="حذف ویژگی {{ $i+1 }}"><i data-lucide="x"></i></button>@endunless
            </div>
        @endforeach
        <div class="cd-row cd-between">
            @if(!$editingId && !$variants && count($variantFeatures)<8)
                <button type="button" class="cp-button" wire:click="addAttribute"><i data-lucide="plus"></i>افزودن ویژگی اختصاصی</button>
            @endif
            @if($variantFeatures)
                <label class="cd-default-price">قیمت پیش‌فرض تنوع جدید (تومان)<input inputmode="numeric" wire:model="form.price_toman" placeholder="اختیاری"></label>
                <div class="cd-row">
                    @if($features['matrix'])<button type="button" class="cp-button cp-primary" wire:click="prepareMatrix"><i data-lucide="layers-2"></i>انتخاب ترکیب‌ها</button>@endif
                    <button type="button" class="cp-button cp-soft" wire:click="generateVariants">ساخت همهٔ ترکیب‌ها</button>
                </div>
            @endif
        </div>
        <p>تغییر مقادیر اینجا فقط روی همین محصول اثر دارد. حداکثر ۸ ویژگی و ۱۰۰۰ تنوع را می‌توانید ثبت کنید.</p>
    @else
        <div wire:key="matrix-{{ $matrixRevision }}">
            <div wire:ignore x-data="catalogMatrix(@js($matrix))" x-init="startGroups()" @keydown.enter.prevent @catalog-apply.window="if (chosen.size && !busy) apply($wire)">
                <template x-if="compact">
                    <div class="vd-options">
                        <div class="vd-split">
                            <div><h2>ترکیب‌های کالا</h2><p>برای انتخاب گروهی، عنوان هر ردیف را بزنید. ترکیب‌های ثبت‌شده حفظ می‌شوند.</p></div>
                            <button type="button" class="vd-btn primary" @click="apply($wire)" :disabled="!chosen.size || busy">قیمت‌گذاری <span x-text="fa(chosen.size)+' قلم'"></span><i data-lucide="arrow-left"></i></button>
                        </div>
                        <div class="vd-axes">
                            <template x-for="axis in axes" :key="axis.name">
                                <span><b x-text="axis.name"></b><small x-text="fa(axis.values.length)+' مقدار'"></small></span>
                            </template>
                            <button type="button" class="vd-link" :disabled="busy" @click="$wire.closeMatrix()">ویرایش ویژگی‌ها</button>
                        </div>
                        <details class="vd-extra">
                            <summary>افزودن مقدار تازه</summary>
                            <div class="vd-values">
                        <label>ویژگی<select x-model.number="axisIndex" @change="share=false"><template x-for="(axis,i) in axes" :key="i"><option :value="i" x-text="axis.name"></option></template></select></label>
                        <label>مقدار جدید<input x-model="newValue" maxlength="50" @keydown.enter.prevent="append($wire)" placeholder="یک مقدار وارد کنید"></label>
                        <label class="cd-check" x-show="shared.includes(axes[axisIndex]?.name)"><input type="checkbox" x-model="share">ذخیره در فهرست مشترک</label>
                        <button class="cp-button cp-soft" type="button" @click="append($wire)" :disabled="busy || !newValue.trim()" x-text="share?'ذخیره و افزودن':'افزودن به این کالا'"></button>
                        <p x-text="share?'مقدار بلافاصله در تنظیمات مجموعه ذخیره می‌شود.':'این مقدار فقط برای همین محصول است.'"></p>
                            </div>
                        </details>
                        <div class="vd-split vd-find">
                            <input type="search" aria-label="جست‌وجوی ترکیب‌ها" x-model.debounce.120ms="filter" placeholder="جست‌وجو در ترکیب‌ها…">
                            <div class="vd-actions">
                                <button type="button" class="vd-link" @click="togglePoints(filteredPoints,true)">انتخاب همهٔ نتایج</button>
                                <button type="button" class="vd-link" @click="togglePoints(filteredPoints,false)">لغو انتخاب نتایج</button>
                            </div>
                        </div>
                        <p class="vd-count" aria-live="polite" x-text="fa(chosen.size)+' از '+fa(axes.reduce((n,a)=>n*a.values.length,1))+' ترکیب انتخاب شده'"></p>
                        <p role="status" x-show="message" x-text="message"></p>
                        <div class="vd-groups">
                            <template x-for="g in groups" :key="g.label">
                                <div class="vd-combo">
                                    <button type="button" class="vd-group" :aria-pressed="g.points.every(p=>chosen.has(p.join(':')))" @click="togglePoints(g.points,!g.points.every(p=>chosen.has(p.join(':'))))">
                                        <bdi data-number-format="latin" x-text="g.label"></bdi>
                                        <small x-text="fa(g.points.filter(p=>chosen.has(p.join(':'))).length)+' از '+fa(g.points.length)"></small>
                                    </button>
                                    <div class="vd-picks">
                                        <template x-for="p in g.points" :key="p.join(':')">
                                            <button type="button" :disabled="locked.has(p.join(':'))" :aria-label="g.label+' / '+pointName(p)" :aria-pressed="chosen.has(p.join(':'))" @click="togglePoints([p],!chosen.has(p.join(':')))">
                                                <span class="vd-tick" aria-hidden="true" x-text="chosen.has(p.join(':'))?'✓':'+'"></span>
                                                <bdi data-number-format="latin" x-text="pointName(p)"></bdi>
                                            </button>
                                        </template>
                                    </div>
                                </div>
                            </template>
                            <div class="vd-empty" x-show="!filteredPoints.length">ترکیبی با این مشخصات پیدا نشد.</div>
                        </div>
                <details class="vd-extra" @toggle="if($el.open) searchSources($wire)">
                    <summary>کپی انتخاب‌ها از کالای دیگر</summary>
                    <div class="cd-row">
                        <input type="search" placeholder="نام یا کد محصول…" aria-label="جست‌وجوی کالای مبدأ" x-model="term" @input.debounce.300ms="searchSources($wire)">
                        <select x-model="source" aria-label="کالای مبدأ"><option value="">انتخاب محصول</option><template x-for="item in sources" :key="item.id"><option :value="item.id" x-text="item.name+' · '+(item.sku??'')"></option></template></select>
                        <button type="button" class="cp-button" @click="copy($wire)" :disabled="!source">کپی انتخاب‌ها</button>
                    </div>
                    <p>فقط ترکیب‌های مشترک اضافه می‌شوند. قیمت، بارکد و موجودی کپی نمی‌شوند.</p>
                </details>
                    </div>
                </template>
                <template x-if="!compact">
                    <div class="cd-matrix-layout">
                <aside class="cd-rail">
                    <div><h3>{{ $templateName?:'ویژگی‌های محصول' }}</h3>
                    @if($form['category']??'')<p>{{ $form['category'] }}</p>@endif
                    <div class="cd-chips"><template x-for="(axis,i) in axes" :key="i"><span x-text="axis.name+' · '+fa(axis.values.length)"></span></template></div>
                    </div>
                    <details x-init="$el.open = window.innerWidth > 1150">
                        <summary>افزودن مقدار تازه</summary>
                        <label>ویژگی<select x-model.number="axisIndex" @change="share=false"><template x-for="(axis,i) in axes" :key="i"><option :value="i" x-text="axis.name"></option></template></select></label>
                        <label>مقدار جدید<input x-model="newValue" maxlength="50" @keydown.enter.prevent="append($wire)" placeholder="یک مقدار وارد کنید"></label>
                        <label class="cd-check" x-show="shared.includes(axes[axisIndex]?.name)"><input type="checkbox" x-model="share">ذخیره در فهرست مشترک</label>
                        <button class="cp-button cp-soft" type="button" @click="append($wire)" :disabled="busy || !newValue.trim()" x-text="share?'ذخیره و افزودن':'افزودن به این کالا'"></button>
                        <p x-text="share?'مقدار بلافاصله در تنظیمات مجموعه ذخیره می‌شود.':'این مقدار فقط برای همین محصول است.'"></p>
                    </details>
                    <p class="cd-warning" role="status" x-show="message" x-text="message"></p>
                </aside>
                <div class="cd-matrix">
                <div class="cd-row cd-between">
                    <div><h3>ترکیب‌های {{ $form['name']?:'محصول' }}</h3><p>برای انتخاب گروهی، عنوان سطر یا ستون را بزنید. ترکیب‌های ثبت‌شده قفل هستند.</p></div>
                    <button type="button" class="cp-button" @click="$wire.closeMatrix()">بازگشت به ویژگی‌ها</button>
                </div>
                <div class="cd-row" x-show="axes.length>2">
                    <template x-for="(axis,i) in axes.slice(2)" :key="i">
                        <label><span x-text="axis.name"></span><select x-model.number="slice[i]"><template x-for="(value,j) in axis.values" :key="j"><option :value="j" x-text="value"></option></template></select></label>
                    </template>
                </div>
                <div class="cd-row cd-between">
                    <input type="search" x-model="filter" @input="rowPage=0" :placeholder="'جست‌وجوی '+axes[0].name+'…'" :aria-label="'جست‌وجوی '+axes[0].name">
                    <div class="cd-row">
                        <button type="button" class="cp-button" @click="bulk(true)">انتخاب همهٔ نتایج</button>
                        <button type="button" class="cp-button" @click="bulk(false)">لغو انتخاب نتایج</button>
                    </div>
                </div>
                <p class="cd-scroll-help" x-show="width>2">برای دیدن ستون‌های بیشتر، جدول را به طرفین بکشید.</p>
                <div class="cd-scroll" tabindex="0" aria-label="جدول ترکیب‌ها">
                    <table>
                        <thead><tr><th x-text="axes[0].name+(axes[1]?' / '+axes[1].name:'')"></th>
                            <template x-for="c in columns" :key="c"><th><button type="button" @click="toggleGroup(null,c)" data-number-format="latin" x-text="axes[1]?.values[c]??'انتخاب'"></button></th></template>
                        </tr></thead>
                        <tbody><template x-for="r in rows" :key="r"><tr>
                            <th><button type="button" @click="toggleGroup(r,null)" data-number-format="latin" x-text="axes[0].values[r]"></button></th>
                            <template x-for="c in columns" :key="c"><td :class="{'cd-on':chosen.has(key(r,c))}">
                                <label><input type="checkbox" :aria-label="labelFor(r,c)" :checked="chosen.has(key(r,c))" :disabled="locked.has(key(r,c))" @change="change(key(r,c),$event.target)"></label>
                            </td></template>
                        </tr></template></tbody>
                    </table>
                    <p x-show="!rows.length">مقداری با این عبارت پیدا نشد.</p>
                </div>
                <div class="cd-row cd-between">
                    <template x-for="which in ['row','col']" :key="which">
                        <div class="cd-row" x-show="pageCount(which)>1">
                            <button type="button" class="cp-button" @click="step(which,-1)" :disabled="!page(which)">قبلی</button>
                            <small x-text="(which==='row'?'سطر':'ستون')+' · '+fa(page(which)+1)+' از '+fa(pageCount(which))"></small>
                            <button type="button" class="cp-button" @click="step(which,1)" :disabled="page(which)+1>=pageCount(which)">بعدی</button>
                        </div>
                    </template>
                </div>
                <details @toggle="if($el.open) searchSources($wire)">
                    <summary>کپی انتخاب‌ها از کالای دیگر</summary>
                    <div class="cd-row">
                        <input type="search" placeholder="نام یا کد محصول…" aria-label="جست‌وجوی کالای مبدأ" x-model="term" @input.debounce.300ms="searchSources($wire)">
                        <select x-model="source" aria-label="کالای مبدأ"><option value="">انتخاب محصول</option><template x-for="item in sources" :key="item.id"><option :value="item.id" x-text="item.name+' · '+(item.sku??'')"></option></template></select>
                        <button type="button" class="cp-button" @click="copy($wire)" :disabled="!source">کپی انتخاب‌ها</button>
                    </div>
                    <p>فقط ترکیب‌های مشترک اضافه می‌شوند. قیمت، بارکد و موجودی کپی نمی‌شوند.</p>
                </details>
                <div class="cd-row cd-between cd-total">
                    <div><strong aria-live="polite" x-text="fa(chosen.size)+' ترکیب انتخاب شده'"></strong><p x-text="fa(matches.length*width)+' ترکیب در این نما · حداکثر ۱۰۰۰ تنوع برای این کالا'"></p></div>
                    <button class="cp-button cp-primary" type="button" @click="apply($wire)" :disabled="busy || !chosen.size" x-text="busy?'در حال آماده‌سازی…':'پیش‌نمایش تنوع‌ها'"></button>
                </div>
                </div>
            </div>
                </template>
            </div>
        </div>
    @endif
    @error('variantFeatures')<p class="cp-error" role="alert">{{ $message }}</p>@enderror
</div>
