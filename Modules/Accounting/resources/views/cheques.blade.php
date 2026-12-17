@use('Modules\Accounting\Actions\ChequeBook')
@use('Modules\Accounting\Actions\Ledger')
@php
    $money = Ledger::formatAmount(...);
    $date = Ledger::jalali(...);
    $caption = fn($item) => $item->state==='cleared' ? ($item->kind==='in'?'وصول‌شده':'پاس‌شده') : ChequeBook::STATES[$item->state];
    $operation = fn($key) => $key==='clear' && $ch?->kind==='out' ? 'ثبت پاس شدن' : ChequeBook::OPS[$key];
    $heading = match($mode) {
        'list'=>'چک‌های حسابداری','form'=>'ثبت چک جدید','detail'=>'پروندهٔ چک','review'=>'بررسی نهایی',default=>$operation($op)
    };
@endphp
<div class="tr-desk cq" x-data="{ more:false }" @cq-focus.window="$nextTick(() => $el.querySelector('[x-ref=' + $event.detail.target + ']')?.focus())">
    <header class="tr-head">
        <div class="tr-title">
            <div>
                <h1 tabindex="-1" x-ref="heading">{{ $heading }} @if($ch)<bdi dir="ltr">{{ ChequeBook::number($ch->id) }}</bdi>@endif</h1>
                <span>{{ $ch ? $ch->party_name.' · '.ChequeBook::KINDS[$ch->kind] : ($mode==='form'?'اطلاعات روی برگه را وارد کنید.':'پیگیری چک‌های دریافتی و پرداختی در همهٔ سال‌های مالی') }}</span>
            </div>
        </div>
        <div class="tr-actions" wire:key="cheque-actions-{{ $mode }}">
            @if($mode==='list')
                <button class="tr-btn" wire:click="toggleCalendar" aria-expanded="{{ $calendar?'true':'false' }}"><i data-lucide="calendar-days"></i>{{ $calendar?'بستن تقویم':'تقویم سررسید' }}</button>
                @if($canWrite)<button class="tr-btn tr-primary" wire:click="start" wire:loading.attr="disabled"><i data-lucide="plus"></i>ثبت چک جدید</button>@endif
            @elseif($mode==='action'||$mode==='review')
                <button class="tr-btn" wire:click="show({{ $ch->id }})">بازگشت به پرونده<i data-lucide="arrow-left"></i></button>
            @else
                <button class="tr-btn" wire:click="back" @if($mode==='form') wire:confirm="از ثبت چک خارج می‌شوید؟ اطلاعات ذخیره‌نشده از دست می‌رود." @endif>بازگشت به دفتر چک<i data-lucide="arrow-left"></i></button>
            @endif
        </div>
    </header>
    @if($notice)<div class="tr-message" role="status">{{ $notice }}</div>@endif
    @if($errors->any())
        <div role="alert" tabindex="-1" class="tr-message tr-error" x-init="$nextTick(() => $el.focus())">
            <i data-lucide="circle-help"></i>
            <div>@foreach(array_unique($errors->all()) as $message)<div>{{ $message }}</div>@endforeach</div>
        </div>
    @endif
    @if($mode==='list')
        @include('accounting::cheques-list')
    @elseif($mode==='form')
        @include('accounting::cheques-form')
    @else
        <div class="cq-key" wire:key="summary-{{ $ch->id }}-{{ $ch->version }}">
            <div><small>مبلغ به تومان</small><strong><bdi>{{ $money($ch->amount) }}</bdi></strong></div>
            <div><small>تاریخ سررسید</small><strong><bdi dir="ltr">{{ $date($ch->due) }}</bdi></strong></div>
            <div data-state="{{ $ch->state }}"><small>وضعیت فعلی</small><strong>{{ $caption($ch) }}</strong></div>
        </div>
        @if($mode==='detail')
            @include('accounting::cheques-detail')
        @else
            @include('accounting::cheques-action')
        @endif
    @endif
</div>
