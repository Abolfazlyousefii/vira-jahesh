<dialog class="acct-journal-picker" x-ref="picker" wire:ignore.self data-commerce-dialog aria-labelledby="journal-picker-title"
    @close="restore(); if ($wire.pickerRow !== null) $wire.closePicker()"
    @keydown.escape.prevent.stop="$el.close()"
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
            @if($pickerKind === 'account')
                <div class="acct-picker-categories">
                    <label>گروه حساب
                        <select wire:model.live.number="pickerGroup">
                            <option value="0">همه</option>
                            @foreach($pickerGroups as $group)
                                <option value="{{ $group->id }}">{{ $group->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>حساب کل
                        <select wire:model.live.number="pickerParent" wire:key="journal-picker-parent-{{ $pickerGroup }}">
                            <option value="0">همه</option>
                            @foreach($pickerParents as $parent)
                                <option value="{{ $parent->id }}">{{ $parent->name }} · {{ $parent->code }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
            @endif
        </div>
        <div class="acct-picker-results" aria-label="نتایج انتخاب"
            wire:loading.class="acct-picker-pending" wire:target="pickerSearch,pickerGroup,pickerParent"
            @keydown.arrow-down.prevent="movePicker(1)" @keydown.arrow-up.prevent="movePicker(-1)">
            @forelse($pickerResults as $item)
                <button class="acct-picker-result" data-journal-option type="button" wire:key="journal-picker-{{ $pickerKind }}-{{ $item->id }}"
                    wire:click="pick({{ $item->id }})" wire:loading.attr="disabled" wire:target="pick">
                    <span class="acct-picker-result-title">
                        <strong>{{ $item->name }}</strong>
                        @if($pickerKind === 'account')
                            <small>{{ $item->category_name }} <i data-lucide="chevron-left" aria-hidden="true"></i> {{ $item->parent_name }}</small>
                        @endif
                    </span>
                    <span class="acct-picker-result-meta">
                        <bdi dir="ltr">{{ $item->code }}</bdi>
                        @if($pickerKind === 'account' && $item->party_required)<small>تفصیلی الزامی</small>@endif
                    </span>
                </button>
            @empty
                <p class="acct-muted">نتیجه‌ای پیدا نشد.</p>
            @endforelse
            @if($morePickerResults)
                <button class="acct-button acct-small acct-picker-more" type="button" wire:click="morePickerResults"
                    wire:loading.attr="disabled" wire:target="morePickerResults">نمایش موارد بیشتر</button>
            @endif
        </div>
        @if($pickerKind === 'party' && filled($rows[$pickerRow]['party_id'] ?? null))
            <footer class="acct-picker-footer"><button type="button" class="acct-button acct-small" wire:click="pick(null)">پاک کردن تفصیلی</button></footer>
        @endif
    </div>
</dialog>
