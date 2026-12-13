<form class="acct-form" wire:submit="openYear">
    <label>نام سال مالی
        <input type="text" wire:model="yearName" required maxlength="80">
        @error('yearName')<small class="acct-field-error">{{ $message }}</small>@enderror
    </label>
    <div class="acct-fields acct-two">
        <label>از تاریخ شمسی
            <input type="text" dir="ltr" wire:model="yearStart" placeholder="۱۴۰۵/۰۱/۰۱" required maxlength="10">
            @error('yearStart')<small class="acct-field-error">{{ $message }}</small>@enderror
        </label>
        <label>تا تاریخ شمسی
            <input type="text" dir="ltr" wire:model="yearEnd" placeholder="۱۴۰۵/۱۲/۲۹" required maxlength="10">
            @error('yearEnd')<small class="acct-field-error">{{ $message }}</small>@enderror
        </label>
    </div>
    <small class="acct-muted">واحد ثبت دفتر · تومان</small>
    <button class="acct-button acct-primary" type="submit" wire:loading.attr="disabled" wire:target="openYear">
        <i data-lucide="arrow-left" aria-hidden="true"></i>{{ $year ? 'افزودن سال مالی' : 'ایجاد اولین سال مالی' }}
    </button>
</form>
