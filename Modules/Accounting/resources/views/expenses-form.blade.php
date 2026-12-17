@php
    $kind=$form['kind']??'expense';
    $cost=$kind==='expense';
    $method=$form['method']??'cash';
    $fund=$funds->get($form['fund']??0);
    $personField=$mode==='fund'?'person':'party';
    $activeFunds=$funds->whereNull('closed_at');
@endphp
@if($mode==='category')
<form wire:submit="createSetting" class="tr-card tr-editor">
    <div class="tr-section"><h2>ارتباط با کدینگ</h2></div>
    <div class="ex-fields">
        <label>عنوان دسته<input wire:model="form.name" maxlength="100" placeholder="مثلاً حمل سفارش‌ها" required></label>
        <label>دستهٔ اصلی<select wire:model="form.parent_id"><option value="">بدون والد</option>@foreach($categories->whereNull('parent_id')->where('usable',true) as $cat)<option value="{{ $cat->id }}">{{ $cat->name }}</option>@endforeach</select></label>
        <label class="ex-wide">معین هزینه<select wire:model="form.account_id" required><option value="">انتخاب حساب معین</option>@foreach($accounts as $account)<option value="{{ $account->id }}">{{ $account->code }} · {{ $account->name }}</option>@endforeach</select></label>
        <div class="tr-actions ex-wide"><button class="tr-btn tr-primary" wire:loading.attr="disabled">ذخیرهٔ دسته</button><a class="tr-link" href="{{ route('panel.accounting',['tab'=>'chart']) }}">مشاهدهٔ کدینگ</a></div>
    </div>
</form>
@else
<div class="ex-layout" x-data="expenseSummary">
    <section class="tr-card tr-editor">
        <div class="tr-section"><h2>{{ $mode==='fund'?'مشخصات تنخواه':'مشخصات برگه' }}</h2><small>{{ $mode==='fund'?'تفصیلی مستقل · معین ۱۱۰۴':($cost?'هزینه':'انتقال وجه') }}</small></div>
        <div class="ex-fields">
            @if($mode==='fund')
                <label class="ex-wide">نام تنخواه<input wire:model="form.name" maxlength="90" placeholder="مثلاً تنخواه دفتر مرکزی"></label>
                <label>کد تفصیلی جدید<input wire:model="form.code" inputmode="numeric" dir="ltr" maxlength="16" placeholder="۷۶۵"></label>
                <label>سقف تنخواه (تومان)<input wire:model="form.limit" inputmode="numeric" dir="ltr" placeholder="۰"></label>
            @else
                <label>تاریخ شمسی<input wire:model="form.date" dir="ltr" inputmode="text" maxlength="10" placeholder="۱۴۰۵/۰۱/۰۱"></label>
                <label>مبلغ (تومان)<input wire:model="form.amount" dir="ltr" inputmode="numeric" placeholder="۰" maxlength="24"></label>
                <label class="ex-wide">عنوان برگه<input wire:model="form.title" maxlength="180" placeholder="مثلاً کرایه ارسال سفارش"></label>
                @if($cost)
                    <label>دستهٔ هزینه<select wire:model.live="form.category"><option value="">انتخاب دسته</option>@foreach($categories->where('usable',true) as $cat)<option value="{{ $cat->id }}">{{ $cat->label }}</option>@endforeach</select></label>
                @endif
                <label>شمارهٔ مدرک<input wire:model="form.reference" maxlength="80" placeholder="شماره فاکتور یا رسید (اختیاری)"></label>
            @endif
            @if($cost || $mode==='fund')
                <div class="ex-wide ex-party">
                    @php($fieldLabel=$mode==='fund'?'مسئول تنخواه':('طرف‌حساب'.($method==='due'?'':' (اختیاری)')))
                    @if($party)
                        <span>{{ $fieldLabel }}</span><div class="ex-selected"><strong>{{ $party->name }} · {{ $party->code }}</strong><button class="tr-link" wire:click="clearPerson">تغییر</button></div>
                    @else
                        <label>{{ $fieldLabel }}<input type="search" wire:model.live.debounce.250ms="search" placeholder="نام یا کد شخص را جست‌وجو کنید" autocomplete="off"></label>
                        @if(trim($search)!=='')
                            <div class="ex-results">
                                @forelse($people as $p)
                                    <button wire:click="$set('form.{{ $personField }}',{{ $p->id }})" wire:key="exp-person-{{ $p->id }}">{{ $p->name }}<bdi>{{ $p->code }}</bdi></button>
                                @empty<p class="tr-help">شخص فعالی با این مشخصات پیدا نشد.</p>@endforelse
                            </div>
                        @endif
                    @endif
                </div>
            @endif
        </div>
        @if($mode==='form')
            <div class="tr-section"><h2>{{ $cost?'روش پرداخت':($kind==='refund'?'مقصد برگشت وجه':'منبع شارژ') }}</h2></div>
            <div class="ex-fields">
                <div class="ex-methods ex-wide" role="group" aria-label="روش پرداخت">
                    @foreach($methods as $key=>$name)
                        @continue(!$cost && !in_array($key,['cash','bank'],true))
                        <button wire:click="$set('form.method','{{ $key }}')" aria-pressed="{{ $key===$method?'true':'false' }}"><i data-lucide="{{ ['cash'=>'wallet-cards','bank'=>'building-2','fund'=>'wallet','due'=>'clock'][$key] }}"></i>{{ $name }}</button>
                    @endforeach
                </div>
                @if(!$cost || $method==='fund')
                    <label class="ex-wide">تنخواه<select wire:model.live="form.fund"><option value="">انتخاب تنخواه</option>@foreach($activeFunds as $f)<option value="{{ $f->id }}">{{ $f->name }} · {{ $f->party_name }}</option>@endforeach</select>
                    @if(!$activeFunds->count())<small>تنخواه فعالی تعریف نشده است.</small>@endif</label>
                @endif
                @if(in_array($method,['bank','cash'],true))
                    <label wire:key="ex-detail-{{ $method }}">{{ $methods[$method] }}<select wire:model="form.detail"><option value="">{{ $method==='cash'?'صندوق عمومی':'انتخاب حساب بانکی' }}</option>
                        @foreach($details as $d)<option value="{{ $d['id'] }}">{{ $d['code'] }} · {{ $d['name'] }}</option>@endforeach</select>
                        @if($method==='bank' && !$details->count())<small>در خزانه‌داری حساب بانکی تعریف نشده است.</small>@endif</label>
                    @if($method==='bank')<label>کد پیگیری بانکی<input wire:model="form.tracking" maxlength="64" dir="ltr"></label>@endif
                @elseif($method==='due')
                    <p class="tr-caution ex-wide">با ثبت قطعی، مبلغ به حساب پرداختنی شخص می‌رود. پرداخت یا چک را بعداً به همین برگه متصل کنید.</p>
                @endif
            </div>
            @if($cost)
            <div class="tr-section"><h2>مرکز هزینه یا پروژه</h2>
                @if($centers->count()>1 && empty($form['split']))<button class="tr-link" wire:click="split"><i data-lucide="plus"></i>تسهیم بین چند مرکز</button>@endif
            </div>
            <div class="ex-fields">
                @forelse(($form['split']??[]) as $i=>$piece)
                    <div class="ex-piece ex-wide" wire:key="split-{{ count($form['split']) }}-{{ $i }}">
                        <label>مرکز {{ $i+1 }}<select wire:model="form.split.{{ $i }}.center"><option value="">انتخاب مرکز</option>@foreach($centers as $d)<option value="{{ $d['id'] }}">{{ $d['name'] }}</option>@endforeach</select></label>
                        <label>سهم (تومان)<input dir="ltr" inputmode="numeric" wire:model="form.split.{{ $i }}.amount"></label>
                        <button class="tr-icon" wire:click="split({{ $i }})" aria-label="حذف سهم {{ $i+1 }}"><i data-lucide="x"></i></button>
                    </div>
                @empty
                    @if($centers->count())
                        <label class="ex-wide">انتخاب مرکز<select wire:model="form.center"><option value="">بدون مرکز</option>@foreach($centers as $d)<option value="{{ $d['id'] }}">{{ $d['code'] }} · {{ $d['name'] }}</option>@endforeach</select></label>
                    @else<p class="tr-help ex-wide">هنوز مرکز یا پروژه‌ای در کدینگ تعریف نشده است.</p>@endif
                @endforelse
                @if(!empty($form['split']) && count($form['split'])<min(30,$centers->count()))<button class="tr-link" wire:click="split">افزودن سهم</button>@endif
                @if(!empty($form['split']))
                    <p class="ex-wide ex-difference" aria-live="polite" :class="{ 'is-balanced': difference($wire.form)===0 }" x-text="splitHint($wire.form)"></p>
                @endif
            </div>
            @endif
            <div class="tr-section"><h2>مدارک و توضیحات</h2><small>اختیاری</small></div>
            <div class="ex-fields">
                <label>مدرک {{ $item?->proof_path?'جایگزین':'' }}
                    <span class="ex-upload">
                        <i data-lucide="paperclip"></i>
                        <span>{{ $proof instanceof \Illuminate\Http\UploadedFile ? $proof->getClientOriginalName() : 'انتخاب فایل' }}</span>
                        <input type="file" wire:model="proof" accept=".jpg,.jpeg,.png,.webp,.pdf" aria-label="انتخاب مدرک هزینه">
                    </span>
                    <small>تصویر یا PDF تا ۵ مگابایت</small><span wire:loading wire:target="proof">در حال بارگذاری…</span>
                </label>
                <label>یادداشت<textarea wire:model="form.note" maxlength="400" rows="3" placeholder="توضیحات تکمیلی"></textarea></label>
            </div>
        @endif
    </section>
    <aside class="tr-card ex-side">
        @if($mode==='fund')
            <h2>افتتاح تنخواه</h2><p>برای مسئول انتخابی یک تفصیلی با ماندهٔ صفر ساخته می‌شود. برای انتقال وجه از «شارژ» استفاده کنید.</p>
            <button class="tr-btn tr-primary" wire:click="createSetting" wire:loading.attr="disabled">ذخیرهٔ تنخواه</button>
        @else
            <h2>{{ $cost?'خلاصهٔ هزینه':'انتقال بین حساب‌ها' }}</h2>
            <div class="ex-amount"><span>مبلغ برگه</span><strong><bdi x-text="display(money($wire.form?.amount))">—</bdi> <small>تومان</small></strong></div>
            @if($cost && ($cat=$categories->get($form['category']??0)))<small>معین بدهکار</small><strong>{{ $cat->code }} · {{ $cat->account }}</strong>@endif
            @if($fund)
                <div class="tr-position"><strong>{{ $fund->name }}</strong><div>قابل‌خرج <bdi>{{ $money($fund->available) }}</bdi></div><div>سقف <bdi>{{ $money($fund->ceiling) }}</bdi></div></div>
            @endif
            <p>{{ $cost?($method==='fund'?'با ارسال به مالی، مبلغ تا تعیین تکلیف کنار گذاشته می‌شود.':'پیش‌نویس و ارسال برای بررسی، تا تأیید مالی اثری در دفتر ندارند.'):'شارژ یا برگشت وجه فقط ماندهٔ حساب‌ها را تغییر می‌دهد.' }}</p>
            @if($post && ($cash || $method==='due'))<button class="tr-btn tr-primary" wire:click="review" wire:loading.attr="disabled">بررسی سند<i data-lucide="arrow-left"></i></button>@endif
            @if($cost)
                <button class="tr-btn {{ $post && ($cash || $method==='due')?'':'tr-primary' }}" wire:click="save('pending')" wire:loading.attr="disabled">ارسال برای تأیید</button>
                <button class="tr-link" wire:click="save('draft')" wire:loading.attr="disabled"><i data-lucide="save"></i>ذخیرهٔ پیش‌نویس</button>
            @endif
        @endif
    </aside>
</div>
@endif
