<dialog class="wd-dialog wd-archive-dialog" x-ref="filters" wire:ignore.self data-commerce-dialog @close="restore()" aria-labelledby="warehouse-filters-title">
    <header>
        <h2 id="warehouse-filters-title">فیلتر حواله‌ها</h2>
        <button type="button" class="wd-btn" @click="$refs.filters.close()" aria-label="بستن فیلترها"><i data-lucide="x" aria-hidden="true"></i></button>
    </header>
    <form wire:submit="applyFilters">
        <div class="wd-dialog-body wd-fields">
            <label class="wd-field">ثبت‌کننده
                <select wire:model="actor"><option value="">همه ثبت‌کنندگان</option>@foreach($actors as $actorOption)<option value="{{ $actorOption->user_id }}">{{ $actorOption->actor }}</option>@endforeach</select>
            </label>
            @if($documentKind === '' || $purchases)
                <label class="wd-field">تأمین‌کننده
                    <select wire:model="supplier"><option value="">همه تأمین‌کنندگان</option>@foreach($suppliers as $item)<option value="{{ $item->id }}">{{ $item->name }}</option>@endforeach</select>
                </label>
            @endif
            <label class="wd-field">از تاریخ شمسی<input wire:model="dateFrom" placeholder="۱۴۰۵/۰۹/۰۱" dir="ltr"></label>
            <label class="wd-field">تا تاریخ شمسی<input wire:model="dateTo" placeholder="۱۴۰۵/۰۹/۳۰" dir="ltr"></label>
            @foreach($errors->all() as $error)<p class="wd-error" role="alert">{{ $error }}</p>@endforeach
        </div>
        <footer>
            <button type="button" class="wd-btn" wire:click="clearAdvancedFilters" wire:loading.attr="disabled">پاک کردن فیلترهای تکمیلی</button>
            <button class="wd-btn wd-primary">نمایش نتایج</button>
        </footer>
    </form>
</dialog>
