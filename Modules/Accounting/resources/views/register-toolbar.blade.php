@use('Modules\Accounting\Actions\JournalArchive')
<div class="acct-archive-tools fr-tools">
    <div class="acct-journal-statuses" role="group" aria-label="وضعیت سند">
        @foreach(JournalArchive::STATUSES as $key => $label)
            <button type="button" wire:click="chooseJournalStatus('{{ $key }}')" aria-pressed="{{ $status === $key ? 'true' : 'false' }}">
                {{ $label }} <span>{{ match ($key) { 'posted' => $posted, 'draft' => $drafts, default => $posted + $drafts } }}</span>
            </button>
        @endforeach
    </div>
    <div class="fr-tools-end">
        <select wire:model.live="order" aria-label="ترتیب نمایش">
            @foreach(JournalArchive::ORDERS as $value=>$label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
        </select>
        <button type="button" class="acct-button fr-toggle" @click="expanded=!expanded" :aria-expanded="expanded" aria-controls="fr-advanced">
            <i data-lucide="sliders-horizontal" aria-hidden="true"></i> فیلترها
            @if($n = collect([$from || $to, $source !== 'all', $control !== 'all'])->filter()->count())<b>{{ $n }}</b>@endif
        </button>
    </div>
</div>
<div class="fr-find">
    <label class="acct-journal-search">
        <i data-lucide="search" aria-hidden="true"></i>
        <input x-ref="search" type="search" aria-label="جست‌وجوی سند" wire:model.live.debounce.300ms="search" maxlength="100" autocomplete="off" placeholder="شماره، شرح، مرجع، حساب، شخص یا مرکز هزینه…">
    </label>
    <span class="fr-count" role="status">{{ $documents->total() }} سند</span>
    @if($hasJournalFilters)
        <button type="button" wire:click="clearJournalFilters" class="fr-clear" aria-label="پاک کردن فیلترها"><i data-lucide="x" aria-hidden="true"></i> پاک کردن</button>
    @endif
</div>
<form id="fr-advanced" x-show="expanded" x-cloak wire:submit="applyJournalRange" class="fr-filters">
    <label>کنترل سند
        <select wire:model.live="control" aria-label="کنترل سند">
            @foreach(JournalArchive::CONTROLS as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
        </select>
    </label>
    <label>منشأ سند
        <select wire:model.live="source" aria-label="منشأ سند">
            @foreach(JournalArchive::SOURCES as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
        </select>
    </label>
    @foreach(['fromInput'=>['از تاریخ شمسی',$year->starts_on],'toInput'=>['تا تاریخ شمسی',$year->ends_on]] as $field=>[$label,$date])
        <label>{{ $label }}
            <input wire:model="{{ $field }}" dir="ltr" type="text" inputmode="numeric" maxlength="10" placeholder="{{ $dates($date) }}">
            @error($field)<small class="acct-field-error" role="alert">{{ $message }}</small>@enderror
        </label>
    @endforeach
    <button class="acct-button" type="submit" wire:loading.attr="disabled" wire:target="applyJournalRange">اعمال بازه</button>
</form>
@if($source !== 'all' || $control !== 'all' || $from || $to)
    <div class="fr-applied" x-show="!expanded" x-cloak>
        @if($control !== 'all')<span>{{ JournalArchive::CONTROLS[$control] }}</span>@endif
        @if($source !== 'all')<span>{{ JournalArchive::SOURCES[$source] ?? 'همهٔ منشأها' }}</span>@endif
        @if($from || $to)<span>@if($from) از <bdi dir="ltr">{{ $from }}</bdi> @endif @if($to) تا <bdi dir="ltr">{{ $to }}</bdi>@endif</span>@endif
    </div>
@endif
