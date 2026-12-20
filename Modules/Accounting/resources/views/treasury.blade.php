@use('Modules\Accounting\Actions\Treasury')
@use('Modules\Accounting\Actions\Ledger')
@php
    $money = Ledger::formatAmount(...);
    $date = Ledger::jalali(...);
    $list = $mode==='list';
    $receipt = ($voucher->kind ?? $form['kind'] ?? '')==='receipt';
    $headline = $list ? 'خزانه‌داری' : (($mode==='review'?'بررسی ':'').($receipt?'رسید دریافت':'اعلامیه پرداخت'));
@endphp
<div class="tr-desk" x-data="{ filters: @js((bool)($from || $to || $method)), funds:false }"
     @treasury-focus.window="$nextTick(() => $el.querySelector('[x-ref=' + $event.detail.target + ']')?.focus())">
    <header class="tr-head">
        <div class="tr-title">
            <span class="tr-mark"><i data-lucide="{{ $list?'wallet':($receipt?'arrow-down-left':'arrow-up-right') }}"></i></span>
            <div>
                <h1 tabindex="-1" x-ref="heading">{{ $headline }} @if($voucher)<bdi dir="ltr">{{ Treasury::number($voucher) }}</bdi>@endif</h1>
                <span>{{ $list?'دفتر دریافت و پرداخت':$period?->name.' · مبالغ به تومان' }}</span>
            </div>
        </div>
        <div class="tr-actions">
            @if($list && \Modules\Accounting\Support\CollectionAccess::visible())
                <a class="tr-btn" href="{{ route('panel.accounting.collections',['year'=>$period?->id]) }}"><i data-lucide="receipt-text" aria-hidden="true"></i>تسویه فروش</a>
            @endif
            @if($list && auth()->user()->can('accounting-cheques.view'))
                <a class="tr-btn" href="{{ route('panel.accounting.cheques') }}"><i data-lucide="book-open-text"></i>دفتر چک</a>
            @endif
            @if($list && $period)
                <label class="tr-period"><i data-lucide="calendar-days"></i>
                    <select aria-label="سال مالی" wire:model.live="year">
                        @foreach($years as $option)<option value="{{ $option->id }}">{{ $option->name }}{{ $option->closed_at?' · بسته':'' }}</option>@endforeach
                    </select>
                </label>
                @if($canWrite && !$period->closed_at)
                    <button class="tr-btn tr-primary" wire:click="start('receipt')" wire:loading.attr="disabled"><i data-lucide="arrow-down-left"></i>دریافت جدید</button>
                    <button class="tr-btn tr-pay" wire:click="start('payment')" wire:loading.attr="disabled"><i data-lucide="arrow-up-right"></i>پرداخت جدید</button>
                @endif
            @elseif(!$list)
                <button class="tr-btn" wire:click="back" @if($mode==='editor'||$mode==='review') wire:confirm="به فهرست برگردید؟ تغییرات ذخیره‌نشده از دست می‌رود." @endif>بازگشت به فهرست<i data-lucide="arrow-left"></i></button>
            @endif
        </div>
    </header>
    @if($notice)<div role="status" class="tr-message"><i data-lucide="check-circle-2"></i>{{ $notice }}</div>@endif
    @if($errors->any())
        <div role="alert" class="tr-message tr-error" tabindex="-1" x-init="$nextTick(() => $el.focus())"><i data-lucide="circle-help"></i>
            <div>@foreach(array_unique($errors->all()) as $message)<div>{{ $message }}</div>@endforeach</div>
        </div>
    @endif
    @if($setup && $canSetup)
        <form wire:submit="saveFund" class="tr-card tr-setup" wire:key="fund-setup" @keydown.escape.prevent=" $wire.closeSetup()">
            <div class="tr-section"><h2>تعریف حساب خزانه</h2><button class="tr-icon" type="button" aria-label="بستن تعریف حساب" wire:click="closeSetup"><i data-lucide="x"></i></button></div>
            <div class="tr-grid">
                <label>نوع حساب<select wire:model="fund.type" @disabled($targetLine!==null)>@foreach(Treasury::FUNDS as $key=>$name)<option value="{{ $key }}">{{ $name }}</option>@endforeach</select></label>
                <label>نام نمایشی<input x-ref="fundName" wire:model="fund.name" placeholder="مثلاً صندوق دفتر مرکزی" maxlength="100" required></label>
                <label>کد تفصیلی<input wire:model="fund.code" inputmode="numeric" dir="ltr" maxlength="16" placeholder="مثلاً ۱۰۱" required></label>
                <button class="tr-btn tr-primary" wire:loading.attr="disabled"><i data-lucide="plus"></i>ثبت حساب</button>
            </div>
            <p class="tr-help">این حساب در تفصیلی‌های کدینگ ذخیره می‌شود. برای ثبت ماندهٔ اولیه از سند حسابداری استفاده کنید.</p>
        </form>
    @endif
    @if(!$period)
        <section class="tr-card tr-empty"><span class="tr-mark"><i data-lucide="calendar-days"></i></span><h2>هنوز سال مالی ندارید</h2><p>برای شروع، سال مالی دفتر را تعریف کنید.</p>
            @if($canSetup)<a class="tr-btn" href="{{ route('panel.accounting',['tab'=>'years']) }}">مدیریت سال مالی</a>@endif
        </section>
    @elseif($list)
        @include('accounting::treasury-list')
    @elseif($mode==='editor')
        @include('accounting::treasury-form')
    @else
        @include('accounting::treasury-receipt')
    @endif
</div>
