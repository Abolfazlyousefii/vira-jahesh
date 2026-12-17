<dialog class="acct-journal-picker jd-picker {{ $pickerKind === 'account' ? 'jd-chart-picker' : '' }}" x-ref="picker" wire:ignore.self data-commerce-dialog aria-labelledby="journal-picker-title"
    @close="pickerClosed()" @keydown.escape.prevent.stop="$el.close()" @click="if ($event.target === $el) $el.close()">
    <div @class(['acct-picker-content', 'jd-with-tree' => $pickerKind === 'account'])>
        <header class="acct-card-head">
            <div class="jd-caption">
                <i data-lucide="{{ $pickerKind === 'account' ? 'list-tree' : 'user-round' }}" aria-hidden="true"></i>
                <h2 id="journal-picker-title">{{ $pickerKind === 'account' ? 'انتخاب حساب معین' : 'انتخاب تفصیلی شخص' }}</h2>
                @if($pickerRow !== null)<span>ردیف {{ $pickerRow+1 }}</span>@endif
            </div>
            <button class="acct-button acct-small" type="button" @click="$refs.picker.close()" aria-label="بستن انتخاب">
                <i data-lucide="x" aria-hidden="true"></i>
            </button>
        </header>
        <div class="acct-picker-search">
            <label class="jd-lookup">
                <i data-lucide="search" aria-hidden="true"></i>
                <input type="search" wire:model.live.debounce.180ms="pickerSearch" autocomplete="off" maxlength="100"
                    aria-label="جست‌وجوی نام یا کد" placeholder="{{ $pickerKind === 'account' ? 'نام یا کد معین، کل یا گروه حساب…' : 'نام یا کد شخص…' }}" autofocus
                    @keydown.arrow-down.prevent="movePicker(1)" @keydown.enter.prevent.stop="$wire.acceptSearch($el.value)">
            </label>
            @if($pickerKind === 'account')
                <div class="acct-picker-categories">
                    <label>گروه حساب
                        <select wire:model.live.number="pickerGroup">
                            <option value="0">همه گروه‌ها</option>
                            @foreach($pickerGroups as $group)<option value="{{ $group->id }}">{{ $group->code }} · {{ $group->name }}</option>@endforeach
                        </select>
                    </label>
                    <label>حساب کل
                        <select wire:model.live.number="pickerParent" wire:key="journal-picker-parent-{{ $pickerGroup }}">
                            <option value="0">همه حساب‌ها</option>
                            @foreach($pickerParents as $parent)<option value="{{ $parent->id }}">{{ $parent->code }} · {{ $parent->name }}</option>@endforeach
                        </select>
                    </label>
                </div>
            @endif
        </div>
        <div class="jd-picker-grid">
            @if($pickerKind === 'account')
                @foreach([['pickerGroup', 'گروه حساب', $pickerGroups, $pickerGroup], ['pickerParent', 'حساب کل', $pickerParents, $pickerParent]] as [$property, $label, $items, $current])
                    <section class="jd-branch" aria-label="{{ $label }}">
                        <h3>{{ $label }}</h3>
                        <div>
                            <button type="button" wire:click="$set('{{ $property }}', 0)" aria-pressed="{{ $current ? 'false' : 'true' }}">{{ $property === 'pickerGroup' ? 'همه گروه‌ها' : 'همه حساب‌های کل' }}</button>
                            @foreach($items as $item)
                                <button type="button" wire:key="{{ $property }}-{{ $item->id }}" wire:click="$set('{{ $property }}', {{ $item->id }})" aria-pressed="{{ $current === $item->id ? 'true' : 'false' }}">
                                    <bdi dir="ltr">{{ $item->code }}</bdi><span>{{ $item->name }}</span>
                                </button>
                            @endforeach
                        </div>
                    </section>
                @endforeach
            @endif
            <section class="jd-result-column">
                <h3>{{ $pickerKind === 'account' ? 'حساب معین' : 'اشخاص و طرف‌حساب‌ها' }}
                    <span wire:loading.delay.short wire:target="pickerSearch,pickerGroup,pickerParent,acceptSearch" role="status">در حال جست‌وجو…</span>
                </h3>
                <div class="acct-picker-results" aria-label="نتایج انتخاب" wire:key="results-{{ $pickerKind }}-{{ $pickerGroup }}-{{ $pickerParent }}-{{ md5($pickerSearch) }}"
                    wire:loading.class="acct-picker-pending" wire:target="pickerSearch,pickerGroup,pickerParent,acceptSearch"
                    @keydown.arrow-down.prevent="movePicker(1)" @keydown.arrow-up.prevent="movePicker(-1)">
                    @forelse($pickerResults as $item)
                        <button class="acct-picker-result" data-journal-option type="button" wire:key="journal-picker-{{ $pickerKind }}-{{ $item->id }}"
                            wire:click="pick({{ $item->id }})" wire:loading.attr="disabled" wire:target="pick,acceptSearch,pickerSearch,pickerGroup,pickerParent">
                            <bdi dir="ltr">{{ $item->code }}</bdi>
                            <span class="acct-picker-result-title">
                                <strong>{{ $item->name }}</strong>
                                @if($pickerKind === 'account')
                                    <small>{{ $item->category_name }} <i data-lucide="chevron-left" aria-hidden="true"></i> {{ $item->parent_name }}</small>
                                @endif
                            </span>
                            @if($pickerKind === 'account' && ($item->party_required || $item->detail_rule === 'required' || $item->center_rule === 'required'))
                                <span class="jd-obligations">
                                    @if($item->party_required || $item->detail_rule === 'required')<small>تفصیلی الزامی</small>@endif
                                    @if($item->center_rule === 'required')<small>مرکز یا پروژه الزامی</small>@endif
                                </span>
                            @endif
                        </button>
                    @empty
                        <p class="acct-muted" role="status">نتیجه‌ای پیدا نشد.</p>
                    @endforelse
                    @if($morePickerResults)
                        <button class="acct-button acct-small acct-picker-more" type="button" wire:click="morePickerResults"
                            wire:loading.attr="disabled" wire:target="morePickerResults">نمایش موارد بیشتر</button>
                    @endif
                </div>
            </section>
        </div>
        <footer class="acct-picker-footer">
            @if($pickerKind === 'party' && filled($rows[$pickerRow]['party_id'] ?? null))
                <button type="button" class="acct-button acct-small" wire:click="pick(null)">پاک کردن تفصیلی</button>
            @endif
            <span><kbd>↑ ↓</kbd> حرکت</span><span><kbd>Enter</kbd> انتخاب</span><span><kbd>Esc</kbd> بستن</span>
        </footer>
    </div>
</dialog>
