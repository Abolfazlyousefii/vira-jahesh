<div class="stocktake-item">
    @php($stocktakeImage = $line->product?->imageUrl())
    @if($stocktakeImage)<img alt="" src="{{ $stocktakeImage }}" loading="lazy" width="44" height="44">
    @else<span class="stocktake-item-icon"><i data-lucide="package" aria-hidden="true"></i></span>@endif
    <div><strong>{{ $line->name }}</strong>
        <small><bdi>{{ $line->sku }}</bdi>@if($line->variant)<span> · {{ $line->variant }}</span>@endif</small>
        <small>{{ $line->unit ?: 'واحد ثبت نشده' }}</small>
    </div>
</div>
