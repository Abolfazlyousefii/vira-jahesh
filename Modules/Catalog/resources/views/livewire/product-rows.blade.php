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
    $physical=(int)($summary->physical??0);
    $mixed=($summary->unit_count??1)>1;
    $unit=$p->unit ?: 'عدد';
    $image=$p->imageUrl();
    $title=$mode==='variants' && $options ? implode(' / ',array_values($options)) : $name;
    $meta=$mode==='variants' && $options ? $name : (implode(' · ',array_filter([$p->brand,$p->category])) ?: 'بدون دسته');
    $active=($p->group && (!$p->group->sale_enabled || $p->group->lifecycle!=='active')) ? 0 : ($summary->active_count ?? (int)($p->sale_enabled && $p->is_active));
    $state=match($p->lifecycle){'draft'=>'پیش‌نویس','archived'=>'بایگانی',default=>!$active?'متوقف':($active<($summary->matching??1)?'بخشی فعال':'فعال')};
@endphp
<div role="row" wire:key="product-row-{{ $mode }}-{{ $p->id }}" class="vd-row vd-data">
    <div role="cell" class="vd-ident">
        <div class="vd-identity">
            @can('catalog.manage')
                <input class="vc-check" type="checkbox" aria-label="انتخاب {{ $title }}" value="{{ $p->id }}" :checked="selectionAll?!excluded.includes({{ $p->id }}):selection.includes({{ $p->id }})" @change="selectProduct({{ $p->id }},$event.target.checked)">
            @endcan
            @if($image)
                <button type="button" class="vd-thumb" @click="$dispatch('catalog-image',{url:@js($image),name:@js($name)})" aria-label="تصویر {{ $name }}"><img src="{{ $image }}" alt="" loading="lazy" width="46" height="46"></button>
            @else
                <span class="vd-thumb" aria-label="بدون تصویر"><i data-lucide="package-open"></i></span>
            @endif
            <button type="button" class="vd-text" @click="$dispatch('catalog-detail',{id:{{ $p->id }},tab:'{{ $family?'variants':'overview' }}',exact:@js($mode==='variants')})">
                <strong dir="auto" data-number-format="latin">{{ $title }}</strong>
                <small>{{ $meta }}</small>
            </button>
        </div>
    </div>
    <div role="cell" class="vd-id" x-show="columns.includes('ids')">
        <button type="button" class="vd-code" @click="copyProductCode(@js($code))" aria-label="کپی کد {{ $code }}"><bdi dir="ltr" data-number-format="latin">{{ $code }}</bdi><i data-lucide="copy"></i></button>
        @if($mpn)<small class="vc-mpn"><bdi data-number-format="latin">MPN {{ $mpn }}</bdi></small>@endif
    </div>
    <div role="cell" class="vd-type" x-show="columns.includes('variants')">
        @if($p->group_id)
            <button type="button" class="vd-variant" @click="$dispatch('catalog-detail',{id:{{ $p->id }},tab:'variants'})" aria-label="نمایش تنوع‌های {{ $name }}">
                <span>@if($family && ($summary->matching??1)<$p->group->variants_count){{ $summary->matching }} از {{ $p->group->variants_count }}@else{{ $p->group->variants_count }} تنوع@endif</span><i data-lucide="chevron-left"></i>
            </button>
        @else<span class="vd-muted" title="بدون تنوع">ساده</span>@endif
    </div>
    <div role="cell" class="vd-money" x-show="columns.includes('price')">
        @if($summary && $summary->low!==null)
            <bdi dir="ltr">{{ number_format($summary->low) }}@if($summary->low!==$summary->high) – {{ number_format($summary->high) }}@endif</bdi><small> تومان</small>
            @if($family && $summary->unpriced)<span class="vc-unpriced">{{ $summary->unpriced }} تنوع بدون قیمت</span>@endif
        @else<span class="vd-muted" title="قیمت ثبت نشده">بدون قیمت</span>@endif
    </div>
    @if($canStock)
        <div role="cell" class="vd-stock" x-show="columns.includes('stock')">
            <button type="button" @click="$dispatch('catalog-detail',{id:{{ $p->id }},tab:'stock',exact:@js($mode==='variants')})" aria-label="جزئیات موجودی آزاد {{ $title }}" class="{{ $free<=0?'empty':($low?'low':'ok') }}">
                @if($mixed)<span>تفکیک واحدها</span>
                @else
                    <span><b>{{ number_format($free) }}</b> / <span>{{ number_format($physical) }}</span> <small>{{ $unit }}</small></span>
                    @if($free<=0 || $low)<small class="vd-warning">{{ $free<=0?'ناموجود':($family?$low.' قلم کم‌موجود':'کم‌موجود') }}</small>
                    @else<span class="vd-bar" aria-hidden="true"><i style="width:{{ $physical>0?min(100,round(100*$free/$physical)):0 }}%"></i></span>@endif
                @endif
            </button>
        </div>
    @endif
    <div role="cell" class="vd-state"><span class="vd-badge {{ $state==='فعال'?'enabled':(in_array($state,['پیش‌نویس','بخشی فعال'])?'draft':'') }}">{{ $state }}</span></div>
    <div role="cell" class="vd-more" x-data="productRowMenu" @click.outside="open=false" @keydown.escape.stop="closeAndFocus()">
        <button type="button" class="vd-icon" x-ref="toggle" @click="toggle()" :aria-expanded="open" aria-label="عملیات {{ $title }}" title="عملیات"><i data-lucide="ellipsis"></i></button>
        <div class="cp-menu" x-ref="menu" x-show="open" x-cloak :style="{top:placement.top+'px',left:placement.left+'px',width:placement.width+'px',maxHeight:placement.maxHeight+'px'}">
            <button class="cp-menu-caption" type="button" @click="open=false;$dispatch('catalog-detail',{id:{{ $p->id }},tab:'spec',exact:@js($mode==='variants')})">{{ $name }}<bdi data-number-format="latin">{{ $code }}</bdi></button>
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
    </div>
</div>
@endforeach
