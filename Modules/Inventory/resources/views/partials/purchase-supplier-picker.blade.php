<div class="wd-field wd-purchase-supplier"
    x-data @warehouse-supplier-selected.window="$nextTick(() => $refs.changeSupplier?.focus())">
    <span class="wd-field-label">تأمین‌کننده <span aria-hidden="true">*</span></span>
    @if($selectedSupplier)
        <div class="wd-supplier-selected">
            <span class="wd-icon green"><i data-lucide="truck" aria-hidden="true"></i></span>
            <div><strong>{{ $selectedSupplier->name }}</strong>
                @if($selectedSupplier->party_id)<small><bdi>{{ 'P-'.str_pad((string) $selectedSupplier->party_id, 6, '0', STR_PAD_LEFT) }}</bdi></small>@endif
            </div>
            <button type="button" class="wd-btn wd-small" x-ref="changeSupplier" wire:click="$toggle('supplierPickerOpen')"
                aria-controls="purchase-supplier-results" aria-expanded="{{ $supplierPickerOpen ? 'true' : 'false' }}">تغییر</button>
        </div>
    @elseif(!$supplierPickerOpen)
        <button type="button" class="wd-btn" x-ref="changeSupplier" wire:click="$set('supplierPickerOpen', true)"
            aria-controls="purchase-supplier-results" aria-expanded="false"><i data-lucide="search" aria-hidden="true"></i> انتخاب تأمین‌کننده از اشخاص</button>
    @endif
    @if($supplierPickerOpen)
        <div class="wd-supplier-search" id="purchase-supplier-results" x-init="$nextTick(() => $refs.supplierSearch?.focus())"
            @keydown.escape.stop="$wire.$set('supplierPickerOpen', false).then(() => $nextTick(() => $refs.changeSupplier?.focus()))">
            <label class="wd-search"><i data-lucide="search" aria-hidden="true"></i>
                <input x-ref="supplierSearch" type="search" wire:model.live.debounce.300ms="supplierSearch" aria-label="جست‌وجوی تأمین‌کننده"
                    placeholder="نام، کد شخص یا شماره تماس…" maxlength="120"
                    @keydown.arrow-down.prevent="$el.closest('.wd-supplier-search').querySelector('[data-supplier-option]')?.focus()"
                    @keydown.enter.prevent="const choices=$el.closest('.wd-supplier-search').querySelectorAll('[data-supplier-option]:not(:disabled)'); if(choices.length === 1) choices[0].click()">
            </label>
            <div class="wd-supplier-results" role="group" aria-label="نتایج جست‌وجوی تأمین‌کننده">
                @forelse($suppliers as $person)
                    <button class="wd-supplier-option" type="button" wire:key="purchase-person-{{ $person->id }}" wire:click="selectSupplier({{ $person->id }})" data-supplier-option wire:loading.attr="disabled" wire:target="supplierSearch,selectSupplier">
                        <strong>{{ $person->name }}</strong><small>@if($person->party_id)<bdi>{{ 'P-'.str_pad((string) $person->party_id, 6, '0', STR_PAD_LEFT) }}</bdi>@endif @if($person->phone) · <bdi>{{ $person->phone }}</bdi>@endif</small>
                    </button>
                @empty
                    <small wire:loading.remove wire:target="supplierSearch">تأمین‌کننده فعالی پیدا نشد.</small>
                @endforelse
            </div>
            <small wire:loading wire:target="supplierSearch" role="status">در حال جست‌وجو…</small>
        </div>
    @endif
    @if($canAddParty && !$selectedSupplier)
        <a class="wd-party-link" href="{{ route('panel.parties.create', ['role'=>'supplier']) }}" target="_blank" rel="noopener">تعریف تأمین‌کننده در اشخاص <i data-lucide="external-link" aria-hidden="true"></i></a>
    @endif
    @error('supplier_id')<small class="wd-error" role="alert">{{ $message }}</small>@enderror
    @error('supplierId')<small class="wd-error" role="alert">{{ $message }}</small>@enderror
</div>
