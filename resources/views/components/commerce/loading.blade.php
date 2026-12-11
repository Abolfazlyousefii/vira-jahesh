@props(['target', 'label' => 'در حال به‌روزرسانی…'])
<div data-commerce-loading class="commerce-loading" wire:loading.delay.flex wire:target="{{ $target }}" role="status" aria-live="polite"><i data-lucide="loader-circle" aria-hidden="true"></i><span>{{ $label }}</span></div>
