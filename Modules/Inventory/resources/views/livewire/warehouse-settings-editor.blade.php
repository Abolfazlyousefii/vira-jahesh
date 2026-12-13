<div class="wd-workspace wd-settings">
    <header class="wd-heading">
        <h1>{{ $warehouseId ? 'ویرایش انبار' : 'تعریف انبار جدید' }}</h1>
        <a class="wd-btn" href="{{ route('panel.warehouse-settings') }}"><i data-lucide="arrow-right" aria-hidden="true"></i>بازگشت به تنظیمات انبار</a>
    </header>
    <form class="wd-panel wd-section wd-settings-editor" wire:submit="saveWarehouse">
        <h2>مشخصات انبار</h2>
        <div class="wd-fields">
            <label class="wd-field">نام انبار<input wire:model="form.name" required maxlength="100" autofocus>@error('form.name')<small class="wd-error" role="alert">{{ $message }}</small>@enderror</label>
            <label class="wd-field">کد انبار<input value="{{ $warehouseId ? 'WH-'.str_pad((string) $warehouseId, 3, '0', STR_PAD_LEFT) : 'خودکار پس از ذخیره' }}" readonly></label>
            <label class="wd-field">مسئول انبار<input wire:model="form.custodian" maxlength="100">@error('form.custodian')<small class="wd-error" role="alert">{{ $message }}</small>@enderror</label>
            <label class="wd-field">نشانی و محل انبار<input wire:model="form.location" maxlength="255">@error('form.location')<small class="wd-error" role="alert">{{ $message }}</small>@enderror</label>
        </div>
        <h2>کاربری انبار</h2>
        @if($warehouseId)
            <p class="wd-muted">{{ \Modules\Inventory\Models\Warehouse::PURPOSES[$form['purpose']] ?? 'عمومی' }}</p>
        @else
            <label class="wd-field">کاربری
                <select wire:model="form.purpose">
                    <option value="">عمومی</option>
                    @foreach(\Modules\Inventory\Models\Warehouse::PURPOSES as $purpose => $label)
                        @unless($warehouses->contains('purpose', $purpose))<option value="{{ $purpose }}">{{ $label }}</option>@endunless
                    @endforeach
                </select>
                @error('form.purpose')<small class="wd-error" role="alert">{{ $message }}</small>@enderror
            </label>
        @endif
        <button type="submit" class="wd-btn wd-primary" wire:loading.attr="disabled">ذخیره انبار</button>
    </form>
</div>
