<div x-data="commerceDialog" @catalog-quick-open.window="$nextTick(()=>open($refs.product))">
@if($product)
<dialog data-commerce-dialog class="vd-modal vd-profile" wire:ignore.self @click.self="$refs.product.close()" x-ref="product" @close="$wire.close();restore()" aria-labelledby="cp-quick-title" @keydown.escape.prevent.stop="$refs.product.close()">
    <div class="vd-drawer">
        <header class="vd-profile-head">
            @if($product->imageUrl())
                <button class="vd-thumb" x-data="{large:false}" @click="large=!large" :class="{'vc-zoom':large}" :aria-expanded="large" aria-label="بزرگ‌نمایی تصویر محصول"><img src="{{ $product->imageUrl() }}" alt=""></button>
            @else
                <span class="vd-thumb"><i data-lucide="package-open"></i></span>
            @endif
            <div><h2 id="cp-quick-title">{{ $product->group?->name??$product->name }}</h2>
                <p><bdi dir="ltr" data-number-format="latin">{{ $exactSku?$product->sku:($product->group?->sku?:$product->sku) }}</bdi> · {{ implode(' · ',array_filter([$product->category,$product->brand])) ?: 'بدون دسته' }}</p>
            </div>
            <button type="button" class="vd-icon" autofocus aria-label="بستن جزئیات محصول" @click="$refs.product.close()"><i data-lucide="x"></i></button>
        </header>
        <div class="vd-tabs">
            @foreach(['variants'=>'تنوع‌ها','stock'=>'موجودی انبارها','history'=>'گردش کالا','spec'=>'مشخصات'] as $key=>$label)
                @continue(!$canStock && in_array($key,['stock','history']))
                @continue(!$product->group_id && $key==='variants' && $tab!=='variants')
                <button type="button" aria-pressed="{{ $tab===$key?'true':'false' }}" wire:click="changeTab('{{ $key }}')">{{ $label }}@if($key==='variants') <span>{{ $memberCount }}</span>@endif</button>
            @endforeach
        </div>
        <div class="vd-drawer-body" wire:key="profile-body-{{ $tab }}-{{ $product->id }}">
            @if($product->group_id && ($exactSku || $familyCount!==$memberCount))
                <div class="vd-scope"><b dir="auto">{{ $exactSku ? (implode(' / ', $product->options?:array_filter([$product->color,$product->size])) ?: $product->sku) : $memberCount.' از '.$familyCount.' تنوع مطابق فیلتر' }}</b>
                    <button class="vd-link" wire:click="showFamily">کل محصول</button>
                </div>
            @endif
            @if($canStock && $tab!=='spec')
                <div class="vd-scope">
                    <span>{{ $exactSku?'تنوع انتخاب‌شده':($product->group_id?$memberCount.' تنوع':'موجودی کالا') }}</span>
                    <select aria-label="محدودهٔ انبار در پرونده" wire:change="chooseWarehouse($event.target.value)">
                        <option value="0" @selected(!$scopeWarehouse)>همهٔ انبارها</option>
                        @foreach($warehouses as $w)<option value="{{ $w->id }}" @selected((string)$w->id===$scopeWarehouse)>{{ $w->name }}</option>@endforeach
                    </select>
                </div>
                @foreach($stockTotals as $unit=>$t)
                    <div class="vd-totals">
                        @foreach(['فیزیکی'=>$t['physical'],'مسدود'=>$t['blocked'],'رزرو فعال'=>$t['physical']-$t['blocked']-$t['free'],'آزاد'=>$t['free']] as $label=>$value)
                            <div @class(['vd-highlight'=>$label==='آزاد' && $value>0])><small>{{ $label }}</small><b>{{ number_format($value) }} <small>{{ $unit }}</small></b></div>
                        @endforeach
                    </div>
                @endforeach
                <p class="vd-formula">آزاد = فیزیکی − مسدود − رزرو فعال</p>
            @endif
            @if($tab==='stock' && $canStock)
                <section>
                    <div class="vd-split"><h3>موجودی انبارها</h3><span>{{ $scopeLabel }}</span></div>
                    <div class="vd-breakdown">
                        <div><span>انبار</span><span>فیزیکی</span><span>مسدود</span><span>رزرو</span><span>آزاد</span></div>
                        @forelse($warehouseRows as $row)
                            @continue($scopeWarehouse && (string)$row['warehouse']->id!==$scopeWarehouse)
                            @foreach($row['totals'] as $unit=>$t)
                                <div><button class="vd-link" wire:click="chooseWarehouse({{ $row['warehouse']->id }})">{{ $row['warehouse']->name }}@if(count($stockTotals)>1) · {{ $unit }}@endif</button>
                                    @foreach([$t['physical'],$t['blocked'],$t['physical']-$t['blocked']-$t['free'],$t['free']] as $value)<span>{{ number_format($value) }}</span>@endforeach
                                </div>
                            @endforeach
                        @empty
                            <p>انباری ثبت نشده است.</p>
                        @endforelse
                    </div>
                    @if($scopeWarehouse)<button class="vd-link" wire:click="chooseWarehouse(0)">بازگشت به همهٔ انبارها</button>@endif
                </section>
            @elseif($tab==='variants')
                @include('catalog::livewire.product-profile-variants')
            @elseif($tab==='spec')
                <section class="vd-facts">
                    @php
                        $prices=$scope->pluck('price_toman')->filter(fn($price)=>$price!==null);
                    @endphp
                    <div class="vd-split"><span>قیمت فروش</span><b>{{ $prices->isEmpty()?'ثبت نشده':number_format($prices->min()).($prices->min()!==$prices->max()?' تا '.number_format($prices->max()):'').' تومان' }}</b></div>
                    @foreach(['برند'=>$product->brand,'دستهٔ کالا'=>$product->category,'واحد'=>$scope->pluck('unit')->unique()->implode('، '),'پارت‌نامبر'=>$exactSku?$product->mpn:($product->group?->mpn??(!$product->group_id?$product->mpn:null))] as $label=>$value)
                        <div class="vd-split"><span>{{ $label }}</span><bdi data-number-format="latin">{{ $value?:'—' }}</bdi></div>
                    @endforeach
                    @if($exactSku || !$product->group_id)
                        @foreach(['بارکد داخلی'=>$product->barcode,'GTIN'=>$product->gtin,'حداقل موجودی'=>$product->minimum_stock] as $label=>$value)
                            <div class="vd-split"><span>{{ $label }}</span><bdi dir="ltr" data-number-format="latin">{{ $value??'—' }}</bdi></div>
                        @endforeach
                    @endif
                @if($product->specs && \Modules\Catalog\Support\CatalogFeatures::enabled('library'))
                    <div class="cp-option-chips">@foreach($product->specs as $spec)@if(($spec['value']??'')!=='')<span>{{ $spec['name'] }} · {{ $spec['value'] }}</span>@endif @endforeach</div>
                @endif
                @if(($exactSku||!$product->group_id) && $product->aliases && \Modules\Catalog\Support\CatalogFeatures::enabled('compatibility'))<p>نام‌های سازگار · {{ $product->aliases }}</p>@endif
                    @if($product->description)<p>{{ $product->description }}</p>@endif
                </section>
            @elseif($canStock && $tab==='history')
                <div class="cp-history-list">
                @forelse($ledger as $entry)
                    @php
                        [$referenceType,$referenceId]=array_pad(explode(':',$entry->reference??'',2),2,null);
                        $referenceLabel=['product-operation'=>'عملیات انبار','stock-document'=>'سند انبار','sale'=>'فروش','sale-return'=>'مرجوعی فروش'][$referenceType]??null;
                    @endphp
                    <article class="cp-history-entry" wire:key="profile-movement-{{ $entry->id }}">
                        <span class="cp-history-icon {{ $entry->blocked_delta ? 'is-block' : ($entry->delta>0?'is-in':'is-out') }}"><i data-lucide="{{ $entry->blocked_delta?'shield-ban':($entry->delta>0?'arrow-down':'arrow-up') }}"></i></span>
                        <div class="cp-history-copy"><strong>{{ $entry->reason }}</strong><p>{{ $entry->warehouse->name }} · {{ $entry->user?->name ?: 'ثبت‌کننده نامشخص' }}</p><small>{{ \Morilog\Jalali\Jalalian::fromCarbon($entry->created_at->timezone('Asia/Tehran'))->format('Y/m/d · H:i') }}@if($referenceLabel)<span> · {{ $referenceLabel }}@if(in_array($referenceType,['product-operation','stock-document']) && ctype_digit($referenceId??'')) #{{ $referenceId }}@endif</span>@endif</small>@if(!$exactSku && $product->group_id)<small>{{ $entry->product?->name }} · <bdi data-number-format="latin">{{ $entry->product?->sku }}</bdi></small>@endif</div>
                        <div class="cp-history-delta"><bdi>{{ $entry->delta>0?'+':'' }}{{ number_format($entry->delta) }}</bdi><small>{{ $entry->product?->unit ?: 'عدد' }} فیزیکی</small>@if($entry->blocked_delta)<span class="cp-text-purple"><bdi>{{ $entry->blocked_delta>0?'+':'' }}{{ number_format($entry->blocked_delta) }}</bdi> مسدود</span>@endif</div>
                    </article>
                @empty
                    <div class="cp-profile-empty"><i data-lucide="history"></i><h3>گردشی در این محدوده ثبت نشده است</h3><p>فقط رویدادهای واقعی همین کالا و انبار نمایش داده می‌شوند.</p></div>
                @endforelse
                </div>
                @if($ledger->hasPages())<nav class="cp-history-pagination" aria-label="مرور گردش کالا"><button type="button" class="cp-button" wire:click="previousPage('productHistoryPage')" @disabled($ledger->onFirstPage())>گردش‌های جدیدتر</button><span>{{ $ledger->firstItem() }} تا {{ $ledger->lastItem() }}</span><button type="button" class="cp-button" wire:click="nextPage('productHistoryPage')" @disabled(!$ledger->hasMorePages())>گردش‌های قدیمی‌تر</button></nav>@endif
            @endif
        </div>
        <footer class="vd-foot">
            @can('catalog.manage')
                <a class="vd-btn primary" href="{{ route('panel.catalog.edit',['product'=>$product->id,...$context]) }}"><i data-lucide="square-pen"></i>ویرایش محصول</a>
                <a class="vd-btn" href="{{ route('panel.catalog.copy',['product'=>$product->id,...$context]) }}"><i data-lucide="copy"></i>کپی کالا</a>
            @endcan
            <button type="button" class="vd-btn" @click="$refs.product.close()">بستن</button>
        </footer>
    </div>
</dialog>
@endif
</div>
