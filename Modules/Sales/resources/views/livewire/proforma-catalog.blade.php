<section class="ic-catalog-view ic-catalog-list-view">
    <div class="ic-list-tools">
        <label class="ic-search">
            <i data-lucide="search" aria-hidden="true"></i>
            <input autofocus type="search" wire:model.live.debounce.300ms="search" placeholder="نام، کد یا بارکد کالا"
                aria-label="جست‌وجو در فهرست کالاها" maxlength="160" autocomplete="off">
        </label>
        <select wire:model.live="category" aria-label="دسته‌بندی کالا">
            <option value="">همهٔ دسته‌ها</option>
            @foreach($categories as $cat)<option>{{ $cat }}</option>@endforeach
        </select>
        <label class="ic-checkbox"><input type="checkbox" wire:model.live="onlyAvailable"> فقط موجود</label>
    </div>
    <div class="ic-list-status" aria-live="polite">
        <span wire:loading.delay wire:target="search,category,onlyAvailable">در حال جست‌وجو…</span>
        <span wire:loading.remove wire:target="search,category,onlyAvailable">{{ number_format($cards->total()) }} کالا</span>
        @error('items')<span class="ic-error" role="alert">{{ $message }}</span>@enderror
        @error('autosave')<span class="ic-error" role="alert">{{ $message }}</span>@enderror
    </div>
    <div class="ic-product-list" wire:loading.class="ic-pending" wire:target="search,category,onlyAvailable">
        @forelse($cards as $card)
            @php
                $variantsForCard = $card->group?->variants ?? collect([$card]);
                $variantsWithStock = $variantsForCard->filter(fn ($sku) => ($stock[$sku->id] ?? 0) > 0);
                $variantCount = $variantsForCard->count();
                $productName = $card->group?->name ?? $card->name;
                $selectedCount = collect($items)->whereIn('product_id', $variantsForCard->pluck('id'))->count();
            @endphp
            <article class="ic-list-row" wire:key="ic-product-{{ $card->id }}">
                <div class="ic-product">
                    <x-product-visual :product="$card" />
                    <div><strong>{{ $productName }}</strong>
                        <small><bdi>{{ $card->group?->sku ?? $card->sku }}</bdi>@if($variantCount > 1) · {{ $variantCount }} تنوع @endif</small>
                        @if($selectedCount)<small class="ic-selected-count">{{ $selectedCount }} ردیف انتخاب شده</small>@endif
                    </div>
                </div>
                <span @class(['ic-list-stock', 'ic-stock-text' => $variantsWithStock->isNotEmpty(), 'ic-list-unavailable' => $variantsWithStock->isEmpty()])>
                    @if($variantsWithStock->isEmpty())
                        ناموجود
                    @elseif($variantCount > 1)
                        {{ $variantsWithStock->count() }} تنوع موجود
                    @else
                        {{ number_format($stock[$card->id] ?? 0) }} {{ $card->unit ?: 'عدد' }}
                    @endif
                </span>
                <span class="ic-list-price">@if($variantCount > 1)از @endif<strong>{{ number_format($card->lowest_price) }}</strong> تومان</span>
                <button class="ic-button {{ $variantCount > 1 ? 'quiet' : 'ic-add-products' }}" type="button"
                    wire:click="pickProduct({{ $card->id }})" wire:loading.attr="disabled" wire:target="pickProduct"
                    aria-label="{{ $variantCount > 1 ? 'انتخاب تنوع' : 'افزودن' }} {{ $productName }}" @disabled($variantsWithStock->isEmpty())>
                    {{ $variantCount > 1 ? 'انتخاب تنوع' : 'افزودن' }}
                </button>
            </article>
        @empty
            <div class="ic-empty">کالایی با این جست‌وجو پیدا نشد.</div>
        @endforelse
        @if($cards->hasPages())<div class="ic-pagination">{{ $cards->links() }}</div>@endif
    </div>
    <footer class="ic-catalog-footer">
        <span>{{ count($items) }} ردیف · <strong>{{ $total !== null ? number_format($total) : '—' }} تومان</strong></span>
        <button class="ic-button ic-submit" type="button" wire:click="closeCatalog">پایان انتخاب</button>
    </footer>
</section>
