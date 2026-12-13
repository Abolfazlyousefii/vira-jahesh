@php
    $running = in_array($session->status, $session::ACTIVE, true);
    $percentage = $total ? (int) round(100 * $done / $total) : 0;
    $closeReady = $canReview && $done === $total && !$pending && !$unresolvedExceptions;
    $isManager = \Modules\Inventory\Support\StocktakeAccess::allows('session', true);
@endphp
<section class="stocktake-progress stocktake-panel" aria-label="پیشرفت انبارگردانی">
    <div><h2>{{ $round === 2 ? 'پیشرفت بازشماری' : 'پیشرفت شمارش' }}</h2><p>{{ number_format($done) }} از {{ number_format($total) }} ردیف</p></div>
    <progress max="100" value="{{ $percentage }}" aria-label="درصد اقلام شمارش‌شده">{{ $percentage }}٪</progress>
    <span class="stocktake-scope-lock" data-locked="{{ $running ? 'true' : 'false' }}"><i data-lucide="{{ $running ? 'shield-ban' : 'check-circle-2' }}" aria-hidden="true"></i>{{ $running ? 'گردش محدوده متوقف است' : 'گردش محدوده آزاد است' }}</span>
</section>

@if($session->status === 'closed' && $review)
    <section class="stocktake-documents stocktake-panel" aria-label="اسناد قطعی">
        <strong>نتیجهٔ ثبت در انبار</strong>
        @foreach(['shortage_operation_id' => 'سند کسری', 'surplus_operation_id' => 'سند اضافی'] as $field => $label)
            @if($session->{$field})
                @if(auth()->user()->can('inventory.view') && auth()->user()->can('catalog.view'))
                    <a class="stocktake-button" href="{{ route('panel.inventory.documents.show', ['stock-count', $session->{$field}]) }}">{{ $label }} <bdi>{{ \Modules\Inventory\Actions\WarehouseDocumentDirectory::number('stock-count', $session->{$field}) }}</bdi></a>
                @else
                    <span>{{ $label }} <bdi>{{ \Modules\Inventory\Actions\WarehouseDocumentDirectory::number('stock-count', $session->{$field}) }}</bdi></span>
                @endif
            @endif
        @endforeach
        @if(!$session->shortage_operation_id && !$session->surplus_operation_id)<span>موجودی با شمارش تطبیق داشت.</span>@endif
    </section>
@endif

@if($canCount)
    @include('inventory::livewire.stocktake-counting')
@elseif($review)
    @include('inventory::livewire.stocktake-review')
@else
    <div class="stocktake-panel stocktake-empty"><strong>{{ $running ? 'در انتظار تکمیل مرحلهٔ جاری' : 'این جلسه پایان یافته است' }}</strong><span>شمارشگر اول {{ $session->counter->name }} @if($session->recountCounter) · شمارشگر دوم {{ $session->recountCounter->name }}@endif</span></div>
@endif

<section class="stocktake-panel stocktake-history">
    <details>
        <summary>سابقهٔ جلسه</summary>
        @if($session->cutoff)<p class="stocktake-history-note">{{ $session->cutoff }}</p>@endif
        @php($eventLabels = ['started' => 'شروع و ثبت مبنا', 'submitted' => 'ارسال شمارش', 'recount' => 'ارجاع بازشماری', 'closed' => 'تأیید نهایی', 'canceled' => 'لغو جلسه', 'exception' => 'ثبت مورد خارج از فهرست', 'exception_checked' => 'بررسی مورد خارج از فهرست', 'bulk_zero' => 'ثبت گروهی صفر', 'bulk_review' => 'تأیید گروهی شمارش'])
        <ol>
            @foreach($events as $event)
                <li wire:key="event-{{ $event->id }}">
                    <div><strong>{{ $eventLabels[$event->kind] }}</strong><span>{{ $event->actor_name }}</span>@if(isset($event->details['rows'])) · {{ number_format($event->details['rows']) }} ردیف @endif</div>
                    <time datetime="{{ $event->created_at->toISOString() }}"><bdi>{{ \Morilog\Jalali\Jalalian::fromCarbon($event->created_at->copy()->timezone('Asia/Tehran'))->format('Y/m/d H:i') }}</bdi></time>
                    @if(isset($event->details['reason']) || isset($event->details['assignee']))<p>{{ $event->details['reason'] ?? $event->details['assignee'] }}</p>@endif
                </li>
            @endforeach
        </ol>
        @if($events->hasPages())<div class="stocktake-pages">{{ $events->links() }}</div>@endif
    </details>
    @if($running && $isManager)
        <details class="stocktake-cancel">
            <summary>لغو جلسه</summary>
            <form wire:submit="cancel" class="stocktake-inline">
                <input wire:model="cancelReason" maxlength="500" required aria-label="دلیل لغو" placeholder="دلیل لغو و آزادسازی محدوده">
                <button type="submit" class="stocktake-button stocktake-danger" wire:confirm="جلسه لغو شود و گردش انبار دوباره باز شود؟" wire:loading.attr="disabled">لغو جلسه</button>
            </form>
        </details>
    @endif
</section>
