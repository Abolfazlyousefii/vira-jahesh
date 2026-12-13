<label class="vp-field">
    <span>{{ $required ? 'موبایل مشتری' : 'تماس اصلی' }} @if($required)<sup class="vp-error">*</sup>@endif</span>
    <input type="tel" dir="ltr" wire:model="phone" placeholder="{{ $required ? '09…' : '021…' }}" maxlength="32" @error('phone') aria-invalid="true" @enderror>
    @if($required)<small>برای انتخاب مشتری در صدور فاکتور و صندوق</small>@endif
    @error('phone')<small class="vp-error" role="alert">{{ $message }}</small>@enderror
</label>
