<div class="vd-search">
    <i data-lucide="search"></i>
    <input type="search" aria-label="جست‌وجو در تنوع‌ها" placeholder="مدل، ویژگی یا کد تنوع…" wire:model.live.debounce.300ms="search">
    <small role="status">{{ $members->count() }} نتیجه</small>
</div>
<div class="vd-lines">
    <div class="vd-vline"><span>تنوع و کد</span><span>قیمت (تومان)</span><span>@if($canStock)آزاد@endif</span><span>فروش</span></div>
    @foreach($visibleMembers as $m)
        @php
            $options=$m->options ?: array_filter(['رنگ'=>$m->color,'اندازه'=>$m->size]);
            $sellable=$m->is_active && $m->sale_enabled && (!$product->group || $product->group->sale_enabled) && $m->lifecycle==='active';
        @endphp
        <button type="button" class="vd-vline" wire:key="quick-variant-{{ $m->id }}" wire:click="focusVariant({{ $m->id }})">
            <span><strong dir="auto" data-number-format="latin">{{ $options ? implode(' / ',array_values($options)) : $m->name }}</strong>
                <small><bdi dir="ltr" data-number-format="latin">{{ $m->sku }}</bdi>@if($m->mpn) · <bdi dir="ltr" data-number-format="latin">{{ $m->mpn }}</bdi>@endif</small>
                @if($m->barcode)<small>بارکد <bdi dir="ltr" data-number-format="latin">{{ $m->barcode }}</bdi></small>@endif
            </span>
            <bdi>{{ $m->price_toman===null?'ثبت نشده':number_format($m->price_toman) }}</bdi>
            <b>@if($canStock){{ number_format($stocks[$m->id]['free']??0) }} {{ $m->unit }}@endif</b>
            <small>{{ $m->lifecycle==='draft'?'پیش‌نویس':($sellable?'فعال':'متوقف') }}</small>
        </button>
    @endforeach
</div>
@if($members->isEmpty())<div class="vd-empty">تنوعی پیدا نشد</div>@endif
@if($visibleMembers->count()<$members->count())
    <button type="button" class="vd-btn" wire:click="moreVariants" wire:loading.attr="disabled">نمایش تنوع‌های بیشتر</button>
@endif
