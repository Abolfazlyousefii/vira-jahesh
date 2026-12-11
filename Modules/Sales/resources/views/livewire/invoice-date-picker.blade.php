@php($dateValue = \Modules\Core\Support\WorkspaceAccess::digits($$field))
<div class="va-date-picker">
    <label for="{{ $field }}-trigger">{{ $label }}</label>
    <button id="{{ $field }}-trigger" type="button" class="va-date-trigger" x-ref="{{ $field }}" wire:click="openInvoiceCalendar('{{ $field }}')" aria-expanded="{{ $invoiceCalendarField === $field ? 'true' : 'false' }}" aria-controls="{{ $field }}-calendar" aria-describedby="{{ $field }}-error" @error($field) aria-invalid="true" @enderror>
        <span @class(['va-date-placeholder' => $dateValue === ''])>{{ $dateValue ?: 'انتخاب تاریخ' }}</span><i data-lucide="calendar-days" aria-hidden="true"></i>
    </button>
    @if($invoiceCalendarField === $field && $invoiceCalendar)
    @php($months = ['فروردین','اردیبهشت','خرداد','تیر','مرداد','شهریور','مهر','آبان','آذر','دی','بهمن','اسفند'])
    @php($year = $invoiceCalendar['year'])
    @php($month = $invoiceCalendar['month'])
    @php($selectedDay = substr($dateValue, 0, 7) === sprintf('%04d/%02d', $year, $month) ? (int) substr($dateValue, 8, 2) : 1)
    {{-- Alpine owns the popover position; preserve it when repeated clicks morph the same calendar. --}}
    <div id="{{ $field }}-calendar" class="va-calendar" popover="manual" role="group" aria-label="تقویم شمسی {{ $label }}" wire:ignore.self wire:key="calendar-{{ $field }}-{{ $year }}-{{ $month }}"
        x-data="{ focused: {{ max(1, min($invoiceCalendar['days'], $selectedDay)) }}, position() { const r = document.getElementById('{{ $field }}-trigger').getBoundingClientRect(); this.$root.style.left = Math.max(12, Math.min(r.right - this.$root.offsetWidth, innerWidth - this.$root.offsetWidth - 12)) + 'px'; this.$root.style.top = Math.max(12, r.bottom + this.$root.offsetHeight + 8 > innerHeight ? r.top - this.$root.offsetHeight - 8 : r.bottom + 8) + 'px'; }, focusDay(day) { this.focused = Math.max(1, Math.min({{ $invoiceCalendar['days'] }}, day)); this.$nextTick(() => this.$root.querySelector('[data-calendar-day=&quot;' + this.focused + '&quot;]')?.focus()); } }"
        x-init="$nextTick(() => { $el.showPopover(); position(); focusDay(focused); })" @resize.window="position()" @scroll.window.capture="position()"
        @click.outside="if (!$event.target.closest('.va-date-trigger')) $wire.closeInvoiceCalendar()"
        @keydown.escape.prevent.stop="$wire.closeInvoiceCalendar()">
        <div class="va-calendar-heading"><button type="button" wire:click="moveInvoiceCalendar(-1)" aria-label="ماه قبل" @disabled($year === 1300 && $month === 1)><i data-lucide="chevron-left" aria-hidden="true"></i></button>
            <label><span class="v-sr-only">ماه تقویم</span><select wire:change="changeInvoiceCalendar({{ $year }}, $event.target.value)">@foreach($months as $index => $monthName)<option value="{{ $index + 1 }}" @selected($month === $index + 1)>{{ $monthName }}</option>@endforeach</select></label>
            <label><span class="v-sr-only">سال تقویم</span><select wire:change="changeInvoiceCalendar($event.target.value, {{ $month }})">@for($optionYear = 1300; $optionYear <= 1499; $optionYear++)<option value="{{ $optionYear }}" @selected($year === $optionYear)>{{ $optionYear }}</option>@endfor</select></label>
            <button type="button" wire:click="moveInvoiceCalendar(1)" aria-label="ماه بعد" @disabled($year === 1499 && $month === 12)><i data-lucide="chevron-right" aria-hidden="true"></i></button>
        </div>
        <p class="v-sr-only" role="status">{{ $months[$month - 1] }} {{ $year }}</p>
        <div class="va-calendar-week" aria-hidden="true">@foreach(['ش','ی','د','س','چ','پ','ج'] as $weekday)<span>{{ $weekday }}</span>@endforeach</div>
        <div class="va-calendar-days" aria-label="روزهای {{ $months[$month - 1] }}">
            @for($blank = 0; $blank < $invoiceCalendar['offset']; $blank++)<span aria-hidden="true"></span>@endfor
            @for($day = 1; $day <= $invoiceCalendar['days']; $day++)
                @php($dayValue = sprintf('%04d/%02d/%02d', $year, $month, $day))
                <button type="button" data-calendar-day="{{ $day }}" wire:click="chooseInvoiceDate({{ $day }})" :tabindex="focused === {{ $day }} ? 0 : -1" aria-label="{{ $day }} {{ $months[$month - 1] }} {{ $year }}" aria-pressed="{{ $dateValue === $dayValue ? 'true' : 'false' }}" @if($invoiceCalendar['today'] === $dayValue) aria-current="date" @endif
                    @class(['va-calendar-selected' => $dateValue === $dayValue, 'va-calendar-today' => $invoiceCalendar['today'] === $dayValue])
                    @keydown.arrow-left.prevent="focusDay({{ $day + 1 }})" @keydown.arrow-right.prevent="focusDay({{ $day - 1 }})" @keydown.arrow-down.prevent="focusDay({{ $day + 7 }})" @keydown.arrow-up.prevent="focusDay({{ $day - 7 }})" @keydown.home.prevent="focusDay(1)" @keydown.end.prevent="focusDay({{ $invoiceCalendar['days'] }})">{{ $day }}</button>
            @endfor
        </div>
        <div class="va-calendar-footer"><button type="button" wire:click="chooseInvoiceToday">امروز</button><button type="button" wire:click="clearInvoiceDate">پاک کردن تاریخ</button></div>
    </div>
    @endif
    <span id="{{ $field }}-error" class="va-field-error" role="status">@error($field){{ $message }}@enderror</span>
</div>
