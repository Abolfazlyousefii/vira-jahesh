<section class="stocktake-scanner" aria-labelledby="stocktake-scan-title"
    x-data @stocktake-scan-saved.window="$nextTick(() => $refs.barcode.focus())">
    <div class="stocktake-scan-head"><span class="stocktake-scan-icon"><i data-lucide="scan-barcode" aria-hidden="true"></i></span>
        <div><h2 id="stocktake-scan-title">اسکن و شمارش</h2><p>بارکد یا کد کالا را ثبت کنید. هر اسکن یک واحد به شمارش اضافه می‌کند.</p></div>
    </div>
    <form class="stocktake-inline stocktake-scan-form" wire:submit="scan">
        <input x-ref="barcode" id="stocktake-barcode" wire:model="barcode" aria-label="بارکد یا کد کالا" placeholder="بارکد یا کد کالا" dir="ltr" maxlength="64" required autocomplete="off" spellcheck="false" wire:loading.attr="readonly" wire:target="scan">
        <button type="submit" class="stocktake-button" wire:loading.attr="disabled" wire:target="scan">ثبت اسکن</button>
    </form>
    @if($lastLine)
        <div class="stocktake-last">
            @include('inventory::livewire.stocktake-item', ['line' => $lastLine])
            <div class="stocktake-last-value"><span>آخرین ثبت</span><strong>{{ number_format($lastLine->{$doneField}) }} {{ $lastLine->unit }}</strong></div>
        </div>
    @endif
    <details class="stocktake-report" @if($scanFailed) open @endif>
        <summary>ثبت مورد خارج از فهرست</summary>
        <form wire:submit="reportException" class="stocktake-inline">
            <input wire:model="exceptionCode" aria-label="شناسه یا بارکد مورد" required maxlength="64" placeholder="بارکد یا شناسهٔ کالا">
            <input wire:model="exceptionNote" aria-label="توضیح مورد" maxlength="500" placeholder="توضیح برای سرپرست">
            <button type="submit" class="stocktake-button" wire:loading.attr="disabled" wire:target="reportException">ارسال برای بررسی</button>
        </form>
    </details>
</section>

<section class="stocktake-panel">
    <header class="stocktake-panel-head">
        <h2>برگهٔ {{ $round === 1 ? 'شمارش اول' : 'بازشماری' }} <small>{{ number_format($lines->total()) }} ردیف</small></h2>
        <div class="stocktake-tools">
            <input type="search" wire:model.live.debounce.300ms="search" maxlength="100" aria-label="جست‌وجوی کالا" placeholder="نام، تنوع یا کد کالا">
            <select wire:model.live="filter" aria-label="وضعیت شمارش"><option value="">همهٔ اقلام</option><option value="remaining">شمارش‌نشده‌ها</option></select>
        </div>
    </header>
    <div class="stocktake-bulk">
        <div><strong>عملیات گروهی برگه</strong><small>ثبت روی همهٔ صفحات این نوبت شمارش</small></div>
        <div class="stocktake-actions">
            <button type="button" class="stocktake-button" wire:click="zeroCounts(false)" @disabled($done === $total)
                wire:confirm="برای تمام ردیف‌های شمارش‌نشده در این برگه ({{ number_format($total - $done) }} ردیف) صفر ثبت شود؟"
                wire:loading.attr="disabled" wire:target="record,scan,zeroCounts,submit">صفر کردن شمارش‌نشده‌ها</button>
            <button type="button" class="stocktake-button stocktake-danger" wire:click="zeroCounts(true)" @disabled($done === $total && !$zeroable)
                wire:confirm="تمام {{ number_format($total) }} ردیف برگه، از جمله تعدادهای قبلاً ثبت‌شده، صفر شوند؟ این اقدام موجودی انبار را تغییر نمی‌دهد."
                wire:loading.attr="disabled" wire:target="record,scan,zeroCounts,submit">صفر کردن همه</button>
        </div>
        <small wire:loading wire:target="zeroCounts" role="status">در حال ثبت صفر روی برگه…</small>
    </div>
    <div wire:loading.class="stocktake-busy" wire:target="search,filter">
        @forelse($lines as $line)
            @php($quantity = $line->{$doneField})
            <article class="stocktake-count-row" wire:key="count-{{ $line->id }}">
                @include('inventory::livewire.stocktake-item')
                <span class="stocktake-badge" data-status="{{ $quantity === null ? 'review' : 'closed' }}">{{ $quantity === null ? 'شمارش‌نشده' : 'ثبت‌شده' }}</span>
                <form class="stocktake-quantity" x-data @submit.prevent="$wire.record({{ $line->id }}, $refs.qty.value, {{ $line->version }})">
                    <button class="stocktake-step" type="button" aria-label="کاهش شمارش {{ $line->name }}" @disabled(!$quantity) wire:click="record({{ $line->id }}, '{{ max(0, ($quantity ?? 0) - 1) }}', {{ $line->version }})" wire:loading.attr="disabled" wire:target="record,scan,zeroCounts">−</button>
                    <input x-ref="qty" wire:key="amount-{{ $line->id }}-{{ $line->version }}" value="{{ $quantity }}" required type="text" inputmode="numeric" dir="ltr" autocomplete="off" maxlength="10" aria-label="مقدار شمارش {{ $line->name }}" placeholder="—">
                    <button class="stocktake-step" type="button" aria-label="افزایش شمارش {{ $line->name }}" wire:click="record({{ $line->id }}, '{{ ($quantity ?? 0) + 1 }}', {{ $line->version }})" wire:loading.attr="disabled" wire:target="record,scan,zeroCounts">+</button>
                    <button type="submit" class="stocktake-button" wire:loading.attr="disabled" wire:target="record,scan,zeroCounts">ثبت</button>
                </form>
            </article>
        @empty
            <div class="stocktake-empty"><strong>{{ $filter === 'remaining' && $done === $total ? 'همهٔ ردیف‌ها شمارش شده‌اند' : 'کالایی در این نما پیدا نشد' }}</strong></div>
        @endforelse
    </div>
    @if($lines->hasPages())<div class="stocktake-pages">{{ $lines->links() }}</div>@endif
    <footer class="stocktake-panel-foot">
        <span>{{ $done === $total ? 'برگه آمادهٔ ارسال است.' : 'برای کالای موجودنبوده در برگه، مقدار صفر ثبت کنید.' }}</span>
        <button type="button" class="stocktake-button stocktake-primary" wire:click="submit" wire:confirm="شمارش برای بررسی ارسال شود؟" @disabled($done !== $total) wire:loading.attr="disabled">
            <i data-lucide="check" aria-hidden="true"></i> ارسال برای بررسی
        </button>
    </footer>
</section>
