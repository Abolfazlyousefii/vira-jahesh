<div class="cd-builder {{ $matrix?'cd-open':'' }}">
    @if(!$matrix)
        @php
            $canChangeAxes = !$editingId && !$variants;
            $common = $library->where('kind','attribute')->where('type','list');
            if (!$canChangeAxes) $common = $common->whereIn('name', array_column($variantFeatures, 'name'), true);
            $templates = $library->where('kind','template')->filter(fn($item)=>!empty($item->axes));
        @endphp
        <div class="vc-setup" wire:key="variant-setup">
            <div class="vd-split vc-intro">
                <div>
                    <h2>کالا چه تفاوت‌هایی دارد؟</h2>
                    <p>مثلاً برای یک قاب، «مدل گوشی» و «رنگ بدنه» را انتخاب کنید. در مرحلهٔ بعد مدل‌ها و رنگ‌های دلخواه را تیک بزنید.</p>
                </div>
                @if($canChangeAxes && $features['templates'] && $templates->isNotEmpty())
                    <select class="vc-template-select" aria-label="انتخاب الگوی آماده" wire:loading.attr="disabled"
                        @change="if ($el.value && ((!$wire.variantFeatures.length && !$wire.form.specs?.length) || confirm('ویژگی‌ها و مشخصات فعلی با الگو جایگزین شوند؟'))) {dirty=true; $wire.applyTemplate(Number($el.value))} $el.value=''">
                        <option value="">انتخاب الگوی آماده</option>
                        @foreach($templates as $item)<option value="{{ $item->id }}">{{ $item->name }}</option>@endforeach
                    </select>
                @endif
            </div>
            @if($features['library'] && $common->isNotEmpty())
                <div class="vc-common">
                    <h3>{{ $canChangeAxes?'ویژگی‌های آماده':'افزودن گزینه از فهرست مشترک' }}</h3>
                    <div class="vc-options">
                        @foreach($common as $item)
                            @php($position = array_search($item->name,array_column($variantFeatures,'name'),true))
                            @php($active = $position!==false && $canChangeAxes)
                            <button type="button" class="vc-choice" wire:key="shared-axis-{{ $item->id }}"
                                wire:click="{{ $active ? 'removeAttribute('.$position.')' : 'useAttribute('.$item->id.',\'axis\')' }}"
                                wire:loading.attr="disabled" @click="dirty=true" aria-pressed="{{ $active?'true':'false' }}"
                                @disabled($position===false && count($variantFeatures)>=8)>
                                <span class="vc-mark" aria-hidden="true">{{ $active?'✓':'+' }}</span>
                                {{ $item->name }} <small>{{ count($item->values) }}</small>
                            </button>
                        @endforeach
                    </div>
                </div>
            @endif
            @foreach($variantFeatures as $i=>$attribute)
                @php($isShared = $common->contains('name',$attribute['name']))
                <details class="vc-axis-edit" wire:key="setup-axis-{{ $i }}-{{ md5($attribute['name']) }}"
                         @if(!$isShared || $errors->has('variantFeatures.'.$i.'.*')) open @endif>
                    <summary>{{ $attribute['name'] ?: 'ویژگی جدید' }} <small>{{ $isShared?'ویرایش گزینه‌های این کالا':'ویژگی اختصاصی' }}</small></summary>
                    <div class="cd-axis">
                        <label>نام ویژگی<input wire:model="variantFeatures.{{ $i }}.name" maxlength="40" @readonly(!$canChangeAxes) placeholder="مثلاً ظرفیت">@error('variantFeatures.'.$i.'.name')<small class="cp-error">{{ $message }}</small>@enderror</label>
                        <label>گزینه‌ها <small>با ویرگول یا سطر جدید جدا کنید</small><textarea wire:model="variantFeatures.{{ $i }}.values" rows="2" placeholder="مثلاً ۶۴ گیگ، ۱۲۸ گیگ"></textarea>@error('variantFeatures.'.$i.'.values')<small class="cp-error">{{ $message }}</small>@enderror</label>
                        @if($canChangeAxes)<button class="vd-btn" type="button" wire:click="removeAttribute({{ $i }})" wire:loading.attr="disabled" aria-label="حذف ویژگی {{ $i+1 }}"><i data-lucide="trash-2"></i>حذف</button>@endif
                    </div>
                </details>
            @endforeach
            @if($canChangeAxes && count($variantFeatures)<8)
                <button type="button" class="vd-btn" wire:click="addAttribute" @click="dirty=true" wire:loading.attr="disabled"><i data-lucide="plus"></i>تعریف ویژگی جدید</button>
            @endif
            @if($variantFeatures)
                <div class="vc-next">
                    <label class="cd-default-price">قیمت پیش‌فرض هر تنوع (تومان)<input inputmode="numeric" wire:model="form.price_toman" placeholder="اختیاری"></label>
                    @if($features['matrix'])
                        <button type="button" class="vd-btn primary" wire:click="prepareMatrix" wire:loading.attr="disabled">انتخاب گزینه‌ها<i data-lucide="arrow-left"></i></button>
                    @else
                        <button type="button" class="vd-btn primary" wire:click="generateVariants" wire:loading.attr="disabled">ساخت همهٔ ترکیب‌ها<i data-lucide="arrow-left"></i></button>
                    @endif
                </div>
            @endif
        </div>
    @else
        <div wire:key="matrix-{{ $matrixRevision }}">
            <div class="vc-picker" wire:ignore x-data="catalogMatrix(@js($matrix))" x-init="initPicker()"
                 x-effect="$dispatch('catalog-selection',{count:chosen.size,ready:ready})"
                 @keydown.enter="if ($event.target.matches('input:not([type=checkbox])')) $event.preventDefault()"
                 @catalog-apply.window="apply($wire)">
                <div class="vd-split vc-intro">
                    <div>
                        <h2>انتخاب تنوع‌ها</h2>
                        <p x-show="!exact" x-text="axes.length>1?'از هر ویژگی حداقل یک گزینه را تیک بزنید.':'هر گزینهٔ انتخابی یک تنوع است.'"></p>
                        <p x-show="exact">تیک هر ترکیب را جداگانه بزنید یا بردارید.</p>
                    </div>
                    <div class="vc-method" role="group" aria-label="روش انتخاب تنوع">
                        <button type="button" :aria-pressed="!exact" @click="setExact(false)">انتخاب گروهی</button>
                        <button type="button" :aria-pressed="exact" @click="setExact(true)">انتخاب تکی</button>
                    </div>
                </div>
                <div class="vc-summary" aria-live="polite">
                    <div>
                        <strong x-text="fa(chosen.size)+' تنوع انتخاب شده'"></strong>
                        <span x-show="locked.size" x-text="fa(locked.size)+' تنوع ثبت‌شده قابل حذف نیست'"></span>
                        <span x-show="!exact && kept.size>locked.size" x-text="'ترکیب‌های جدید به '+fa(kept.size-locked.size)+' انتخاب قبلی اضافه می‌شوند. برای حذف تکی، «انتخاب تکی» را بزنید.'"></span>
                        <p x-show="nextAxis" x-text="'برای ادامه، از «'+nextAxis+'» انتخاب کنید.'"></p>
                        <p x-show="!nextAxis && chosen.size">نمونهٔ انتخاب <bdi data-number-format="latin" x-text="example"></bdi></p>
                    </div>
                    <div class="vd-actions" x-show="!exact">
                        <button class="vd-link" type="button" x-show="compact" @click="allCombinations();dirty=true" x-text="'انتخاب همهٔ '+fa(axes.reduce((n,a)=>n*a.values.length,1))+' حالت'"></button>
                        <button class="vd-link" type="button" x-show="chosen.size>locked.size || picks.some(s=>s.size)" @click="clearPicks();dirty=true">پاک کردن انتخاب‌ها</button>
                    </div>
                    <label class="vd-check" x-show="exact && !compact"><input type="checkbox" x-model="onlyChosen" @change="filter='';rowPage=0">فقط انتخاب‌شده‌ها</label>
                </div>
                <p class="vc-notice" role="status" x-show="message && !adding" x-text="message"></p>
                <div x-show="!exact" class="vc-axes">
                    <template x-for="(axis,i) in axes" :key="axis.name">
                        <section class="vc-axis" :aria-label="axis.name">
                            <div class="vc-axis-head">
                                <h3><span class="vc-no" aria-hidden="true" x-text="fa(i+1)"></span><bdi x-text="axis.name"></bdi>
                                    <small x-text="fa(picks[i].size)+' از '+fa(axis.values.length)"></small>
                                </h3>
                                <div class="vc-axis-tools">
                                    <input type="search" x-show="axis.values.length>8" x-model="queries[i]" @input="shown[i]=18"
                                        :aria-label="'جست‌وجو در '+axis.name" :placeholder="'جست‌وجوی '+axis.name+'…'">
                                    <button class="vd-link" type="button" @click="pickAll(i,true);dirty=true" :disabled="!optionsFor(i).length"
                                        x-text="queries[i]?'انتخاب نتایج':'انتخاب همه'" :aria-label="'انتخاب '+(queries[i]?'نتایج ':'همهٔ ')+axis.name"></button>
                                    <button class="vd-link" type="button" @click="pickAll(i,false);dirty=true" :disabled="!picks[i].size"
                                        x-text="queries[i]?'لغو نتایج':'لغو همه'" :aria-label="'لغو انتخاب '+axis.name"></button>
                                </div>
                            </div>
                            <div class="vc-options">
                                <template x-for="j in optionsFor(i).slice(0,shown[i])" :key="j">
                                    <button type="button" class="vc-choice" :aria-pressed="picks[i].has(j)" @click="pick(i,j);dirty=true">
                                        <span class="vc-mark" aria-hidden="true" x-text="picks[i].has(j)?'✓':''"></span>
                                        <bdi data-number-format="latin" x-text="axis.values[j]"></bdi>
                                    </button>
                                </template>
                                <span class="vc-no-results" x-show="!optionsFor(i).length">گزینه‌ای پیدا نشد.</span>
                                <button type="button" class="vd-link" x-show="optionsFor(i).length>shown[i]" @click="shown[i]+=36" x-text="'نمایش بیشتر ('+fa(optionsFor(i).length-shown[i])+')'"></button>
                                <button type="button" class="vc-new-value" :aria-label="'افزودن گزینه به '+axis.name" :aria-expanded="adding && axisIndex===i"
                                    @click="openAdd(i);$nextTick(()=>$refs.valueField?.focus())" :disabled="busy || axis.values.length>=1000">+ گزینه جدید</button>
                            </div>
                            <template x-if="adding && axisIndex===i">
                                <div class="vc-value-form" @keydown.escape.stop="if(!busy){$el.closest('section').querySelector('.vc-new-value').focus();adding=false;message=''}">
                                    <label><span x-text="'گزینهٔ جدید برای '+axis.name"></span><input x-ref="valueField" x-model="newValue" maxlength="50" @keydown.enter.prevent.stop="append($wire)" placeholder="نام گزینه"></label>
                                    <label class="vd-check" x-show="shared.includes(axis.name)"><input type="checkbox" x-model="share">همین حالا در فهرست مشترک هم ذخیره شود</label>
                                    <button class="vd-btn teal" type="button" @click="append($wire)" :disabled="busy || !newValue.trim()" x-text="share?'ذخیره و انتخاب':'افزودن و انتخاب'"></button>
                                    <button type="button" class="vd-link" @click="$el.closest('section').querySelector('.vc-new-value').focus();adding=false;message=''" :disabled="busy">انصراف</button>
                                    <small class="cp-error" role="alert" x-show="message" x-text="message"></small>
                                </div>
                            </template>
                        </section>
                    </template>
                </div>
                <template x-if="exact && (compact || onlyChosen)">
                    <div class="vd-options">
                        <div class="vd-split vd-find">
                            <input type="search" aria-label="جست‌وجوی ترکیب‌ها" x-model="filter" placeholder="جست‌وجو در ترکیب‌ها…">
                            <label class="vd-check" x-show="compact"><input type="checkbox" x-model="onlyChosen">فقط انتخاب‌شده‌ها</label>
                            <div class="vd-actions">
                                <button type="button" class="vd-link" @click="togglePoints(filteredPoints,true)">انتخاب همهٔ نتایج</button>
                                <button type="button" class="vd-link" @click="togglePoints(filteredPoints,false)">لغو انتخاب نتایج</button>
                            </div>
                        </div>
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
                                                <span class="vd-tick" aria-hidden="true" x-text="locked.has(p.join(':'))?'ثبت‌شده':chosen.has(p.join(':'))?'✓':'+'"></span>
                                                <bdi data-number-format="latin" x-text="pointName(p)"></bdi>
                                            </button>
                                        </template>
                                    </div>
                                </div>
                            </template>
                            <div class="vd-empty" x-show="!filteredPoints.length" x-text="onlyChosen && !chosen.size?'انتخابی نمانده است. برای دیدن همهٔ ترکیب‌ها، تیک «فقط انتخاب‌شده‌ها» را بردارید.':'ترکیبی با این مشخصات پیدا نشد.'"></div>
                        </div>
                    </div>
                </template>
                <template x-if="exact && !compact && !onlyChosen">
                    <div class="cd-matrix">
                        <div class="cd-row" x-show="axes.length>2">
                            <template x-for="(axis,i) in axes.slice(2)" :key="i">
                                <label><span x-text="axis.name"></span><select x-model.number="slice[i]"><template x-for="(value,j) in axis.values" :key="j"><option :value="j" x-text="value"></option></template></select></label>
                            </template>
                        </div>
                        <div class="cd-row cd-between">
                            <input type="search" x-model="filter" @input="rowPage=0" :placeholder="'جست‌وجوی '+axes[0].name+'…'" :aria-label="'جست‌وجوی '+axes[0].name">
                            <div class="cd-row">
                                <button type="button" class="vd-btn" @click="bulk(true)">انتخاب همهٔ نتایج</button>
                                <button type="button" class="vd-btn" @click="bulk(false)">لغو انتخاب نتایج</button>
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
                                    <button type="button" class="vd-btn" @click="step(which,-1)" :disabled="!page(which)">قبلی</button>
                                    <small x-text="(which==='row'?'سطر':'ستون')+' · '+fa(page(which)+1)+' از '+fa(pageCount(which))"></small>
                                    <button type="button" class="vd-btn" @click="step(which,1)" :disabled="page(which)+1>=pageCount(which)">بعدی</button>
                                </div>
                            </template>
                        </div>
                    </div>
                </template>
                <div class="vc-next">
                    <button class="vd-link" type="button" :disabled="busy" @click="editAxes($wire)"><i data-lucide="sliders-horizontal"></i>تغییر ویژگی‌ها</button>
                    <button type="button" class="vd-btn primary" :disabled="!ready" @click="apply($wire)">
                        <span x-text="busy?'لطفاً صبر کنید…':'قیمت‌گذاری'+(chosen.size?' '+fa(chosen.size)+' تنوع':'')"></span><i data-lucide="arrow-left"></i>
                    </button>
                </div>
                <details class="vd-extra" @toggle="if($el.open) searchSources($wire)">
                    <summary>کپی انتخاب‌ها از کالای دیگر</summary>
                    <div class="cd-row">
                        <input type="search" placeholder="نام یا کد محصول…" aria-label="جست‌وجوی کالای مبدأ" x-model="term" @input.debounce.300ms="searchSources($wire)">
                        <select x-model="source" aria-label="کالای مبدأ"><option value="">انتخاب محصول</option><template x-for="item in sources" :key="item.id"><option :value="item.id" x-text="item.name+' · '+(item.sku??'')"></option></template></select>
                        <button type="button" class="vd-btn" @click="copy($wire)" :disabled="!source || busy">کپی انتخاب‌ها</button>
                    </div>
                    <p>فقط ترکیب‌های مشترک اضافه می‌شوند. قیمت، بارکد و موجودی کپی نمی‌شوند.</p>
                </details>
            </div>
        </div>
    @endif
    @error('variantFeatures')<p class="cp-error" role="alert">{{ $message }}</p>@enderror
</div>
