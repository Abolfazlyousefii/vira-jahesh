<div class="cp-quick-body">
    <p class="cp-profile-help">@if($canStock)قیمت جاری و موجودی در {{ $scopeLabel ?: 'محدودهٔ انتخاب‌شده' }}؛@else قیمت جاری به تومان و مشخصات تنوع‌ها؛@endif برای بررسی یک تنوع، روی نام آن بزنید.</p>
    <div class="cp-table-wrap"><table class="cp-table cp-quick-table" aria-label="تنوع‌های محصول"><thead><tr><th>تنوع / کد</th><th>قیمت <small>تومان</small></th>@if($canStock)<th>فیزیکی / آزاد</th>@endif<th>فروش</th></tr></thead><tbody>
    @foreach($visibleMembers as $m)
        @php($options=$m->options ?: array_filter(['رنگ'=>$m->color,'اندازه'=>$m->size]))
        <tr wire:key="quick-variant-{{ $m->id }}"><td data-label="تنوع"><button type="button" class="cp-variant-name" wire:click="focusVariant({{ $m->id }})">{{ $options ? implode(' / ',array_values($options)) : $m->name }}<i data-lucide="chevron-left"></i></button><div class="cp-option-chips">@foreach($options as $key=>$value)<span>{{ $key }}: {{ $value }}</span>@endforeach</div><small><bdi data-number-format="latin">{{ $m->sku }}</bdi></small>@if($m->mpn)<small>MPN: <bdi data-number-format="latin">{{ $m->mpn }}</bdi></small>@endif @if($m->barcode)<small>بارکد: <bdi data-number-format="latin">{{ $m->barcode }}</bdi></small>@endif</td>
        <td data-label="قیمت">@if($m->price_toman===null)<span class="cp-badge cp-amber">ثبت نشده</span>@else<strong class="cp-price">{{ number_format($m->price_toman) }}</strong><small>تومان</small>@endif</td>
        @if($canStock)@php($free=$stocks[$m->id]['free']??0)<td data-label="فیزیکی / آزاد"><strong>{{ number_format($stocks[$m->id]['physical']??0) }}</strong><span class="cp-stock-pill {{ $free<=0?'cp-red':($free<=$m->minimum_stock?'cp-amber':'cp-green') }}">{{ number_format($free) }} آزاد</span><small>{{ $m->unit ?: 'عدد' }}@if($stocks[$m->id]['blocked']??0) · {{ number_format($stocks[$m->id]['blocked']) }} مسدود@endif</small><small>حداقل: {{ number_format($m->minimum_stock) }}</small></td>@endif
        @php($sellable=$m->is_active && $m->sale_enabled && (!$product->group || $product->group->sale_enabled) && $m->lifecycle==='active')
        <td data-label="فروش"><span class="cp-badge {{ $sellable?'cp-green':'cp-red' }}">{{ $sellable?'فعال':'متوقف' }}</span></td></tr>
    @endforeach
    </tbody></table></div>
    @if($members->isEmpty())<div class="cp-profile-empty"><i data-lucide="search-x"></i><h3>تنوعی پیدا نشد</h3><p>نام، کد یا ویژگی دیگری را جست‌وجو کنید.</p></div>@endif
    @if($visibleMembers->count()<$members->count())<div class="cp-more-variants"><span>{{ $visibleMembers->count() }} از {{ $members->count() }} تنوع مطابق</span><button type="button" class="cp-button" wire:click="moreVariants" wire:loading.attr="disabled">نمایش تنوع‌های بیشتر</button></div>@endif
</div>
