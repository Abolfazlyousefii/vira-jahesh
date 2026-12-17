<details class="fr-period" @if($rangeError || $errors->hasAny(['fromInput','toInput'])) open @endif>
        <summary><i data-lucide="calendar-days" aria-hidden="true"></i> بازهٔ گزارش
            <bdi dir="ltr">{{ $from ?: $dates($year->starts_on) }}</bdi> تا <bdi dir="ltr">{{ $to ?: $dates($year->ends_on) }}</bdi>
            <i data-lucide="chevron-down" aria-hidden="true"></i>
        </summary>
    <form class="gl-period" wire:submit="applyJournalRange">
        <label>از تاریخ<input type="text" dir="ltr" wire:model="fromInput" maxlength="10" inputmode="numeric" placeholder="{{ $dates($year->starts_on) }}"></label>
        <label>تا تاریخ<input type="text" dir="ltr" wire:model="toInput" maxlength="10" inputmode="numeric" placeholder="{{ $dates($year->ends_on) }}"></label>
        <button class="acct-button" wire:loading.attr="disabled">اعمال بازه</button>
        <button type="button" class="acct-button" wire:click="clearPeriod" title="نمایش کل سال با حفظ فیلترها" wire:loading.attr="disabled">کل سال</button>
    </form>
    </details>
    @foreach(['fromInput','toInput'] as $field)
        @error($field)<p class="acct-feedback acct-error" role="alert">{{ $message }}</p>@enderror
    @endforeach
