<div class="vp-field" x-data @party-date-picked.window="$refs.picker?.close(); $refs.trigger.focus()">
    <label for="party-jalali-date">{{ $label }}</label>
    <div class="vp-date-field">
        <input id="party-jalali-date" type="text" dir="ltr" inputmode="numeric" wire:model="{{ $model }}" placeholder="۱۴۰۰/۰۱/۰۱" maxlength="10" @error($model) aria-invalid="true" @enderror>
        <button type="button" class="vp-btn vp-icon-btn" x-ref="trigger" @click="await $wire.openCalendar(); $nextTick(() => $refs.picker.showModal())" aria-label="باز کردن تقویم شمسی"><i data-lucide="calendar-days" aria-hidden="true"></i></button>
    </div>
    @error($model)<small role="alert" class="vp-error">{{ $message }}</small>@enderror
    <dialog class="vp-dialog vp-calendar" wire:ignore.self x-ref="picker" aria-labelledby="party-calendar-title" @click.self="$el.close()">
        <header><h2 id="party-calendar-title">تقویم شمسی</h2><button class="vp-btn vp-icon-btn" type="button" @click="$refs.picker.close()" aria-label="بستن تقویم">×</button></header>
        @if($calendar)
            @php($months = ['فروردین','اردیبهشت','خرداد','تیر','مرداد','شهریور','مهر','آبان','آذر','دی','بهمن','اسفند'])
            <div class="vp-calendar-tools">
                <label><span class="v-sr-only">ماه</span><select wire:change="setCalendarMonth({{ $calendar->getYear() }}, $event.target.value)">@foreach($months as $i=>$item)<option value="{{ $i+1 }}" @selected($calendar->getMonth()===$i+1)>{{ $item }}</option>@endforeach</select></label>
                <label><span class="v-sr-only">سال</span><select wire:change="setCalendarMonth($event.target.value, {{ $calendar->getMonth() }})">@for($y=1300;$y<=1499;$y++)<option value="{{ $y }}" @selected($calendar->getYear()===$y)>{{ $y }}</option>@endfor</select></label>
            </div>
            <div class="vp-calendar-days">
                @foreach(['ش','ی','د','س','چ','پ','ج'] as $day)<small aria-hidden="true">{{ $day }}</small>@endforeach
                @for($i=0;$i<$calendar->getDayOfWeek();$i++)<span aria-hidden="true"></span>@endfor
                @for($day=1;$day<=$calendar->getMonthDays();$day++)
                    <button class="vp-btn" type="button" wire:click="pickCalendarDay({{ $day }})" aria-label="{{ $day }} {{ $months[$calendar->getMonth()-1] }}" aria-pressed="{{ ($data['identity']['jalali_date'] ?? '') === $calendarMonth.'/'.sprintf('%02d',$day) ? 'true' : 'false' }}">{{ $day }}</button>
                @endfor
            </div>
            <footer><button type="button" class="vp-btn" wire:click="pickCalendarDay(0)">پاک کردن تاریخ</button></footer>
        @endif
    </dialog>
</div>
