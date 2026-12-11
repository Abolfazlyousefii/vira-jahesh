@foreach($products as $index=>$p)
@php
    $summary=$summaries[$mode==='products'&&$p->group_id?'g'.$p->group_id:'p'.$p->id]??null;
    $family=$mode==='products' && $p->group_id;
    $name=$p->group?->name ?? $p->name;
    $code=$family ? ($p->group?->sku ?: $p->sku) : $p->sku;
    $mpn=$family ? ($p->group?->mpn ?: $p->mpn) : $p->mpn;
    $options=$p->options ?: array_filter(['رنگ'=>$p->color,'اندازه'=>$p->size]);
    $free=(int)($summary->free??0);
    $low=(int)($summary->low_count??0);
    $stockClass=$free<=0?'cp-red':($low?'cp-amber':'cp-green');
    $unit=$p->unit ?: 'عدد';
    $image=$p->imageUrl();
@endphp
<tr wire:key="product-row-{{ $p->id }}" class="cp-directory-row">
    <td class="cp-cell-select"><input type="checkbox" aria-label="انتخاب {{ $name }}" value="{{ $p->id }}" :checked="selectionAll?!excluded.includes({{ $p->id }}):selection.includes({{ $p->id }})" @change="selectProduct({{ $p->id }},$event.target.checked)"></td>
    <td class="cp-cell-product">
        <div class="cp-product">
            @if($image)<button type="button" class="cp-thumb" @click="$dispatch('catalog-image',{url:@js($image),name:@js($name)})" aria-label="تصویر {{ $name }}"><img src="{{ $image }}" alt="" loading="lazy" width="60" height="60"><span class="cp-thumb-zoom"><i data-lucide="expand"></i></span></button>
            @else<span class="cp-image-empty" aria-label="بدون تصویر"><i data-lucide="package-open"></i></span>@endif
            <div class="cp-product-info"><button class="cp-product-name" type="button" @click="$dispatch('catalog-detail',{id:{{ $p->id }},exact:@js($mode==='variants')})">{{ $name }}</button>
                <small class="cp-product-meta">{{ implode(' · ',array_filter([$p->brand,$p->category])) ?: 'بدون دسته' }}</small>
                @if($mode==='variants' && $p->group_id)<div class="cp-option-chips">@foreach($options as $key=>$value)<span>{{ $key }}: {{ $value }}</span>@endforeach</div>@endif
                @if(!$p->is_active || !$p->sale_enabled || ($p->group && !$p->group->sale_enabled))<em class="cp-badge cp-red">فروش متوقف</em>@endif
                @if($p->lifecycle!=='active')<em class="cp-badge cp-amber">{{ $p->lifecycle==='draft'?'پیش‌نویس':'بایگانی' }}</em>@endif
            </div>
        </div>
    </td>
    <td class="cp-cell-code" data-label="کد کالا" x-show="columns.includes('ids')">
        <div class="cp-code"><bdi data-number-format="latin">{{ $code }}</bdi><button type="button" class="cp-copy" @click="copyProductCode(@js($code))" aria-label="کپی کد {{ $code }}"><i data-lucide="copy" x-show="copiedCode!==@js($code)"></i><i data-lucide="check" x-show="copiedCode===@js($code)" x-cloak></i></button></div>
        @if($mpn)<small class="cp-mpn"><span>MPN</span> <bdi data-number-format="latin">{{ $mpn }}</bdi></small>@endif
    </td>
    <td class="cp-cell-variants" data-label="تنوع‌ها" x-show="columns.includes('variants')">
        @if($p->group_id)<button type="button" class="cp-variant-count" @click="$dispatch('catalog-detail',{id:{{ $p->id }},tab:'variants'})"><i data-lucide="layers-2"></i><span>@if($family){{ $summary->matching??1 }}@if(($summary->matching??1)!==$p->group->variants_count) / {{ $p->group->variants_count }}@endif تنوع@else مشاهده تنوع‌ها @endif</span><i data-lucide="chevron-left"></i></button>
        @else<span class="cp-simple">بدون تنوع</span>@endif
    </td>
    <td class="cp-cell-price" data-label="قیمت فروش" x-show="columns.includes('price')">
        @if($summary && $summary->low!==null)<strong class="cp-price"><bdi>{{ number_format($summary->low) }}@if($summary->low!==$summary->high) – {{ number_format($summary->high) }}@endif</bdi></strong><small>تومان @if($summary->low!==$summary->high) · بازهٔ تنوع‌ها @endif</small>
        @else<span class="cp-badge cp-amber">قیمت ثبت نشده</span>@endif
        @if($family && $summary && $summary->unpriced && $summary->low!==null)<small class="cp-unpriced">{{ $summary->unpriced }} تنوع بدون قیمت</small>@endif
    </td>
    @if($canStock)
        <td class="cp-cell-stock" data-label="فیزیکی" x-show="columns.includes('stock')"><button type="button" class="cp-stock-detail cp-stock-number" @click="$dispatch('catalog-detail',{id:{{ $p->id }},tab:'stock',exact:@js($mode==='variants')})" aria-label="موجودی انبارهای {{ $name }}">{{ number_format($summary->physical??0) }}</button><small>{{ $unit }}</small></td>
        <td class="cp-cell-free" data-label="آزاد" x-show="columns.includes('stock')"><button type="button" class="cp-stock-pill cp-stock-detail {{ $stockClass }}" @click="$dispatch('catalog-detail',{id:{{ $p->id }},tab:'stock',exact:@js($mode==='variants')})" aria-label="جزئیات موجودی آزاد {{ $name }}"><span class="cp-dot"></span><b>{{ number_format($free) }}</b></button><small>{{ $free<=0?'ناموجود':($low?($family?$low.' تنوع کم‌موجود':'کم‌موجود'):$unit) }}</small></td>
    @endif
    <td class="cp-cell-actions" x-data="productRowMenu" @click.outside="open=false" @keydown.escape.stop="closeAndFocus()">
        <button type="button" class="cp-button cp-row-menu" x-ref="toggle" @click="toggle()" :aria-expanded="open" aria-label="عملیات {{ $p->name }}">عملیات <i data-lucide="chevron-down"></i></button>
        <div class="cp-menu" x-ref="menu" x-show="open" x-cloak :style="{top:placement.top+'px',left:placement.left+'px',width:placement.width+'px',maxHeight:placement.maxHeight+'px'}">
            <div class="cp-menu-caption">{{ $name }}<bdi data-number-format="latin">{{ $code }}</bdi></div>
            @can('catalog.manage')
                <a href="{{ route('panel.catalog.edit', ['product'=>$p->id,...$context]) }}"><i data-lucide="square-pen"></i>ویرایش محصول</a>
                <a href="{{ route('panel.catalog.copy',['product'=>$p->id,...$context]) }}"><i data-lucide="copy-plus"></i>ساخت محصول مشابه</a>
                <a target="_blank" href="{{ route('panel.catalog.output',['filters'=>$filters,'selected'=>[$p->id],'output'=>'labels']) }}"><i data-lucide="scan-barcode"></i>چاپ برچسب</a>
            @endcan
            @if($canStock)<div class="cp-menu-divider"></div>
                <a href="{{ route('panel.catalog.operation',['product'=>$p->id,'operation'=>'ledger',...$context]) }}"><i data-lucide="history"></i>گردش کالا</a>
                @can('inventory.manage')
                    <a href="{{ route('panel.catalog.operation',['product'=>$p->id,'operation'=>'count',...$context]) }}"><i data-lucide="clipboard-check"></i>انبارگردانی</a>
                    <a href="{{ route('panel.catalog.operation',['product'=>$p->id,'operation'=>'transfer',...$context]) }}"><i data-lucide="arrow-left-right"></i>انتقال بین انبارها</a>
                    <a href="{{ route('panel.catalog.operation',['product'=>$p->id,'operation'=>'block',...$context]) }}"><i data-lucide="shield-ban"></i>مسدودی / رفع مسدودی</a>
                @endcan
            @endif
            @can('catalog.manage')<div class="cp-menu-divider"></div>
                <a href="{{ route('panel.catalog.operation',['product'=>$p->id,'operation'=>'sale',...$context]) }}"><i data-lucide="circle-pause"></i>توقف / فعال‌سازی فروش</a>
                <a class="cp-menu-muted" href="{{ route('panel.catalog.operation',['product'=>$p->id,'operation'=>'archive',...$context]) }}"><i data-lucide="archive"></i>بایگانی / بازگردانی</a>
            @endcan
        </div>
    </td>
</tr>
@endforeach
