@use('Modules\Accounting\Actions\Treasury')
@php
    $readOnly=!$canEdit;
@endphp
<div class="tr-editor" wire:key="tr-form-{{ $token }}" x-data="{ picking:false, cancelling:false }">
    <div class="tr-stack">
        <section class="tr-card">
            <div class="tr-section"><h2>مشخصات برگه</h2><span class="tr-tag tr-draft">{{ $voucher?'پیش‌نویس':'ثبت نشده' }}</span></div>
            <fieldset class="tr-fields" @disabled($readOnly)>
                <div class="tr-person" @click.outside="picking=false" @keydown.escape.stop="picking=false; $refs.person?.focus()" @focusout="if (!$el.contains($event.relatedTarget)) picking=false">
                    <label for="tr-party">{{ $receipt?'دریافت از مشتری':'پرداخت به تأمین‌کننده' }}</label>
                    @if($party)
                        <button class="tr-selected" id="tr-party" type="button" wire:click="chooseParty" title="تغییر طرف‌حساب">
                            <i data-lucide="user-round"></i><strong>{{ $party->name }}</strong><bdi dir="ltr">{{ $party->code }}</bdi><i data-lucide="x"></i>
                        </button>
                    @else
                        <div class="tr-search"><i data-lucide="search"></i><input id="tr-party" autocomplete="off" type="search" x-ref="person" maxlength="80" placeholder="نام یا کد شخص را جست‌وجو کنید" wire:model.live.debounce.200ms="searchParty" @click="picking=true" @input="picking=true" @keydown.down.prevent="picking=true; $nextTick(() => $refs.people.querySelector('button')?.focus())" :aria-expanded="picking" aria-controls="tr-people"></div>
                        <div x-cloak x-show="picking" class="tr-people" id="tr-people" x-ref="people" @keydown.down.prevent="$event.target.nextElementSibling?.focus()" @keydown.up.prevent="$event.target.previousElementSibling ? $event.target.previousElementSibling.focus() : $refs.person.focus()">
                            <div wire:key="tr-results-{{ md5($searchParty) }}" x-data="{ resultQuery: @js($searchParty) }">
                                <p role="status" x-show="resultQuery !== $wire.searchParty">در حال جست‌وجو…</p>
                                <div x-show="resultQuery === $wire.searchParty">
                                    @forelse($people as $person)
                                        <button type="button" wire:key="tr-person-{{ $person->id }}" wire:click="chooseParty({{ $person->id }})" wire:loading.attr="disabled" wire:target="searchParty">{{ $person->name }}<bdi dir="ltr">{{ $person->code }}</bdi></button>
                                    @empty<p>شخص فعالی پیدا نشد.</p>@endforelse
                                </div>
                            </div>
                        </div>
                    @endif
                    @error('form.party')<small class="tr-error">{{ $message }}</small>@enderror
                </div>
                <label>تاریخ برگه<input dir="ltr" wire:model="form.date" placeholder="۱۴۰۵/۰۱/۰۱" maxlength="10">@error('form.date')<small class="tr-error">{{ $message }}</small>@enderror</label>
                <label>شرح<input x-ref="description" wire:model="form.description" maxlength="250" placeholder="{{ $receipt?'مثلاً وصول بخشی از طلب':'مثلاً تسویهٔ خرید کالا' }}">@error('form.description')<small class="tr-error">{{ $message }}</small>@enderror</label>
                <label>مرجع (اختیاری)<input wire:model="form.reference" placeholder="شماره فاکتور یا مدرک" maxlength="80"></label>
            </fieldset>
        </section>
        <section class="tr-card">
            <div class="tr-section"><h2>روش‌های {{ $receipt?'دریافت':'پرداخت' }}</h2>
                @if($canEdit && count($form['lines'])<20)<button type="button" class="tr-link" wire:click="addLine"><i data-lucide="plus"></i>افزودن روش</button>@endif
            </div>
            @foreach($form['lines'] as $i=>$line)
                @php
                    $type=is_string($line['method']??null) && isset(Treasury::METHODS[$line['method']])?$line['method']:'cash';
                    $choices=$details->filter(fn($d)=>in_array($type,$d['groups'],true));
                @endphp
                <fieldset class="tr-line" wire:key="line-{{ $i }}-{{ $type }}-{{ count($form['lines']) }}" @disabled($readOnly)>
                    <label>روش<select x-ref="method{{ $i }}" wire:model.live="form.lines.{{ $i }}.method">
                        @foreach(Treasury::METHODS as $key=>$name)@if($receipt||$key!=='terminal')<option value="{{ $key }}">{{ $name }}</option>@endif @endforeach
                    </select></label>
                    <label>{{ Treasury::FUNDS[$type] }}
                        <select wire:model="form.lines.{{ $i }}.detail">
                            <option value="">{{ $type==='cash'?'صندوق عمومی':($choices->isEmpty()?'تعریف نشده':'انتخاب کنید') }}</option>
                            @foreach($choices as $d)<option value="{{ $d['id'] }}">{{ $d['name'] }} · {{ $d['code'] }}</option>@endforeach
                        </select>
                    </label>
                    <label>مبلغ (تومان)<input dir="ltr" inputmode="numeric" autocomplete="off" placeholder="۰" wire:model="form.lines.{{ $i }}.amount" maxlength="19" @blur="let n = $el.value.replace(/[۰-۹]/g,c=>'۰۱۲۳۴۵۶۷۸۹'.indexOf(c)).replace(/[٠-٩]/g,c=>'٠١٢٣٤٥٦٧٨٩'.indexOf(c)); if (/^[0-9]{1,13}$/.test(n)) { $el.value=Number(n).toLocaleString('en-US'); $el.dispatchEvent(new Event('input',{bubbles:true})) }"></label>
                    <label>{{ $type==='cash'?'شماره قبض (اختیاری)':'کد پیگیری' }}<input wire:model="form.lines.{{ $i }}.tracking" dir="ltr" maxlength="64" placeholder="—"></label>
                    @if(count($form['lines'])>1 && $canEdit)<button class="tr-icon tr-error" type="button" wire:click="removeLine({{ $i }})" aria-label="حذف روش {{ $i+1 }}"><i data-lucide="trash-2"></i></button>@endif
                    <div class="tr-line-note">
                        @if($canSetup && $canEdit)<button type="button" class="tr-link" wire:click="openSetup({{ $i }})"><i data-lucide="plus"></i>تعریف {{ Treasury::FUNDS[$type] }}</button>@endif
                        @if($type==='terminal')<span>تا تسویهٔ بانکی، مبلغ در وجوه در راه می‌ماند.</span>@endif
                        @if($type!=='cash' && !$canSetup && $choices->isEmpty())<span>ابتدا مدیر مالی باید این حساب را در کدینگ تعریف کند.</span>@endif
                        @foreach($errors->get('form.lines.'.$i.'.*') as $messages)@foreach($messages as $error)<span class="tr-error">{{ $error }}</span>@endforeach @endforeach
                    </div>
                </fieldset>
            @endforeach
        </section>
    </div>
    <aside class="tr-card tr-summary">
        <div class="tr-section"><h2>خلاصهٔ {{ $receipt?'دریافت':'پرداخت' }}</h2><i data-lucide="receipt-text"></i></div>
        <div class="tr-stack">
            <span>مبلغ کل · تومان</span>
            <bdi dir="ltr" class="tr-amount" aria-live="polite" x-text="$wire.form.lines.reduce((t,l)=>t+(Number(String(l.amount).replace(/[۰-۹]/g,c=>'۰۱۲۳۴۵۶۷۸۹'.indexOf(c)).replace(/[٠-٩]/g,c=>'٠١٢٣٤٥٦٧٨٩'.indexOf(c)).replace(/[,٬]/g,''))||0),0).toLocaleString('en-US')"></bdi>
            <p class="tr-help">{{ $receipt?'حساب دریافتنی مشتری بستانکار می‌شود.':'حساب پرداختنی تأمین‌کننده بدهکار می‌شود.' }} شمارهٔ مرجع برای پیگیری است و ماندهٔ فاکتور را تغییر نمی‌دهد.</p>
            <button type="button" class="tr-btn tr-primary" wire:click="review" wire:loading.attr="disabled">بررسی برگه<i data-lucide="arrow-left"></i></button>
            @if($canEdit)
                <button type="button" class="tr-btn" wire:click="draft" wire:loading.attr="disabled"><i data-lucide="save"></i>ذخیرهٔ پیش‌نویس</button>
                @if($voucher)
                    <button class="tr-link tr-error" @click="cancelling=!cancelling" :aria-expanded="cancelling">لغو پیش‌نویس</button>
                    <div x-show="cancelling" x-cloak class="tr-stack">
                        <label>علت لغو<input maxlength="250" wire:model="reason"></label>
                        <button type="button" class="tr-btn tr-error" wire:confirm="این پیش‌نویس لغو شود؟" wire:click="cancelDraft">تأیید لغو</button>
                    </div>
                @endif
            @endif
        </div>
    </aside>
</div>
