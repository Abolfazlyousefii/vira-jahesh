@php($activeSort = $invoiceOrder['column'] === $column)
@php($nextDirection = $activeSort && $invoiceOrder['direction'] === 'asc' ? 'نزولی' : 'صعودی')
<button type="button" @class(['va-sort-button', 'va-sort-active' => $activeSort]) wire:click="sortInvoices('{{ $column }}')" aria-label="مرتب‌سازی بر اساس {{ $label }}، {{ $nextDirection }}" title="مرتب‌سازی {{ $nextDirection }}">
    <span>{{ $label }}</span><i data-lucide="{{ $activeSort ? ($invoiceOrder['direction'] === 'asc' ? 'arrow-up' : 'arrow-down') : 'arrow-up-down' }}" aria-hidden="true"></i>
</button>
