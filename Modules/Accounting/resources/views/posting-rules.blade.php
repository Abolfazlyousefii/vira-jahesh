@use('Modules\Accounting\Actions\PostingRules')
@use('Modules\Accounting\Actions\Ledger')
@php
    [$title,$family,$methods]=PostingRules::OPERATIONS[$operation];
    $prepared=in_array($operation,PostingRules::PREPARED,true);
    $active=(bool) $current?->enabled;
    $saleSimulation=$active && !PostingRules::approved($current);
    $money=Ledger::formatAmount(...);
    $icons=['receipt'=>'arrow-down-left','payment'=>'arrow-up-right','clear_in'=>'book-open-check','clear_out'=>'book-open-text','expense'=>'receipt-text','load'=>'wallet','refund'=>'rotate-ccw','sale'=>'file-text','purchase'=>'clipboard-list','cost'=>'scale'];
    $labels=PostingRules::TITLES;
@endphp
<div class="v-workspace v-unified-workspace acct arules" dir="rtl"
     x-data="{query:'', changed:false, stale:false, past:@js((bool)$historyVersion), matches(name){return name.includes(this.query.trim())}, leave(){return !this.changed || confirm('تغییرات ذخیره نشده‌اند. از این قاعده خارج می‌شوید؟')}}"
     @rule-loaded="changed=false; stale=false; past=false"
     @rule-previewed="stale=false; $nextTick(()=>$refs.review?.focus())"
     @keydown.escape="if(past){past=false;$nextTick(()=>$refs.history?.focus())}">
    <header class="ar-heading">
        <div class="ar-title">
            <span class="ar-symbol"><i data-lucide="sliders-horizontal" aria-hidden="true"></i></span>
            <div><h1>قواعد صدور سند</h1><p>تنظیم حساب‌های بدهکار و بستانکار برای ثبت خودکار</p></div>
        </div>
        <a class="ar-btn" href="{{ route('panel.accounting',['tab'=>'chart']) }}" @click="if(!leave()) $event.preventDefault()"><i data-lucide="list-tree"></i>کدینگ حساب‌ها</a>
    </header>
    @if(!$ready)
        <section class="ar-panel ar-blank"><h2>دفتر هنوز راه‌اندازی نشده است</h2><p>برای انتخاب معین‌ها ابتدا سال مالی را در دفتر حسابداری تعریف کنید.</p>
            <a class="ar-btn ar-main" href="{{ route('panel.accounting') }}">تعریف سال مالی</a>
        </section>
    @else
    <div class="ar-layout">
        <aside class="ar-panel ar-side" aria-label="انتخاب عملیات">
            <div class="ar-sidehead">
                <h2>نوع عملیات <span>{{ count(PostingRules::OPERATIONS) }}</span></h2>
                <label class="ar-search"><i data-lucide="search"></i><input aria-label="جست‌وجوی عملیات" type="search" placeholder="جست‌وجوی عملیات…" x-model="query"></label>
            </div>
            <div class="ar-operations">
                @foreach(collect(PostingRules::OPERATIONS)->groupBy(fn($v)=>$v[1],true) as $group=>$ops)
                    <div x-show="matches(@js($ops->pluck(0)->implode(' ')))" wire:key="ar-group-{{ $loop->index }}">
                        <h3>{{ $group }}</h3>
                        @foreach($ops as $key=>[$name])
                            <button type="button" wire:key="ar-op-{{ $key }}" x-show="matches(@js($name))"
                                    @click="if(leave()) {query=''; $wire.choose('{{ $key }}')}" @if($key===$operation) aria-current="true" @endif>
                                <i data-lucide="{{ $icons[$key] }}"></i><span>{{ $name }}</span>
                                @if($versions->get($key)?->enabled && PostingRules::approved($versions->get($key)))<span class="ar-dot" title="قاعدهٔ اختصاصی" aria-label="قاعدهٔ اختصاصی"></span>@endif
                                <i data-lucide="chevron-left"></i>
                            </button>
                        @endforeach
                    </div>
                @endforeach
                <p class="ar-empty" x-cloak x-show="!@js(array_column(PostingRules::OPERATIONS,0)).some(item=>matches(item))">عملیاتی پیدا نشد.</p>
            </div>
            <label class="ar-mobile">نوع عملیات
                <select @change="if(leave()) $wire.choose($el.value); else $el.value=$wire.operation" aria-label="نوع عملیات" wire:key="ar-pick-{{ $operation }}">
                    @foreach(PostingRules::OPERATIONS as $key=>[$name])
                        <option value="{{ $key }}" @selected($key===$operation)>{{ $name }}</option>
                    @endforeach
                </select>
            </label>
        </aside>
        <section class="ar-panel ar-desk" wire:key="ar-desk-{{ $operation }}-{{ $version }}-{{ (int)$restoring }}" wire:loading.class="ar-fetch" wire:target="choose">
            <header class="ar-bar">
                <div class="ar-title"><span class="ar-symbol"><i data-lucide="{{ $icons[$operation] }}"></i></span>
                    <div><h2>{{ $title }}</h2>
                        <div class="ar-status"><span class="ar-tag {{ $prepared||$saleSimulation?'ar-amber':'' }}">{{ $saleSimulation?'آزمایشی · غیرفعال':($prepared?'فقط پیش‌نمایش':($active?'قاعدهٔ اختصاصی':'پیش‌فرض دفتر')) }}</span>
                        @if($version)<span>نسخهٔ {{ $version }}</span>@endif</div>
                    </div>
                </div>
                <button type="button" x-ref="history" class="ar-btn" @click="past=!past" :aria-expanded="past" aria-controls="ar-history"><i data-lucide="history"></i><span x-text="past?'بازگشت به قاعده':'تاریخچه'">تاریخچه</span></button>
            </header>
            <div id="ar-history" x-show="past" x-cloak class="ar-history">
                <h3>تاریخچهٔ تغییرات</h3>
                @forelse($history as $item)
                    <article @class(['ar-selected'=>$historyVersion===$item->revision])
                             @if($historyVersion===$item->revision) tabindex="-1" aria-current="true" x-init="$nextTick(()=>$el.focus())" @endif>
                        <div><strong>نسخهٔ {{ $item->revision }}</strong> · {{ $item->enabled?(!PostingRules::approved($item)?'آزمایشی':'اختصاصی'):'بازگشت به پیش‌فرض' }} <small>{{ $item->author }} · <bdi dir="ltr">{{ \Morilog\Jalali\Jalalian::fromCarbon(\Carbon\Carbon::parse($item->created_at)->timezone('Asia/Tehran'))->format('Y/m/d H:i') }}</bdi></small></div>
                        <div class="ar-log">@foreach($item->mapping as $role=>$code)<span>{{ $labels[$role] }} <bdi>{{ $code }}</bdi></span>@endforeach</div>
                        @if(filled($item->prefix))<p>پیشوند شرح «{{ $item->prefix }}»</p>@endif
                    </article>
                @empty
                    <p class="ar-blank">هنوز تغییری برای این عملیات ثبت نشده است.</p>
                @endforelse
            </div>
            <div x-show="!past">
                @if($notice)<div class="ar-note ar-success" role="status" tabindex="-1" x-init="$nextTick(()=>$el.focus())"><i data-lucide="check-circle-2"></i>{{ $notice }}</div>@endif
                @if($saleSimulation && !$restoring)<p class="ar-note ar-warn">این نسخه برای آزمون ذخیره شده بود. تا تأیید دوباره، این عملیات با پیش‌فرض دفتر ثبت می‌شود.</p>@endif
                @if($operation==='cost')
                    <div class="ar-note"><i data-lucide="book-open"></i>این قاعده هنگام تأیید سند بهای خروج در ارزش‌گذاری موجودی اعمال می‌شود. ثبت سند، تعداد موجودی را تغییر نمی‌دهد.</div>
                @elseif($prepared)<div class="ar-note ar-warn">این قاعده فقط پیش‌نمایش دارد.</div>@endif
                @if($restoring)
                    <div class="ar-note ar-warn" role="status">پس از تأیید، این عملیات دوباره از حساب‌های پیش‌فرض دفتر استفاده می‌کند.
                        <button type="button" class="ar-link" wire:click="choose('{{ $operation }}')">انصراف</button>
                    </div>
                @endif
                <form wire:submit="preview" @input="stale=true" @change="stale=true">
                    <div class="ar-block">
                        <div class="ar-between">
                            <h3>حساب‌های سند</h3>
                            @if($active&&!$saleSimulation&&!$restoring)
                                <button type="button" class="ar-link" @click="if(leave()) $wire.restore()"><i data-lucide="rotate-ccw"></i>بازگشت به پیش‌فرض</button>
                            @endif
                        </div>
                        <div class="ar-fields" @input="changed=true" @change="changed=true">
                            @foreach($roles as $role)
                                @php($debitSide=collect($methods)->contains(fn($pair)=>$pair[0]===$role))
                                <div class="ar-field" wire:key="ar-{{ $operation }}-{{ $role }}">
                                    <label for="ar-role-{{ $role }}">{{ $labels[$role] }}<span class="{{ $debitSide?'ar-dr':'ar-cr' }}">{{ $debitSide?'بدهکار':'بستانکار' }}</span></label>
                                    @if(isset($choices[$role]))
                                        <select id="ar-role-{{ $role }}" wire:model="accounts.{{ $role }}" @disabled($restoring)>
                                            <option value="">انتخاب حساب معین</option>
                                            @foreach($choices[$role] as $choice)
                                                <option value="{{ $choice['code'] }}">{{ $choice['code'] }} · {{ $choice['name'] }}</option>
                                            @endforeach
                                        </select>
                                        @error("accounts.$role")<span class="ar-error" role="alert">{{ $message }}</span>@enderror
                                    @else
                                        @php($fixed=$catalog->get($defaults[$role]??''))
                                        <output id="ar-role-{{ $role }}" class="ar-fixed">
                                            <i data-lucide="shield-check"></i>
                                            {{ $role==='category'?'طبق دستهٔ انتخابی هر برگه':($fixed?$fixed['code'].' · '.$fixed['name']:($role==='petty'?'نیاز به تعریف تنخواه':'معین فعال نیست')) }}
                                        </output>
                                    @endif
                                </div>
                            @endforeach
                            <div class="ar-field ar-wide">
                                <label for="ar-prefix">پیشوند شرح سند <small>اختیاری</small></label>
                                <input id="ar-prefix" maxlength="60" wire:model="prefix" placeholder="مثلاً نام شعبه یا واحد" @disabled($restoring)>
                                @error('prefix')<span class="ar-error" role="alert">{{ $message }}</span>@enderror
                            </div>
                        </div>
                        @if(in_array('petty',$roles,true) && !$catalog->has($defaults['petty']))
                            <p class="ar-hint"><i data-lucide="wallet"></i>برای آزمون روش تنخواه، ابتدا در بخش «هزینه‌ها و تنخواه» یک تنخواه تعریف کنید.</p>
                        @else
                            <p class="ar-hint"><i data-lucide="book-open"></i>حساب‌های ثابت با نشان سپر مشخص شده‌اند. برای افزودن معین، وارد کدینگ حساب‌ها شوید.</p>
                        @endif
                    </div>
                    <div class="ar-block ar-test">
                        <div class="ar-between"><h3>آزمون قاعده</h3><span>بدون ثبت در دفتر</span></div>
                        @if($operation==='purchase')
                            <p class="ar-hint">هنگام تأیید مالی خرید، بهای خالص کالا و حمل در موجودی ثبت می‌شوند. اعتبار مالیاتی در معین ۱۲۰۶ و پرداخت در خزانه یا چک‌ها ثبت می‌شود.</p>
                        @elseif($operation==='sale')
                            <p class="ar-hint">این نمونه برای فروش شرایطی است. قاعده هنگام تأیید مالی فاکتور اجرا می‌شود. حساب نقدی و کارت‌خوان را در «دریافت از مشتری» تنظیم کنید.</p>
                        @endif
                        <div class="ar-sim">
                            @if(count($methods)>1)
                            <div class="ar-field"><label for="ar-method">روش نمونه</label>
                                <select id="ar-method" wire:model="method">
                                    @foreach($methods as $way=>$pair)<option value="{{ $way }}">{{ PostingRules::METHODS[$way] }}</option>@endforeach
                                </select>
                                @error('method')<span class="ar-error" role="alert">{{ $message }}</span>@enderror
                            </div>
                            @endif
                            @if($operation==='expense')
                                <div class="ar-field"><label for="ar-category">معین هزینهٔ نمونه</label>
                                    <select id="ar-category" wire:model="category">
                                        @foreach($catalog->where('kind','expense') as $a)<option value="{{ $a['code'] }}">{{ $a['name'] }}</option>@endforeach
                                    </select>
                                    @error('category')<span class="ar-error" role="alert">{{ $message }}</span>@enderror
                                </div>
                            @endif
                            <div class="ar-field"><label for="ar-amount">مبلغ نمونه <small>تومان</small></label>
                                <input id="ar-amount" wire:model="amount" inputmode="numeric" dir="ltr" maxlength="22" required>
                                @error('amount')<span class="ar-error" role="alert">{{ $message }}</span>@enderror
                            </div>
                            <button type="submit" class="ar-btn ar-main" wire:loading.attr="disabled"><i data-lucide="eye"></i>پیش‌نمایش سند</button>
                        </div>
                        @error('rule')<div role="alert" class="ar-error">{{ $message }} <button type="button" class="ar-link" wire:click="choose('{{ $operation }}')">بارگذاری مجدد</button></div>@enderror
                        @if($sample)
                            <div class="ar-sample" x-ref="review" tabindex="-1" x-show="!stale" aria-live="polite">
                                <div class="ar-between"><strong>{{ $sample['prefix'] ? $sample['prefix'].' · ':'' }}{{ $title }}</strong><span class="ar-tag"><i data-lucide="check"></i>تراز</span></div>
                                <table><thead><tr><th>حساب معین</th><th>بدهکار</th><th>بستانکار</th></tr></thead>
                                    <tbody>
                                    @foreach(['debit','credit'] as $side)
                                        <tr><td><bdi>{{ $sample[$side]['code'] }}</bdi> {{ $sample[$side]['name'] }}</td>
                                            @foreach(['debit','credit'] as $col)<td @class(['ar-nil'=>$side!==$col])><span class="ar-mobile-side {{ $side==='debit'?'ar-dr':'ar-cr' }}">{{ $side==='debit'?'بدهکار':'بستانکار' }}</span><bdi dir="ltr">{{ $side===$col?$money($sample['amount']):'—' }}</bdi></td>@endforeach
                                        </tr>
                                    @endforeach
                                    </tbody>
                                    <tfoot><tr><th>جمع به تومان</th><td><bdi dir="ltr">{{ $money($sample['amount']) }}</bdi></td><td><bdi dir="ltr">{{ $money($sample['amount']) }}</bdi></td></tr></tfoot>
                                </table>
                                <div class="ar-confirm">
                                    <p>{{ $prepared?'این نسخه فقط برای پیش‌نمایش ذخیره می‌شود.':'این تغییر برای همهٔ روش‌های این عملیات و فقط سندهای بعدی است.' }}</p>
                                    <button type="button" class="ar-btn ar-main" wire:click="publish" wire:loading.attr="disabled"><i data-lucide="check"></i>{{ $restoring?'تأیید بازگشت':($prepared?'ذخیرهٔ قاعده':'تأیید و فعال‌سازی') }}</button>
                                </div>
                            </div>
                            <p x-cloak x-show="stale" class="ar-hint">برای تأیید تغییرات، دوباره پیش‌نمایش بگیرید.</p>
                        @endif
                        <div wire:loading.delay role="status" class="ar-progress">در حال بررسی…</div>
                    </div>
                </form>
            </div>
        </section>
    </div>
    @endif
</div>
