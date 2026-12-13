<dialog class="acct-journal-picker" x-ref="picker" wire:ignore.self data-commerce-dialog aria-labelledby="journal-picker-title"
    @close="restore(); if ($wire.pickerRow !== null) $wire.closePicker()"
    @click="if ($event.target === $el) $el.close()">
    <div class="acct-picker-content">
        <header class="acct-card-head">
            <h2 id="journal-picker-title">{{ $pickerKind === 'account' ? 'انتخاب حساب معین' : 'انتخاب تفصیلی شخص' }}</h2>
            <button class="acct-button acct-small" type="button" @click="$refs.picker.close()" aria-label="بستن انتخاب">
                <i data-lucide="x" aria-hidden="true"></i>
            </button>
        </header>
        <div class="acct-picker-search">
            <input type="search" wire:model.live.debounce.250ms="pickerSearch" autocomplete="off" maxlength="100"
                aria-label="جست‌وجوی نام یا کد" placeholder="جست‌وجوی نام یا کد" autofocus
                @keydown.arrow-down.prevent="movePicker(1)" @keydown.enter.prevent="movePicker(1)">
        </div>
        <div class="acct-picker-results" aria-label="نتایج انتخاب" @keydown.arrow-down.prevent="movePicker(1)" @keydown.arrow-up.prevent="movePicker(-1)">
            @forelse($pickerResults as $item)
                <button class="acct-picker-result" data-journal-option type="button" wire:key="journal-picker-{{ $pickerKind }}-{{ $item->id }}"
                    wire:click="pick({{ $item->id }})" wire:loading.attr="disabled" wire:target="pick">
                    <strong>{{ $item->name }}</strong><small><bdi dir="ltr">{{ $item->code }}</bdi></small>
                </button>
            @empty
                <p class="acct-muted">نتیجه‌ای پیدا نشد.</p>
            @endforelse
        </div>
        @if($pickerKind === 'party' && filled($rows[$pickerRow]['party_id'] ?? null))
            <footer class="acct-picker-footer"><button type="button" class="acct-button acct-small" wire:click="pick(null)">پاک کردن تفصیلی</button></footer>
        @endif
    </div>
</dialog>
