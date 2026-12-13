@php
    use Modules\Inventory\Actions\WarehouseDocumentDirectory;

    $separateArchive = $documentKind !== '';
    $relatedArchive = in_array($documentKind, ['sale-return', 'stock-count'], true);
    $returnFilters = ['return_filters' => [...$this->filters(), 'loaded' => $limit > 20 ? $limit : null], 'return_purchases' => $purchases ? 1 : 0, 'return_archive' => $documentKind ?: null];
    $exportFilters = $separateArchive ? [...$this->filters(), 'documentKind' => $documentKind] : $this->filters();
    $exportRoute = $separateArchive ? 'panel.inventory.types' : 'panel.inventory.documents';
    $hasFilters = (bool) array_diff_key($this->filters(), array_flip($separateArchive ? ['kind', 'sort'] : ['sort']));
    $advanced = array_filter([
        $actor ? 'ثبت‌کننده: '.($actors->firstWhere('user_id', $actor)?->actor ?? 'کاربر انتخاب‌شده') : null,
        $supplier ? 'تأمین‌کننده: '.($suppliers->firstWhere('id', $supplier)?->name ?? 'تأمین‌کنندهٔ انتخاب‌شده') : null,
        $from ? 'از '.\Morilog\Jalali\Jalalian::fromCarbon(\Carbon\Carbon::parse($from, 'Asia/Tehran'))->format('Y/m/d') : null,
        $to ? 'تا '.\Morilog\Jalali\Jalalian::fromCarbon(\Carbon\Carbon::parse($to, 'Asia/Tehran'))->format('Y/m/d') : null,
    ]);
    $accents = ['receipt' => 'green', 'issue' => 'rose', 'transfer' => 'blue', 'showroom' => 'blue', 'purchase' => 'teal', 'sale-return' => 'violet', 'stock-count' => 'amber'];
@endphp
<div @class(['wd-workspace wd-unified', 'wd-kind-archive' => $separateArchive]) x-data="commerceDialog"
    @warehouse-close.window="$refs.filters?.close()"
    @warehouse-preview.window="$nextTick(() => open($refs.preview, opener))">
    <header class="wd-heading wd-workspace-heading">
        <div class="wd-title">
            <span class="wd-icon amber"><i data-lucide="{{ $purchases ? 'package-plus' : 'warehouse' }}" aria-hidden="true"></i></span>
            <h1>{{ $heading }}</h1>
        </div>
        <div class="wd-actions">
            @if($separateArchive)
                <a class="wd-btn" href="{{ route('panel.inventory') }}"><i data-lucide="arrow-right" aria-hidden="true"></i>همهٔ حواله‌ها</a>
            @elseif(auth()->user()->can('settings.manage') && auth()->user()->can('inventory.manage'))
                <a class="wd-btn" href="{{ route('panel.warehouse-settings') }}"><i data-lucide="settings" aria-hidden="true"></i>تنظیمات انبار</a>
            @endif
            @can('inventory.manage')
                @if($purchases)
                    <a class="wd-btn wd-primary" href="{{ route('panel.inventory.documents.create', ['kind' => 'purchase', 'supplier' => $supplier ?: null, ...$returnFilters]) }}"><i data-lucide="plus" aria-hidden="true"></i>ثبت خرید</a>
                @elseif(!$separateArchive)
                    <button class="wd-btn wd-primary" type="button" @click="open($refs.create)"><i data-lucide="plus" aria-hidden="true"></i>ثبت سند جدید</button>
                @elseif(!$relatedArchive)
                    <a class="wd-btn wd-primary" href="{{ route('panel.inventory.documents.create', ['kind' => $documentKind === 'showroom' ? 'transfer' : $documentKind, 'warehouse' => $warehouse ?: null, ...$returnFilters]) }}"><i data-lucide="plus" aria-hidden="true"></i>{{ $documentKind === 'showroom' ? 'ثبت انتقال' : 'ثبت '.$types[$documentKind] }}</a>
                @endif
            @endcan
            @if($documentKind === 'sale-return')<a class="wd-btn" href="{{ route('panel.sales') }}">فاکتورهای فروش</a>@endif
            @if($documentKind === 'stock-count')<a class="wd-btn" href="{{ route('panel.catalog') }}">کالاهای انبار</a>@endif
        </div>
    </header>

    @unless($separateArchive)
        @include('inventory::partials.document-types')
    @endunless

    <section class="wd-panel wd-archive" aria-labelledby="archive-title">
        <div class="wd-archive-heading">
            <div class="wd-archive-title">
                <i data-lucide="archive" aria-hidden="true"></i>
                <h2 id="archive-title">{{ $purchases ? 'آرشیو رسیدهای خرید' : ($separateArchive ? 'سوابق ثبت‌شده' : 'آرشیو حواله‌ها') }}</h2>
                <span class="wd-result-count" aria-live="polite">{{ number_format($count) }} سند</span>
            </div>
            <div class="wd-actions">
                <a class="wd-btn" href="{{ route($exportRoute.'.print-list', $exportFilters) }}" target="_blank" rel="noopener" aria-label="چاپ فهرست" title="چاپ فهرست"><i data-lucide="printer" aria-hidden="true"></i><span>چاپ<span class="wd-output-extra"> فهرست</span></span></a>
                <a class="wd-btn" href="{{ route($exportRoute.'.csv', $exportFilters) }}" aria-label="خروجی CSV" title="خروجی CSV"><i data-lucide="download" aria-hidden="true"></i><span><span class="wd-output-extra">خروجی </span>CSV</span></a>
            </div>
        </div>
        @if($purchases)
            <div class="wd-purchase-context"><i data-lucide="info" aria-hidden="true"></i><p><strong>مبلغ رسید به تومان</strong><span>پرداخت تأمین‌کننده و صدور سند حسابداری در ویرا در دسترس نیست.</span></p></div>
        @endif
        <div class="wd-archive-options">
            @unless($relatedArchive)
                <div class="wd-facets" role="group" aria-label="وضعیت اسناد انبار">
                    @foreach(['' => ['همه اسناد', $facets->sum()], 'draft' => ['پیش‌نویس', $facets['draft'] ?? 0], 'final' => ['قطعی انبار', $facets['final'] ?? 0]] as $value => [$label, $n])
                        <button type="button" class="wd-btn" wire:click="$set('status', '{{ $value }}')" aria-pressed="{{ $status === $value ? 'true' : 'false' }}"><span>{{ $label }}</span><b>{{ number_format($n) }}</b></button>
                    @endforeach
                </div>
            @endunless
            <select class="wd-sort" wire:model.live="sort" aria-label="ترتیب حواله‌ها"><option value="new">جدیدترین ابتدا</option><option value="old">قدیمی‌ترین ابتدا</option></select>
        </div>
        <div class="wd-toolbar wd-archive-toolbar">
            <label class="wd-search" wire:key="warehouse-archive-search">
                <i data-lucide="search" aria-hidden="true"></i>
                <input type="search" maxlength="160" wire:model.live.debounce.300ms="search" aria-label="جست‌وجوی حواله" placeholder="{{ $documentKind === 'stock-count' ? 'شماره، علت یا انبار…' : 'شماره سند، کالا یا مرجع…' }}">
                <span class="wd-archive-loading" wire:loading.delay role="status" wire:target="search, kind, warehouse, status, sort, applyFilters, clearFilters, clearAdvancedFilters">در حال به‌روزرسانی…</span>
            </label>
            @unless($separateArchive)
                <select wire:model.live="kind" aria-label="نوع سند"><option value="">همه انواع سند</option>@foreach($types as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select>
            @endunless
            <select wire:model.live="warehouse" aria-label="انبار"><option value="">همه انبارها</option>@foreach($warehouses as $w)<option value="{{ $w->id }}">{{ $w->name }}</option>@endforeach</select>
            <button @class(['wd-btn', 'wd-filter-active' => $advanced]) type="button" @click="open($refs.filters)"><i data-lucide="sliders-horizontal" aria-hidden="true"></i>فیلترها @if($advanced)<b class="wd-filter-count">{{ count($advanced) }}</b>@endif</button>
        </div>
        @if($advanced)
            <div class="wd-active-filters" aria-label="فیلترهای تکمیلی فعال">
                @foreach($advanced as $activeFilter)<span class="wd-pill blue">{{ $activeFilter }}</span>@endforeach
                <button type="button" class="wd-btn" wire:click="clearAdvancedFilters">پاک کردن فیلترهای تکمیلی</button>
            </div>
        @endif

        <div class="wd-table-wrap">
            <table class="wd-table wd-archive-table" aria-label="آرشیو حواله‌ها">
                <thead><tr><th scope="col">شماره سند / تاریخ ثبت</th>@unless($separateArchive)<th scope="col">نوع سند</th>@endunless<th scope="col">{{ $purchases ? 'تأمین‌کننده / مقصد' : 'انبار / مسیر' }}</th><th scope="col">اقلام / مقدار</th><th scope="col">ثبت‌کننده</th>@if($purchases)<th scope="col">مبلغ رسید / تومان</th>@endif<th scope="col">وضعیت ثبت</th><th scope="col">عملیات</th></tr></thead>
                <tbody>
                    @forelse($documents as $d)
                        @php
                            $number = WarehouseDocumentDirectory::number($d->source, $d->id);
                            $saleReturn = $d->source === 'sale-return';
                            $rowBack = [...$returnFilters, 'return_row' => 'doc-'.$d->source.'-'.$d->id];
                            $detailUrl = $saleReturn ? route('panel.sales.show', $d->sale_id) : route('panel.inventory.documents.show', ['source' => $d->source, 'documentId' => $d->id, ...$rowBack]);
                            $lineCount = in_array($d->source, ['new', 'stock-count'], true) ? count(json_decode($d->search_lines, true) ?: []) : 1;
                            $canEdit = $d->source === 'new' && $d->status === 'draft' && auth()->user()->can('inventory.manage') && ($d->user_id === auth()->id() || auth()->user()->hasRole('owner'));
                        @endphp
                        <tr id="doc-{{ $d->source }}-{{ $d->id }}" wire:key="doc-{{ $d->source }}-{{ $d->id }}">
                            <td class="wd-document-cell" data-label="شماره سند / تاریخ ثبت">
                                <a class="wd-code" href="{{ $detailUrl }}"><bdi>{{ $number }}</bdi></a>
                                <small><bdi>{{ \Morilog\Jalali\Jalalian::fromCarbon(\Carbon\Carbon::parse($d->created_at, 'UTC')->timezone('Asia/Tehran'))->format('Y/m/d H:i') }}</bdi></small>
                                @if($d->reference)<small>{{ $saleReturn ? 'فاکتور' : 'مرجع' }} <bdi>{{ $d->reference }}</bdi></small>@endif
                            </td>
                            @unless($separateArchive)<td class="wd-document-type" data-label="نوع سند"><span class="wd-pill wd-accent-{{ $accents[$d->kind] }}">{{ WarehouseDocumentDirectory::ARCHIVE_TYPES[$d->kind] }}</span></td>@endunless
                            <td class="wd-movement-cell" data-label="{{ $purchases ? 'تأمین‌کننده / مقصد' : 'انبار / مسیر' }}">
                                <div class="wd-route">
                                    @if($d->kind === 'purchase' || $saleReturn)
                                        <span>{{ $d->supplier_name ?: ($saleReturn ? 'مشتری آزاد' : 'تأمین‌کننده ثبت نشده') }}</span><i data-lucide="arrow-left" aria-hidden="true"></i><span>{{ $d->warehouse_name }}</span>
                                    @else
                                        <span>{{ $d->warehouse_name ?: 'انبار ثبت نشده' }}</span>@if($d->target_warehouse_name)<i data-lucide="arrow-left" aria-hidden="true"></i><span>{{ $d->target_warehouse_name }}</span>@endif
                                    @endif
                                </div>
                                @if($d->reason)<small class="wd-row-reason">{{ $d->reason }}</small>@endif
                            </td>
                            <td data-label="اقلام / مقدار">
                                @if($d->source === 'stock-count')
                                    {{ WarehouseDocumentDirectory::archiveQuantityLabel($d) }}
                                @else
                                    {{ $saleReturn ? $d->search_lines : $lineCount.' ردیف' }}<small>{{ WarehouseDocumentDirectory::archiveQuantityLabel($d) }}</small>
                                @endif
                            </td>
                            <td data-label="ثبت‌کننده">{{ $d->actor ?: 'کاربر حذف‌شده' }}</td>
                            @if($purchases)<td class="wd-amount-cell" data-label="مبلغ رسید / تومان"><strong>{{ ($amount = WarehouseDocumentDirectory::archiveTotal($d)) === null ? 'ثبت نشده' : number_format($amount) }}</strong></td>@endif
                            <td class="wd-state-cell" data-label="وضعیت ثبت">
                                <span class="wd-pill wd-document-state {{ $d->status === 'draft' ? 'amber' : 'green' }}">
                                    {{ match (true) { $d->status === 'draft' => 'پیش‌نویس', $saleReturn => 'مرجوعی ثبت‌شده', $d->source === 'stock-count' => 'شمارش ثبت‌شده', default => 'قطعی انبار' } }}
                                </span>
                            </td>
                            @if($saleReturn)
                                <td class="wd-row-actions" data-label="عملیات"><a class="wd-btn wd-small" href="{{ $detailUrl }}">مشاهده فاکتور</a></td>
                            @else
                            <td class="wd-row-actions" data-label="عملیات" x-data="productRowMenu" @click.outside="open=false" @keydown.escape.stop="closeAndFocus()">
                                <div class="wd-actions">
                                    <button type="button" class="wd-btn wd-small wd-view-doc" @click="opener = $el" wire:click="preview('{{ $d->source }}', {{ $d->id }})" wire:loading.attr="disabled" wire:target="preview"><i data-lucide="eye" aria-hidden="true"></i>مشاهده</button>
                                    <button type="button" class="wd-btn wd-small wd-more-actions" x-ref="toggle" @click="toggle()" :aria-expanded="open" aria-label="عملیات {{ $number }}"><i data-lucide="ellipsis" aria-hidden="true"></i></button>
                                </div>
                                <div class="wd-row-menu" x-show="open" x-cloak x-ref="menu" :style="{top:placement.top+'px',left:placement.left+'px',width:placement.width+'px',maxHeight:placement.maxHeight+'px'}">
                                    <a href="{{ $detailUrl }}">جزئیات کامل</a>
                                    <a href="{{ route('panel.inventory.documents.print', ['source' => $d->source, 'documentId' => $d->id]) }}" target="_blank" rel="noopener">چاپ سند</a>
                                    @if($canEdit)<a href="{{ route('panel.inventory.documents.edit', ['documentId' => $d->id, ...$rowBack]) }}">ادامه پیش‌نویس</a>@endif
                                    @if($d->source !== 'stock-count' && auth()->user()->can('inventory.manage'))<a href="{{ route('panel.inventory.documents.create', ['source' => $d->source, 'copy' => $d->id, ...$rowBack]) }}">ساخت حواله مشابه</a>@endif
                                </div>
                            </td>
                            @endif
                        </tr>
                    @empty
                        <tr class="wd-empty-row"><td colspan="{{ $separateArchive && !$purchases ? 6 : 7 }}"><div class="wd-empty">
                            <i data-lucide="inbox" aria-hidden="true"></i>
                            <strong>{{ $hasFilters ? 'سندی مطابق فیلترها پیدا نشد.' : 'هنوز سندی در این آرشیو ثبت نشده است.' }}</strong>
                            @if($hasFilters)<button type="button" class="wd-btn" wire:click="clearFilters">پاک کردن فیلترها</button>@endif
                        </div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($documents->count() < $count)
            <div class="wd-more" wire:key="more-{{ $filterKey }}" x-data="warehouseInfiniteScroll(() => $wire.more(@js($filterKey)))" x-init="observe($el)">
                <button type="button" class="wd-btn" @click="load()" :disabled="loading">نمایش حواله‌های بیشتر</button>
                <span x-show="failed" x-cloak role="status">بارگیری انجام نشد. دوباره تلاش کنید.</span>
            </div>
        @endif
    </section>

    @include('inventory::partials.document-filters')
    @if(!$separateArchive && auth()->user()->can('inventory.manage'))
        <dialog class="wd-dialog wd-archive-dialog" x-ref="create" wire:ignore.self data-commerce-dialog @close="restore()" aria-labelledby="warehouse-create-title">
            <header><h2 id="warehouse-create-title">ثبت سند جدید</h2><button class="wd-btn" type="button" aria-label="بستن انتخاب نوع سند" @click="$refs.create.close()"><i data-lucide="x" aria-hidden="true"></i></button></header>
            <div class="wd-dialog-body wd-create-links">
                @foreach(['receipt', 'issue', 'transfer', 'purchase'] as $newKind)
                    <a class="wd-btn" href="{{ route('panel.inventory.documents.create', ['kind' => $newKind, 'warehouse' => $newKind === 'purchase' ? null : ($warehouse ?: null), ...$returnFilters, 'return_archive' => $newKind]) }}">{{ $types[$newKind] }} <i data-lucide="arrow-left" aria-hidden="true"></i></a>
                @endforeach
            </div>
        </dialog>
    @endif
    <dialog class="wd-dialog wd-preview-doc" x-ref="preview" wire:ignore.self data-commerce-dialog @close="restore()" aria-labelledby="document-preview-title">
        @if($detail)
            @php($detailBack = [...$returnFilters, 'return_row' => 'doc-'.$detail['source'].'-'.$detail['id']])
            <header><h2 id="document-preview-title">{{ $detail['type_label'] }} <bdi>{{ $detail['number'] }}</bdi></h2><button class="wd-btn" type="button" @click="$refs.preview.close()" aria-label="بستن مشاهده سند"><i data-lucide="x" aria-hidden="true"></i></button></header>
            <div class="wd-dialog-body">
                @include('inventory::partials.document-content')
            </div>
            <footer>
                <a class="wd-btn" href="{{ route('panel.inventory.documents.show', ['source' => $detail['source'], 'documentId' => $detail['id'], ...$detailBack]) }}">جزئیات کامل</a>
                <div class="wd-actions">
                    @if($detail['can_edit'])<a class="wd-btn wd-primary" href="{{ route('panel.inventory.documents.edit', ['documentId' => $detail['id'], ...$detailBack]) }}">ادامه پیش‌نویس</a>@endif
                    <a class="wd-btn" href="{{ route('panel.inventory.documents.print', ['source' => $detail['source'], 'documentId' => $detail['id']]) }}" target="_blank" rel="noopener">چاپ سند</a>
                </div>
            </footer>
        @endif
    </dialog>
</div>
