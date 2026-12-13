@if($desk === 'finance')
    <form class="fulfillment-form" wire:submit="save('approve')">
        <h3>نتیجهٔ بررسی مالی</h3>
        <label>یادداشت بررسی<textarea wire:model="review" maxlength="500" rows="2" required></textarea></label>
        <label>شماره مرجع مالی، در صورت وجود<input type="text" wire:model="reference" maxlength="100"></label>
        <button class="fulfillment-button fulfillment-primary" type="submit" wire:loading.attr="disabled">تأیید و تحویل به انبار <i data-lucide="arrow-left" aria-hidden="true"></i></button>
    </form>
@elseif($desk === 'picking')
    <div class="fulfillment-form">
        @if($started)
            <button type="button" class="fulfillment-button fulfillment-primary" wire:click="save('finish')" wire:loading.attr="disabled" @disabled($completedLines !== $current->lines->count())>پایان جمع‌آوری و تحویل به بسته‌بندی</button>
        @else
            <button type="button" class="fulfillment-button fulfillment-primary" wire:click="save('start')" wire:loading.attr="disabled">شروع جمع‌آوری</button>
        @endif
    </div>
@elseif($desk === 'packing')
    <form class="fulfillment-form" wire:submit="save('pack')">
        <h3>ثبت بسته‌بندی</h3>
        <label>تعداد بسته<input type="text" inputmode="numeric" maxlength="4" wire:model="packages" required></label>
        <label>یادداشت بسته‌بندی، اختیاری<textarea wire:model="note" maxlength="500" rows="2"></textarea></label>
        <button type="submit" class="fulfillment-button fulfillment-primary" wire:loading.attr="disabled">تأیید بسته‌بندی و تحویل به ارسال</button>
    </form>
@elseif($desk === 'shipping')
    <form class="fulfillment-form" wire:submit="save('ship')">
        <h3>ثبت تحویل مرسوله</h3>
        <label>روش تحویل<select wire:model.live="method">@foreach($methods as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></label>
        <label>کد رهگیری یا بارنامه{{ $method === 'pickup' ? '، اختیاری' : '' }}
            <input wire:model="tracking" type="text" dir="ltr" maxlength="100" @required($method !== 'pickup')>
        </label>
        <button class="fulfillment-button fulfillment-primary" type="submit" wire:loading.attr="disabled">تأیید تحویل و ثبت ارسال</button>
    </form>
@endif
