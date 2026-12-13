@inject('moduleAccess', 'App\Support\ModuleAccess')
@php
    use Modules\Inventory\Actions\WarehouseDocumentDirectory;

    $canViewSales = $moduleAccess->available('Sales') && auth()->user()->can('sales.view');
    $canViewCatalog = $moduleAccess->available('Catalog') && auth()->user()->can('catalog.view');
    $actions = [
        ['receipt', 'رسید ورود کالا', 'افزایش موجودی', 'log-in', 'green', true],
        ['issue', 'حواله خروج کالا', 'کاهش موجودی', 'log-out', 'rose', true],
        ['transfer', 'انتقال بین انبارها', 'جابه‌جایی داخلی', 'arrow-left-right', 'blue', true],
        ['purchase', 'رسید خرید', 'دریافت از تأمین‌کننده', 'package-plus', 'teal', true],
        ['sale-return', 'برگشت از فروش', 'مرتبط با فاکتور فروش', 'undo-2', 'violet', $canViewSales],
        ['stock-count', 'اصلاح موجودی', 'سوابق شمارش انبار', 'clipboard-list', 'amber', $canViewCatalog],
    ];
@endphp
<section class="wd-quick" aria-labelledby="warehouse-quick-heading">
    <div class="wd-quick-heading">
        <h2 id="warehouse-quick-heading">آرشیو بر اساس نوع سند</h2>
        @if($shortcuts->isNotEmpty())
            <button type="button" class="wd-btn" @click="open($refs.shortcuts)"><i data-lucide="arrow-left-right" aria-hidden="true"></i>میان‌برهای انبار</button>
        @endif
    </div>
    <nav class="wd-quick-grid" aria-labelledby="warehouse-quick-heading">
        @foreach($actions as [$key, $label, $description, $icon, $color, $allowed])
            @continue(!$allowed)
            <a class="wd-quick-tile wd-accent-{{ $color }}" href="{{ WarehouseDocumentDirectory::archiveUrl($key) }}" aria-label="آرشیو {{ $label }}">
                <span class="wd-icon"><i data-lucide="{{ $icon }}" aria-hidden="true"></i></span>
                <span class="wd-quick-copy"><strong>{{ $label }}</strong><small>{{ $description }}</small></span>
                <i class="wd-quick-arrow" data-lucide="arrow-left" aria-hidden="true"></i>
            </a>
        @endforeach
    </nav>
</section>
@if($shortcuts->isNotEmpty())
    <dialog class="wd-dialog wd-archive-dialog" x-ref="shortcuts" wire:ignore.self data-commerce-dialog @close="restore()" aria-labelledby="warehouse-shortcuts-title">
        <header><h2 id="warehouse-shortcuts-title">میان‌برهای انبار</h2><button class="wd-btn" type="button" @click="$refs.shortcuts.close()" aria-label="بستن میان‌برهای انبار"><i data-lucide="x" aria-hidden="true"></i></button></header>
        <div class="wd-dialog-body wd-shortcut-list">
            @foreach($shortcuts as $shortcut)
                <a class="wd-btn" href="{{ route('panel.inventory.documents.create', ['shortcut' => $shortcut->id, ...$returnFilters, 'return_archive' => 'transfer']) }}">
                    <i data-lucide="arrow-left-right" aria-hidden="true"></i>
                    <span><b>{{ $shortcut->name }}</b><small>{{ $shortcut->warehouse->name }} ← {{ $shortcut->target->name }}</small></span>
                </a>
            @endforeach
        </div>
    </dialog>
@endif
