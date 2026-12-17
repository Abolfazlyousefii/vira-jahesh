<div id="chart-lab" dir="rtl" wire:ignore x-data="viraChart(@js($chartData), @js($canConfigure))" x-cloak :aria-busy="busy"
         @keydown.window="if ($event.key === '/' && !dialog && tab==='chart' && !['INPUT','TEXTAREA','SELECT'].includes($event.target.tagName)) { $event.preventDefault(); $refs.lookup.focus() }">
        <header class="cl-hero">
            <div class="cl-title">
                <span class="cl-brand"><i data-lucide="list-tree"></i></span>
                <div>
                    <div class="cl-line"><h1>کدینگ حساب‌ها</h1>@unless($canConfigure)<span class="cl-demo">فقط مشاهده</span>@endunless</div>
                    <p>ساختار مشترک حساب‌ها در همهٔ سال‌های مالی</p>
                </div>
            </div>
            <div class="cl-actions">
                <button x-show="archiveCount" class="cl-btn" :aria-pressed="archived" @click="archived=!archived;if(!archived && leaf && !leaf.active)pick(parent.code)">
                    <i data-lucide="layers"></i><span x-text="(archived?'فقط فعال‌ها':'نمایش بایگانی')+' · '+archiveCount"></span>
                </button>
                @if($canConfigure)
                <button class="cl-btn" @click="show('templates')"><i data-lucide="layers"></i>الگوهای آماده</button>
                <button class="cl-btn main" x-show="tab!=='defaults'" @click="openEditor(tab==='chart'?(parent?'leaf':'parent'):tab==='details'?'detail':'center')">
                    <i data-lucide="plus"></i><span x-text="tab==='chart'?'افزودن حساب':tab==='details'?'تفصیلی جدید':'تعریف جدید'"></span>
                </button>
                @endif
            </div>
        </header>
        <nav class="cl-tabs" aria-label="بخش‌های کدینگ">
            @foreach([['chart','list-tree','ساختار حساب‌ها'],['details','users','تفصیلی‌های شناور'],['centers','building-2','مراکز هزینه و پروژه‌ها'],['defaults','sliders-horizontal','حساب‌های پیش‌فرض']] as [$id,$icon,$label])
                <button :aria-current="tab==='{{ $id }}'?'page':null" @click="navigate('{{ $id }}')"><i data-lucide="{{ $icon }}"></i>{{ $label }}</button>
            @endforeach
        </nav>

        <div x-show="error && !dialog" class="cl-feedback error" role="alert" x-text="error"></div>
        <section class="cl-board" x-show="tab==='chart'" aria-label="ساختار حساب‌ها">
            <div class="cl-tools">
                <div class="cl-lookup" @click.outside="query=''" @keydown.escape.stop="query=''" @focusout="if (!$el.contains($event.relatedTarget)) query=''">
                    <div class="cl-field">
                        <i data-lucide="search"></i>
                        <input type="text" x-ref="lookup" x-model="query" @input="cursor=0" placeholder="جست‌وجوی نام یا کد حساب و تفصیلی…"
                               aria-label="جست‌وجوی حساب" autocomplete="off" role="combobox" aria-controls="cl-hits" :aria-expanded="!!query.trim()"
                               :aria-activedescendant="query && searchHits.length?'cl-hit-'+cursor:null"
                               @keydown.down.prevent="step(1)" @keydown.up.prevent="step(-1)" @keydown.enter.prevent="pickResult()">
                        <kbd x-show="!query">/</kbd>
                        <button class="cl-small" x-show="query" @click="query='';$refs.lookup.focus()" aria-label="پاک کردن جست‌وجو"><i data-lucide="x"></i></button>
                    </div>
                    <div id="cl-hits" class="cl-results" role="listbox" x-show="query.trim()">
                        <template x-for="(row,i) in searchHits" :key="row.level+'-'+row.code">
                            <button role="option" :id="'cl-hit-'+i" :aria-selected="cursor===i" @mousedown.prevent @click="visit(row)">
                                <bdi x-text="row.code"></bdi>
                                <span><strong x-text="row.name"></strong><small x-text="row.parent?names(at(row.parent)):row.extra"></small></span>
                                <small x-text="types[row.level]"></small>
                            </button>
                        </template>
                        <p x-show="query && !searchHits.length" class="cl-blank">نتیجه‌ای پیدا نشد. نام یا کد دیگری وارد کنید.</p>
                    </div>
                </div>
                <div class="cl-meta">
                    <span><b x-text="visibleLeaves.length"></b> معین</span>
                    <span><b x-text="details.length"></b> تفصیلی</span>
                </div>
                <button class="cl-btn soft" :disabled="!leaf?.active" @click="show('test')"><i data-lucide="clipboard-check"></i>آزمون ردیف سند</button>
            </div>
            <nav class="cl-steps" aria-label="سطح جاری">
                @foreach(['گروه','کل','معین','تفصیلی'] as $i=>$label)
                    <button @click="clearColumn();level={{ $i }}" :aria-current="level==={{ $i }}?'step':null">
                        {{ $label }}<strong x-text="selected[{{ $i }}]?.name||'—'"></strong>
                    </button>
                @endforeach
            </nav>
            <div class="cl-grid">
                @foreach([['group','گروه حساب'],['parent','حساب کل'],['leaf','حساب معین'],['detail','تفصیلی شناور']] as $i=>[$key,$heading])
                    <section class="cl-col" :class="{'current':level==={{ $i }}}" aria-label="{{ $heading }}">
                        <div class="cl-col-head" x-show="column!=={{ $i }}">
                            <h2>{{ $heading }}</h2><span x-text="rows({{ $i }}).length"></span>
                            <button class="cl-small" title="جست‌وجو در {{ $heading }}" aria-label="جست‌وجو در {{ $heading }}"
                                    x-ref="filter{{ $i }}" :disabled="!rows({{ $i }}).length" @click="filterColumn({{ $i }})"><i data-lucide="search"></i></button>
                            @if($canConfigure)
                            <button class="cl-small" title="ویرایش {{ $heading }}" aria-label="ویرایش {{ $heading }}"
                                    :disabled="!selected[{{ $i }}] || selected[{{ $i }}]?.party || selected[{{ $i }}]?.active===false" @click="openEditor('{{ $key }}',selected[{{ $i }}])"><i data-lucide="pencil"></i></button>
                            <button class="cl-small" title="افزودن {{ $heading }}" aria-label="افزودن {{ $heading }}"
                                    @if($i===3) :disabled="!leaf?.active || !availableGroups.length"
                                    @elseif($i>0) :disabled="!selected[{{ $i-1 }}]" @endif
                                    @click="openEditor('{{ $key }}')"><i data-lucide="plus"></i></button>
                            @endif
                        </div>
                        <div class="cl-col-head cl-filter" x-show="column==={{ $i }}"
                             @keydown.escape.stop.prevent="clearColumn();$nextTick(()=>$refs.filter{{ $i }}.focus())">
                            <input type="text" x-model="columnQuery" aria-label="فیلتر {{ $heading }}" placeholder="نام یا کد {{ $heading }}"
                                   @keydown.enter.prevent="if (filtered({{ $i }}).length) choose({{ $i }},filtered({{ $i }})[0])"
                                   @keydown.down.prevent="$el.parentElement.nextElementSibling.querySelector('.cl-choice')?.focus()">
                            <button class="cl-small" aria-label="بستن فیلتر {{ $heading }}" @click="clearColumn();$nextTick(()=>$refs.filter{{ $i }}.focus())"><i data-lucide="x"></i></button>
                        </div>
                        <div class="cl-list" @keydown.down.prevent="focusRow($event,1)" @keydown.up.prevent="focusRow($event,-1)">
                            <template x-for="row in {{ $i === 3 ? 'displayedOptions' : 'filtered('.$i.')' }}" :key="row.code">
                                <button class="cl-choice" :aria-pressed="path[{{ $i }}]===row.code" @click="choose({{ $i }},row)">
                                    <bdi x-text="row.code"></bdi><span x-text="row.name+(row.active===false?' · بایگانی':'')"></span>
                                    @if($i===3)
                                        <svg x-show="path[3]===row.code" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M4 12l5 5L20 6"/></svg>
                                    @else
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m15 6-6 6 6 6"/></svg>
                                    @endif
                                </button>
                            </template>
                            @if($i===3)
                                <button class="cl-btn cl-more" x-show="filtered(3).length > optionsLimit" @click="optionsLimit+=40">نمایش بیشتر</button>
                            @endif
                            <div class="cl-blank" x-show="column==={{ $i }} && !filtered({{ $i }}).length">
                                <p>موردی پیدا نشد.</p>
                                <button class="cl-link" @click="filterColumn({{ $i }})">پاک کردن فیلتر</button>
                            </div>
                            <div class="cl-blank" x-show="!rows({{ $i }}).length">
                                <i data-lucide="layers"></i>
                                @if($i===3)
                                    <p x-text="!leaf?'ابتدا حساب معین را انتخاب کنید.':leaf.detail==='off'?'این معین تفصیلی ندارد.':!canPickParty && leaf.groups.includes('party')?'نمایش فهرست اشخاص به مجوز ثبت سند نیاز دارد.':'تفصیلی سازگار تعریف نشده است.'"></p>
                                    @if($canConfigure)<button class="cl-link" x-show="leaf?.active && availableGroups.length" @click="openEditor('detail')">تعریف تفصیلی</button>@endif
                                @else
                                    <p>هنوز {{ $heading }} تعریف نشده است.</p>
                                    @if($canConfigure)<button class="cl-link" @if($i>0) x-show="selected[{{ $i-1 }}]" @endif @click="openEditor('{{ $key }}')">افزودن {{ $heading }}</button>@endif
                                @endif
                            </div>
                        </div>
                    </section>
                @endforeach
            </div>
            <div class="cl-inspector" x-show="leaf" aria-live="polite">
                <div class="cl-focus"><span class="cl-emblem"><i data-lucide="book-open"></i></span>
                    <div><small>معین انتخاب‌شده</small><strong><bdi x-text="leaf?.code"></bdi> · <span x-text="leaf?.name"></span></strong></div>
                </div>
                <div><small>ماهیت حساب</small><strong x-text="signs[leaf?.nature]"></strong></div>
                <div><small>تفصیلی شناور</small><strong x-text="(familyNames(leaf?.groups)||'') + (leaf?.groups.length?' · ':'') + (rule[leaf?.detail]||'')"></strong></div>
                <div><small>مرکز هزینه یا پروژه</small><strong x-text="rule[leaf?.center]"></strong></div>
                @if($canConfigure)
                    <div class="cl-actions">
                        <button class="cl-link" @click="show(leaf.active?'archive':'restore')" x-text="leaf?.active?'بایگانی':'فعال‌سازی'"></button>
                        <button class="cl-btn" x-show="leaf?.active" @click="openEditor('leaf',leaf)"><i data-lucide="pencil"></i>ویرایش معین</button>
                    </div>
                @endif
            </div>
        </section>

        @include('accounting::chart.directories')
        @include('accounting::chart.dialog')
        <div class="cl-toast" role="status" x-show="notice" x-transition.opacity><i data-lucide="check-circle-2"></i><span x-text="notice"></span></div>
    </div>
