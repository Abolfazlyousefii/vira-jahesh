<div x-data="commerceDialog" @catalog-quick-open.window="$nextTick(()=>open($refs.product))">
@if($product)
<dialog data-commerce-dialog class="cp-quick cp-profile" wire:ignore.self x-ref="product" @close="$wire.close();restore()" aria-labelledby="cp-quick-title" @keydown.escape.prevent.stop="$refs.product.close()">
    <header><div><span class="cp-overline">پروندهٔ کالا / {{ $exactSku?'تنوع انتخاب‌شده':'کل محصول' }}</span><h2 id="cp-quick-title">{{ $product->group?->name??$product->name }}</h2></div><button type="button" class="cp-button cp-square" @click="$refs.product.close()" aria-label="بستن جزئیات محصول">×</button></header>
    <div class="cp-quick-content" x-ref="profileContent">
        <section class="cp-quick-product">
            @if($product->imageUrl())<button type="button" class="cp-quick-photo" x-data="{large:false}" @click="large=!large" :class="large?'is-large':''" aria-label="بزرگ‌نمایی تصویر محصول"><img src="{{ $product->imageUrl() }}" alt="{{ $product->group?->name??$product->name }}"></button>@else<span class="cp-quick-photo cp-image-empty"><i data-lucide="package-open"></i></span>@endif
            <div class="cp-profile-identity"><p>{{ implode(' · ',array_filter([$product->brand,$product->category])) ?: 'بدون دسته' }}</p><bdi data-number-format="latin">{{ $exactSku ? $product->sku : ($product->group?->sku ?: $product->sku) }}</bdi><span class="cp-badge cp-purple">{{ $memberCount }} {{ $product->group_id?'تنوع':'قلم' }}</span>
                @if($exactSku && $product->options)<div class="cp-option-chips">@foreach($product->options as $key=>$value)<span>{{ $key }}: {{ $value }}</span>@endforeach</div>@endif
                @if($product->mpn)<small>MPN: <bdi data-number-format="latin">{{ $product->mpn }}</bdi></small>@endif
            </div>
            @if($exactSku && $product->group_id)<button type="button" class="cp-button cp-family-back" wire:click="showFamily"><i data-lucide="layers-2"></i>کل محصول</button>@endif
            @if($product->description)<details class="cp-profile-description"><summary>توضیحات کالا</summary><p>{{ $product->description }}</p></details>@endif
        </section>
        @if($canStock)
            <div class="cp-profile-scope"><span><i data-lucide="boxes"></i>{{ $scopeLabel }}<small>{{ $exactSku?'فقط تنوع انتخاب‌شده':'جمع کل تنوع‌های محصول' }}</small></span>@if($scopeWarehouse!=='')<button class="cp-link-button" type="button" wire:click="chooseWarehouse">همهٔ انبارها</button>@endif</div>
            <div class="cp-profile-metrics">
                @foreach(['physical'=>['فیزیکی','package','blue'],'blocked'=>['مسدود','shield-ban','purple'],'free'=>['آزاد برای فروش','check','green']] as $key=>[$label,$icon,$accent])
                    <section class="cp-profile-metric cp-metric-{{ $accent }}" aria-label="{{ $label }}"><span><i data-lucide="{{ $icon }}"></i>{{ $label }}</span>@foreach($stockTotals as $unit=>$values)<div><strong>{{ number_format($values[$key]) }}</strong><small>{{ $unit }}</small></div>@endforeach</section>
                @endforeach
            </div>
        @endif
        <div class="cp-profile-tabs" role="tablist" aria-label="بخش‌های پروندهٔ کالا" x-data="{move(event){const tabs=[...this.$el.querySelectorAll('[role=tab]')];const i=tabs.indexOf(event.target);if(i<0)return;const next=event.key==='Home'?0:event.key==='End'?tabs.length-1:(i+(event.key==='ArrowLeft'?1:-1)+tabs.length)%tabs.length;tabs[next].focus()}}" @keydown.left.prevent="move($event)" @keydown.right.prevent="move($event)" @keydown.home.prevent="move($event)" @keydown.end.prevent="move($event)">
            @foreach(($canStock ? ['stock'=>['موجودی انبارها','boxes'],'variants'=>['تنوع‌ها','layers-2'],'history'=>['گردش کالا','history']] : ['variants'=>['تنوع‌ها','layers-2']]) as $key=>[$label,$icon])
                <button type="button" id="cp-profile-tab-{{ $key }}" role="tab" tabindex="{{ $tab===$key?'0':'-1' }}" aria-selected="{{ $tab===$key?'true':'false' }}" aria-controls="cp-profile-panel" class="{{ $tab===$key?'is-current':'' }}" wire:click="changeTab('{{ $key }}')"><i data-lucide="{{ $icon }}"></i>{{ $label }}</button>
            @endforeach
            <span class="cp-profile-busy" wire:loading role="status">در حال دریافت…</span>
        </div>
        <section id="cp-profile-panel" role="tabpanel" aria-labelledby="cp-profile-tab-{{ $tab }}" class="cp-profile-panel">
            @if($canStock && $tab==='stock')
                <div class="cp-profile-section-title"><h3>تفکیک موجودی در انبارها</h3><span>{{ $warehouseRows->count() }} انبار</span></div>
                <p class="cp-profile-help">آزاد = فیزیکی − مسدود. این مقدار رزرو سفارش نیست.</p>
                <div class="cp-warehouse-list">
                @forelse($warehouseRows as $row)
                    @php
                        $w=$row['warehouse'];
                    @endphp
                    <article class="cp-warehouse-card {{ (string)$w->id===$scopeWarehouse?'is-selected':'' }}" wire:key="profile-warehouse-{{ $w->id }}">
                        <div class="cp-warehouse-card-head"><span><i data-lucide="boxes"></i><strong>{{ $w->name }}</strong></span><button type="button" class="cp-link-button" wire:click="chooseWarehouse({{ $w->id }})" aria-label="بررسی موجودی در {{ $w->name }}">{{ (string)$w->id===$scopeWarehouse?'انتخاب‌شده':'بررسی این انبار' }}<i data-lucide="chevron-left"></i></button></div>
                        @foreach($row['totals'] as $unit=>$values)
                            <dl class="cp-warehouse-quantities"><div><dt>فیزیکی</dt><dd>{{ number_format($values['physical']) }} <small>{{ $unit }}</small></dd></div><div><dt>مسدود</dt><dd class="cp-text-purple">{{ number_format($values['blocked']) }} <small>{{ $unit }}</small></dd></div><div><dt>آزاد</dt><dd class="{{ $values['free']>0?'cp-text-green':'cp-text-red' }}">{{ number_format($values['free']) }} <small>{{ $unit }}</small>@if($values['free']===0)<span>ناموجود</span>@endif</dd></div></dl>
                        @endforeach
                    </article>
                @empty
                    <div class="cp-profile-empty"><i data-lucide="boxes"></i><h3>هنوز انباری تعریف نشده است</h3><p>پس از تعریف انبار، موجودی واقعی آن اینجا نمایش داده می‌شود.</p></div>
                @endforelse
                </div>
            @elseif($tab==='variants')
                <div class="cp-quick-search"><label class="cp-search"><i data-lucide="search"></i><input type="search" wire:model.live.debounce.300ms="search" aria-label="جست‌وجو در تنوع‌های محصول" placeholder="نام، ویژگی یا شناسه تنوع..."></label><small role="status">{{ $members->count() }} از {{ $memberCount }}</small></div>
                @include('catalog::livewire.product-profile-variants')
            @elseif($canStock && $tab==='history')
                <div class="cp-profile-section-title"><h3>گردش‌های ثبت‌شده</h3><span>{{ number_format($ledger->total()) }} رویداد</span></div>
                <label class="cp-history-warehouse">محدودهٔ انبار<select aria-label="انبار گردش کالا" wire:change="chooseWarehouse($event.target.value)"><option value="0" @selected($scopeWarehouse==='')>همهٔ انبارها</option>@foreach($warehouses as $w)<option value="{{ $w->id }}" @selected((string)$w->id===$scopeWarehouse)>{{ $w->name }}</option>@endforeach</select></label>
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
        </section>
    </div>
    <footer><span class="cp-quick-unit">{{ $exactSku?'تنوع انتخاب‌شده':'کل محصول' }} · قیمت جاری به تومان</span>@can('catalog.manage')<a class="cp-button cp-primary" href="{{ route('panel.catalog.edit',['product'=>$product->id,...$context]) }}"><i data-lucide="square-pen"></i>ویرایش محصول</a>@endcan<button type="button" class="cp-button" @click="$refs.product.close()">بستن</button></footer>
</dialog>
@endif
</div>
