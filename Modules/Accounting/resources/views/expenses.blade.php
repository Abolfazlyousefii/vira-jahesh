@use('Modules\Accounting\Actions\ExpenseBook')
@use('Modules\Accounting\Actions\Ledger')
@php
    $money = Ledger::formatAmount(...);
    $date = Ledger::jalali(...);
    $kinds = ExpenseBook::KINDS;
    $states = ExpenseBook::STATES;
    $methods = ExpenseBook::METHODS;
    $tabs=['expenses'=>'هزینه‌ها','pending'=>'در انتظار بررسی','funds'=>'تنخواه‌ها','categories'=>'دسته‌بندی‌ها'];
    $heading=match($mode){
        'list'=>'هزینه‌ها و تنخواه','category'=>'تعریف دستهٔ هزینه','fund'=>'تعریف تنخواه',
        'form'=>$item?'ویرایش هزینه':(($form['kind']??'')==='expense'?'ثبت هزینه جدید':($kinds[$form['kind']??'']??'ثبت برگه')),
        'detail'=>'پروندهٔ '.$kinds[$item->kind],'review'=>'بررسی و ثبت قطعی'
    };
    $open=$yearInfo && !$yearInfo->closed_at;
@endphp
<div class="tr-desk ex" x-data @expense-focus.window="$nextTick(() => $refs.heading.focus())">
    <header class="tr-head">
        <div class="tr-title">
            <span class="tr-mark"><i data-lucide="wallet"></i></span>
            <div>
                <h1 tabindex="-1" x-ref="heading">{{ $heading }} @if($item)<bdi dir="ltr">{{ ExpenseBook::number($item->id) }}</bdi>@endif</h1>
                <span>{{ $mode==='list'?'ثبت مخارج، بررسی مدارک و پیگیری ماندهٔ تنخواه':($item?'ثبت‌کننده‌ '.$item->author:'مبالغ به تومان') }}</span>
            </div>
        </div>
        <div class="tr-actions" wire:key="exp-actions-{{ $mode }}-{{ $tab }}-{{ $movement }}">
            @if($mode==='list')
                @if($years->count() && $tab!=='categories' && $tab!=='funds')
                    <label class="tr-period"><i data-lucide="calendar-days"></i>
                        <select aria-label="سال مالی" wire:model.live.number="year">
                            @foreach($years as $y)<option value="{{ $y->id }}">{{ $y->name }}{{ $y->closed_at?' · بسته':'' }}</option>@endforeach
                        </select>
                    </label>
                @endif
                @if($movement)
                    <button class="tr-btn" wire:click="switchTab('funds')">بازگشت به تنخواه‌ها<i data-lucide="arrow-left"></i></button>
                @elseif($tab==='categories' && $manage && $years->count())
                    <button class="tr-btn tr-primary" wire:click="configure('category')"><i data-lucide="plus"></i>دستهٔ جدید</button>
                @elseif($tab==='funds' && $manage && $years->count())
                    <button class="tr-btn tr-primary" wire:click="configure('fund')"><i data-lucide="plus"></i>تعریف تنخواه</button>
                @elseif($write && $open && $tab==='expenses')
                    <button class="tr-btn tr-primary" wire:click="start('expense')" wire:loading.attr="disabled"><i data-lucide="plus"></i>ثبت هزینه جدید</button>
                @endif
            @elseif($mode==='review')
                <button class="tr-btn" wire:click="revise">بازگشت به برگه<i data-lucide="arrow-left"></i></button>
            @else
                <button class="tr-btn" wire:click="back" @if($mode!=='detail') wire:confirm="از این فرم خارج می‌شوید؟ تغییرات ذخیره‌نشده از دست می‌رود." @endif>بازگشت به فهرست<i data-lucide="arrow-left"></i></button>
            @endif
        </div>
    </header>
    @if($notice)<div class="tr-message" role="status"><i data-lucide="check-circle-2"></i>{{ $notice }}</div>@endif
    @if($errors->any())
        <div class="tr-message tr-error" role="alert" tabindex="-1" x-init="$nextTick(() => $el.focus())">
            <i data-lucide="circle-help"></i><div>@foreach(array_unique($errors->all()) as $error)<p>{{ $error }}</p>@endforeach</div>
        </div>
    @endif
    <div wire:key="expenses-{{ $mode }}-{{ $tab }}-{{ $selected }}-{{ $movement }}" class="ex-content">
        @if($mode==='list')
            @include('accounting::expenses-list')
        @elseif($mode==='detail'||$mode==='review')
            @include('accounting::expenses-review')
        @else
            @include('accounting::expenses-form')
        @endif
    </div>
</div>
