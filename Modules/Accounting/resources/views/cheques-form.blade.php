<form class="tr-editor" wire:key="cq-new-{{ $token }}" wire:submit="register">
    <div class="tr-stack">
        <section class="tr-card">
            <div class="tr-section">
                <h2>مشخصات اصلی</h2>
                <div class="tr-tabs" role="group" aria-label="جهت چک">
                    @foreach(['in'=>'دریافتی','out'=>'پرداختی'] as $key=>$name)
                        <button type="button" aria-pressed="{{ $form['kind']===$key?'true':'false' }}" wire:click="$set('form.kind','{{ $key }}')">{{ $name }}</button>
                    @endforeach
                </div>
            </div>
            <div class="tr-fields">
                @include('accounting::cheques-person',['label'=>$form['kind']==='in'?'دریافت از':'پرداخت به'])
                <label>مبلغ به تومان<input x-ref="amount" wire:model="form.amount" dir="ltr" inputmode="numeric" maxlength="19" placeholder="۰" autocomplete="off"
                    @blur="let n = $el.value.replace(/[۰-۹]/g,c=>'۰۱۲۳۴۵۶۷۸۹'.indexOf(c)).replace(/[٠-٩]/g,c=>'٠١٢٣٤٥٦٧٨٩'.indexOf(c)); if (/^[0-9]{1,13}$/.test(n)) { $el.value=Number(n).toLocaleString('en-US'); $el.dispatchEvent(new Event('input',{bubbles:true})) }"></label>
                <label>کاربرد<select wire:model.live="form.purpose"><option value="trade">تسویهٔ تجاری</option><option value="guarantee">تضمینی</option></select></label>
                <label>محل نگهداری<input wire:model="form.location" maxlength="120" placeholder="مثلاً گاوصندوق دفتر مرکزی"></label>
            </div>
        </section>
        <section class="tr-card">
            <div class="tr-section"><h2>اطلاعات روی چک</h2><small>شماره‌ها را با صفرهای ابتدایی وارد کنید.</small></div>
            <div class="tr-fields">
                <label>نوع برگه<select wire:model.live="form.format"><option value="sayad">صیادی</option><option value="classic">قدیمی / غیرصیادی</option></select></label>
                @if($form['format']==='sayad')<label>شناسهٔ صیاد<input type="text" inputmode="numeric" dir="ltr" autocomplete="off" wire:model="form.sayad" maxlength="16" placeholder="۱۶ رقم"></label>@endif
                <label>سری<input wire:model="form.series" maxlength="16" autocomplete="off" placeholder="سری برگه"></label>
                <label>شماره چک<input wire:model="form.serial" inputmode="numeric" maxlength="20" placeholder="شماره سریال" dir="ltr"></label>
                <label>بانک صادرکننده<input wire:model="form.bank" maxlength="100" placeholder="نام بانک"></label>
                <label>شعبه<input wire:model="form.branch" maxlength="100" placeholder="نام یا کد شعبه"></label>
                <label>صادرکننده<input wire:model="form.issuer" maxlength="150" placeholder="نام شخص یا شرکت صاحب حساب"></label>
                @if($form['kind']==='out')@include('accounting::cheques-bank')@endif
            </div>
        </section>
    </div>
    <aside class="tr-card tr-summary">
        <div class="tr-section"><h2>تاریخ‌ها و ثبت</h2><i data-lucide="calendar-days"></i></div>
        <div class="tr-stack">
            @foreach(['date'=>'تاریخ ثبت','issued'=>'تاریخ صدور','due'=>'تاریخ سررسید'] as $key=>$label)
                <label>{{ $label }}<input dir="ltr" wire:model="form.{{ $key }}" maxlength="10" placeholder="۱۴۰۵/۰۱/۰۱"></label>
            @endforeach
            <label>شرح (اختیاری)<input wire:model="form.note" maxlength="400" placeholder="بابت یا مرجع چک"></label>
            <p class="tr-help">{{ $form['purpose']==='guarantee'?'چک تضمینی فقط برای نگهداری و استرداد ثبت می‌شود. هیچ مبلغی در دفتر تغییر نمی‌کند.':'پرونده ابتدا در انتظار تأیید می‌ماند. سند مالی بعد از بازبینی و تأیید صادر می‌شود.' }}</p>
            <button type="submit" class="tr-btn tr-primary" wire:loading.attr="disabled"><i data-lucide="save"></i>ثبت اولیهٔ چک</button>
        </div>
    </aside>
</form>
