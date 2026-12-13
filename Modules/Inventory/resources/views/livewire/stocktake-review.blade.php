<section class="stocktake-panel">
    <header class="stocktake-panel-head">
        <h2>میز بررسی مغایرت <small>{{ number_format($disputes) }} مغایرت · {{ number_format($pending) }} باز</small></h2>
        <div class="stocktake-tools">
            <input type="search" wire:model.live.debounce.300ms="search" maxlength="100" aria-label="جست‌وجوی ردیف‌ها" placeholder="نام یا کد کالا">
            @if($session->status !== 'counting')<select wire:model.live="filter" aria-label="اقلام بررسی"><option value="">فقط مغایرت‌ها</option><option value="all">همهٔ اقلام</option></select>@endif
        </div>
    </header>
    @if($canReview && $disputes && !$session->recount_id)
        <form wire:submit="requestRecount" class="stocktake-recount stocktake-inline">
            <div><strong>ارجاع برای بازشماری</strong><small>فقط ردیف‌های مغایر برای شمارشگر دوم باز می‌شوند.</small></div>
            <select wire:model="recountCounter" required aria-label="شمارشگر دوم">
                <option value="">انتخاب شمارشگر مستقل</option>
                @foreach($counters as $counter)<option value="{{ $counter->id }}">{{ $counter->name }}</option>@endforeach
            </select>
            <button type="submit" class="stocktake-button stocktake-primary" wire:loading.attr="disabled" @disabled($counters->isEmpty())>ارجاع بازشماری</button>
            @if($counters->isEmpty())<small>برای بازشماری، دسترسی ثبت شمارش را به همکار دیگری بدهید.</small>@endif
        </form>
    @endif
    @if($canReview && $matchable)
        <form wire:submit="resolveMatching" class="stocktake-bulk stocktake-bulk-review">
            <div><strong>{{ number_format($matchable) }} ردیف با شمارش‌های یکسان</strong><small>تأیید گروهی، نتیجهٔ شمارش اول و دومِ برابر را ثبت می‌کند.</small></div>
            <input wire:model="bulkReason" maxlength="500" required aria-label="دلیل تأیید گروهی" placeholder="دلیل تأیید گروهی">
            <button class="stocktake-button" type="submit" wire:loading.attr="disabled" wire:target="resolveMatching,resolve,close">تأیید شمارش‌های یکسان</button>
        </form>
    @endif
    <div wire:loading.class="stocktake-busy" wire:target="search,filter">
        @forelse($lines as $line)
            @php($difference = $line->first_count === null ? null : ($line->resolved_count ?? $line->first_count) - $line->expected)
            <article class="stocktake-review-row" wire:key="review-{{ $line->id }}">
                @include('inventory::livewire.stocktake-item')
                <dl class="stocktake-compare">
                    <div><dt>مقدار مبنا</dt><dd>{{ number_format($line->expected) }} @if($line->blocked)<small>{{ number_format($line->blocked) }} مسدود</small>@endif</dd></div>
                    <div><dt>شمارش اول</dt><dd>{{ $line->first_count === null ? '—' : number_format($line->first_count) }}</dd></div>
                    <div><dt>بازشماری</dt><dd>{{ $line->second_count === null ? '—' : number_format($line->second_count) }}</dd></div>
                    <div data-difference="{{ ($difference ?? 0) <=> 0 }}"><dt>اختلاف</dt><dd>
                        @if($difference === null) — @elseif($difference === 0) برابر @else {{ $difference < 0 ? 'کسری' : 'اضافی' }} {{ number_format(abs($difference)) }} @endif</dd></div>
                </dl>
                <div class="stocktake-row-audit">
                    <button type="button" class="stocktake-button" wire:click="showAudit({{ $line->id }})" aria-expanded="{{ $auditLineId === $line->id ? 'true' : 'false' }}">سابقه ردیف</button>
                </div>
                @if($canReview && $line->second_count !== null && $line->resolved_count === null)
                    <form class="stocktake-inline stocktake-decision" x-data @submit.prevent="$wire.resolve({{ $line->id }}, $refs.qty.value, $refs.note.value)">
                        <select x-ref="qty" aria-label="نتیجهٔ نهایی {{ $line->name }}" required>
                            <option value="">انتخاب نتیجه</option>
                            @foreach(array_unique([$line->second_count, $line->first_count]) as $quantity)<option value="{{ $quantity }}">{{ number_format($quantity) }} {{ $line->unit }}{{ $line->first_count !== $line->second_count ? ($quantity === $line->second_count ? ' · بازشماری' : ' · شمارش اول') : '' }}</option>@endforeach
                            @if(!in_array($line->expected, [$line->first_count, $line->second_count], true))
                                <option value="basis">حفظ موجودی مبنا · {{ number_format($line->expected) }} {{ $line->unit }}</option>
                            @endif
                        </select>
                        <input x-ref="note" required maxlength="500" placeholder="دلیل تأیید" aria-label="دلیل تأیید {{ $line->name }}">
                        <button type="submit" class="stocktake-button" wire:loading.attr="disabled" wire:target="resolve">تأیید ردیف</button>
                    </form>
                @elseif($line->resolved_count !== null)
                    <p class="stocktake-resolution"><strong>{{ number_format($line->resolved_count) }} {{ $line->unit }} تأیید شد</strong><span>{{ $line->reason }}</span></p>
                @endif
                @if($auditLineId === $line->id)
                    <div class="stocktake-audit">
                        @forelse($lineEvents as $event)
                            <p><strong>{{ $event->actor_name }}</strong> · {{ $event->kind === 'resolved' ? ($event->details['kept_basis'] ?? false ? 'حفظ موجودی مبنا' : 'نتیجهٔ نهایی') : ($event->details['bulk_zero'] ?? false ? 'ثبت گروهی صفر' : ($event->details['round'] === 2 ? 'بازشماری' : 'شمارش اول')) }} · {{ number_format($event->details['quantity']) }} · <bdi>{{ \Morilog\Jalali\Jalalian::fromCarbon($event->created_at->copy()->timezone('Asia/Tehran'))->format('Y/m/d H:i') }}</bdi> @if(isset($event->details['reason'])) · {{ $event->details['reason'] }} @endif</p>
                        @empty
                            <p>هنوز ثبتی برای این ردیف وجود ندارد.</p>
                        @endforelse
                        @if($lineEvents->hasPages()){{ $lineEvents->links() }}@endif
                    </div>
                @endif
            </article>
        @empty
            <div class="stocktake-empty"><strong>{{ $search || $filter ? 'ردیفی مطابق فیلتر نیست' : 'مغایرتی برای بررسی ثبت نشده است' }}</strong></div>
        @endforelse
    </div>
    @if($lines->hasPages())<div class="stocktake-pages">{{ $lines->links() }}</div>@endif
    @if($canReview)
        <footer class="stocktake-panel-foot">
            <span>{{ $closeReady ? 'جلسه آمادهٔ ثبت نهایی است.' : 'ابتدا همهٔ مغایرت‌ها و موارد خارج از فهرست را تعیین تکلیف کنید.' }}</span>
            <button class="stocktake-button stocktake-primary" type="button" wire:click="close" wire:confirm="نتیجهٔ تأییدشده به‌عنوان موجودی جدید اعمال شود؟" @disabled(!$closeReady) wire:loading.attr="disabled">
                <i data-lucide="check" aria-hidden="true"></i><span wire:loading.remove wire:target="close">قطعی‌کردن و به‌روزرسانی موجودی</span><span wire:loading wire:target="close">در حال ثبت اسناد…</span>
            </button>
        </footer>
    @endif
</section>
@if($exceptions->total())
    <section class="stocktake-panel">
        <header class="stocktake-panel-head"><h2>موارد خارج از فهرست <small>{{ number_format($unresolvedExceptions) }} باز</small></h2></header>
        @foreach($exceptions as $entry)
            <article class="stocktake-exception" wire:key="exception-{{ $entry->id }}">
                <p><bdi>{{ $entry->code }}</bdi> @if($entry->note) · {{ $entry->note }} @endif</p>
                @if($entry->resolution)<p class="stocktake-resolution">{{ $entry->resolution }}</p>
                @elseif($canReview)
                    <form class="stocktake-inline" x-data @submit.prevent="$wire.resolveException({{ $entry->id }}, $refs.reason.value)">
                        <input required x-ref="reason" maxlength="500" aria-label="نتیجهٔ بررسی مورد" placeholder="نتیجهٔ بررسی و اقدام بعدی">
                        <button type="submit" class="stocktake-button" wire:loading.attr="disabled" wire:target="resolveException">ثبت نتیجه</button>
                    </form>
                @endif
            </article>
        @endforeach
        @if($exceptions->hasPages())<div class="stocktake-pages">{{ $exceptions->links() }}</div>@endif
    </section>
@endif
