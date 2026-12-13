<div class="wd-workspace wd-settings" x-data="commerceDialog" @warehouse-shortcut-open.window="$nextTick(() => open($refs.shortcut, opener))" @warehouse-shortcut-close.window="$refs.shortcut.close()">
    <header class="wd-heading">
        <h1>تنظیمات انبار و لجستیک</h1>
        <div class="wd-actions">
            <a class="wd-btn" href="{{ route('panel.inventory') }}"><i data-lucide="arrow-right" aria-hidden="true"></i>حواله‌های انبار</a>
            <a class="wd-btn wd-primary" href="{{ route('panel.warehouse-settings.create') }}"><i data-lucide="plus" aria-hidden="true"></i>تعریف انبار</a>
        </div>
    </header>
    @if($message = $notice ?: session('notice'))<p role="status" class="wd-success">{{ $message }}</p>@endif
    <nav class="wd-section-nav" aria-label="تنظیمات انبار">
        <a href="#warehouse-list">انبارهای مجموعه</a>
        <a href="#warehouse-default">انبار مرکزی</a>
        <a href="#warehouse-shortcuts">میان‌برهای انتقال</a>
    </nav>
    <section class="wd-type-section" id="warehouse-list" aria-labelledby="warehouse-list-title">
        <h2 id="warehouse-list-title">انبارهای مجموعه</h2>
        <div class="wd-cards">
            @forelse($warehouses as $warehouse)
                <article class="wd-card wd-settings-card">
                    <div class="wd-card-top"><span class="wd-icon blue"><i data-lucide="warehouse" aria-hidden="true"></i></span><bdi>WH-{{ str_pad((string) $warehouse->id, 3, '0', STR_PAD_LEFT) }}</bdi></div>
                    <h3>{{ $warehouse->name }}</h3>
                    <span class="wd-pill blue">{{ \Modules\Inventory\Models\Warehouse::PURPOSES[$warehouse->purpose] ?? 'عمومی' }}</span>
                    <dl>
                        <div><dt>محل</dt><dd>{{ $warehouse->location ?: '—' }}</dd></div>
                        <div><dt>مسئول</dt><dd>{{ $warehouse->custodian ?: '—' }}</dd></div>
                        <div><dt>SKU دارای موجودی</dt><dd>{{ $stockCounts[$warehouse->id] ?? 0 }}</dd></div>
                    </dl>
                    <div class="wd-actions">
                        <a class="wd-btn wd-small" href="{{ route('panel.warehouse-settings.edit', ['warehouseId' => $warehouse->id]) }}" aria-label="ویرایش {{ $warehouse->name }}">ویرایش</a>
                        <a class="wd-btn wd-small" href="{{ route('panel.inventory', ['warehouse' => $warehouse->id]) }}">حواله‌های این انبار</a>
                    </div>
                </article>
            @empty
                <p class="wd-empty">هنوز انباری تعریف نشده است.</p>
            @endforelse
        </div>
    </section>
    <section class="wd-panel wd-section" id="warehouse-default">
        <h2>تنظیم انبار مرکزی</h2>
        <p>مقصد ثبت‌های بعدی خرید کالا.</p>
        <form wire:submit="setCentralWarehouse" class="wd-settings-form-row">
            <label class="wd-field">انبار مرکزی
                <select wire:model="centralWarehouseId" required>
                    <option value="">انتخاب انبار</option>
                    @foreach($warehouses->whereIn('purpose', [null, 'central']) as $warehouse)<option value="{{ $warehouse->id }}">{{ $warehouse->name }}</option>@endforeach
                </select>
                @error('centralWarehouseId')<span class="wd-error" role="alert">{{ $message }}</span>@enderror
            </label>
            <button type="submit" class="wd-btn wd-primary" wire:loading.attr="disabled">ذخیره انبار مرکزی</button>
        </form>
    </section>
    <section class="wd-panel wd-section" id="warehouse-shortcuts">
        <div class="wd-heading">
            <div><h2>میان‌برهای انتقال</h2><p>مبدأ و مقصد را برای مسیرهای پرتکرار از قبل تعیین کنید.</p></div>
            <button type="button" class="wd-btn wd-primary" @click="opener = $el" wire:click="editShortcut"><i data-lucide="plus" aria-hidden="true"></i>میان‌بر جدید</button>
        </div>
        <ul class="wd-shortcut-list">
            @forelse($shortcuts as $preset)
                <li wire:key="shortcut-{{ $preset->id }}"><div><strong>{{ $preset->name }}</strong><small>از {{ $preset->warehouse->name }} به {{ $preset->target->name }}</small></div><button type="button" class="wd-btn wd-small" @click="opener = $el" wire:click="editShortcut({{ $preset->id }})" aria-label="ویرایش {{ $preset->name }}">ویرایش</button></li>
            @empty
                <li>برای نمونه، مسیر ثابت از انبار مرکزی به نمایشگاه را به‌عنوان میان‌بر تعریف کنید.</li>
            @endforelse
        </ul>
    </section>
    <dialog class="wd-dialog" x-ref="shortcut" wire:ignore.self data-commerce-dialog @close="restore()" aria-labelledby="warehouse-shortcut-title">
        <header><h2 id="warehouse-shortcut-title">{{ $shortcutId ? 'ویرایش میان‌بر انتقال' : 'تعریف میان‌بر انتقال' }}</h2><button class="wd-btn" type="button" @click="$refs.shortcut.close()" aria-label="بستن میان‌بر">×</button></header>
        <form wire:submit="saveShortcut">
            <div class="wd-dialog-body">
                <label class="wd-field">نام میان‌بر<input wire:model="shortcut.name" maxlength="100" required autofocus>@error('shortcut.name')<span class="wd-error" role="alert">{{ $message }}</span>@enderror</label>
                <div class="wd-fields">
                    @foreach(['warehouse_id' => 'انبار مبدأ', 'target_warehouse_id' => 'انبار مقصد'] as $field => $label)
                        <label class="wd-field">{{ $label }}<select wire:model="shortcut.{{ $field }}" required><option value="">انتخاب انبار</option>@foreach($warehouses as $warehouse)<option value="{{ $warehouse->id }}">{{ $warehouse->name }}</option>@endforeach</select>@error('shortcut.'.$field)<span class="wd-error" role="alert">{{ $message }}</span>@enderror</label>
                    @endforeach
                </div>
            </div>
            <footer><button type="submit" class="wd-btn wd-primary" wire:loading.attr="disabled">ذخیره میان‌بر</button></footer>
        </form>
    </dialog>
</div>
