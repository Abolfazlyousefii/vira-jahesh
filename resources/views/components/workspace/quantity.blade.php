@props(['model', 'value' => 1, 'label', 'max' => 1000000, 'disabled' => false])
<div class="wd-quantity" x-data role="group" aria-label="{{ $label }}">
    <button type="button" @disabled($disabled || (int) $value >= (int) $max) @click="$refs.amount.stepUp(); $refs.amount.dispatchEvent(new Event('input', {bubbles:true}))" aria-label="افزایش {{ $label }}">+</button>
    <input x-ref="amount" type="number" inputmode="numeric" min="1" max="{{ $max }}" step="1" wire:model.live.debounce.250ms="{{ $model }}" aria-label="{{ $label }}" @disabled($disabled)>
    <button type="button" @disabled($disabled || (int) $value <= 1) @click="$refs.amount.stepDown(); $refs.amount.dispatchEvent(new Event('input', {bubbles:true}))" aria-label="کاهش {{ $label }}">−</button>
</div>
