<div class="v-workspace v-unified-workspace stocktake" x-data>
    @if($editor || isset($session))
        <a class="stocktake-back" href="{{ route('panel.inventory.stocktakes') }}"><i data-lucide="arrow-right" aria-hidden="true"></i> فهرست انبارگردانی‌ها</a>
    @endif
    <header class="stocktake-heading">
        <div class="stocktake-heading-main">
            <span class="stocktake-heading-icon"><i data-lucide="clipboard-check" aria-hidden="true"></i></span>
            <div>
                <h1>{{ $editor ? 'شروع انبارگردانی' : ($session->title ?? 'انبارگردانی') }}</h1>
                @if(isset($session))
                    <p><bdi>{{ $session->number }}</bdi><span aria-hidden="true"> · </span>{{ $session->warehouse_name }}<span aria-hidden="true"> · </span>{{ $session::SCOPES[$session->scope] }}{{ $session->selector ? ' / '.$session->selector : '' }}</p>
                @else
                    <p>{{ $editor ? 'انبار، محدوده و مسئول شمارش را مشخص کنید.' : 'شمارش کالا، بازشماری و ثبت مغایرت موجودی' }}</p>
                @endif
            </div>
        </div>
        <div class="stocktake-actions">
            @if(isset($session))
                <span class="stocktake-badge" data-status="{{ $session->status }}">{{ $session::STATUSES[$session->status] }}</span>
                <a class="stocktake-button" href="{{ route('panel.inventory.stocktakes.print', $session) }}"><i data-lucide="printer" aria-hidden="true"></i> برگهٔ شمارش</a>
                @if($review)<a class="stocktake-button" href="{{ route('panel.inventory.stocktakes.print', [$session, 'result' => 1]) }}">چاپ نتیجه</a>@endif
            @elseif(!$editor && \Modules\Inventory\Support\StocktakeAccess::allows('session', true))
                <a class="stocktake-button stocktake-primary" href="{{ route('panel.inventory.stocktakes.create') }}"><i data-lucide="plus" aria-hidden="true"></i> انبارگردانی جدید</a>
            @endif
        </div>
    </header>

    @if($errors->any())
        <div class="stocktake-message stocktake-error" role="alert">
            <i data-lucide="clock-alert" aria-hidden="true"></i>
            <ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @elseif($feedback)
        <p class="stocktake-message" role="status"><i data-lucide="check-circle-2" aria-hidden="true"></i>{{ $feedback }}</p>
    @endif

    @if($editor)
        @include('inventory::livewire.stocktake-editor')
    @elseif(isset($session))
        @include('inventory::livewire.stocktake-session')
    @else
        <div class="stocktake-metrics" aria-label="خلاصه جلسات">
            <div data-tone="blue"><span>جلسات باز</span><strong>{{ number_format($activeCount) }}</strong></div>
            <div data-tone="amber"><span>در انتظار بررسی</span><strong>{{ number_format($reviewCount) }}</strong></div>
            <div data-tone="green"><span>قطعی‌شده</span><strong>{{ number_format($closedCount) }}</strong></div>
        </div>
        <section class="stocktake-panel">
            <header class="stocktake-panel-head">
                <h2>جلسات انبارگردانی <small>{{ number_format($sessions->total()) }} جلسه</small></h2>
                <div class="stocktake-tools">
                    <input type="search" wire:model.live.debounce.300ms="search" maxlength="100" aria-label="جست‌وجوی جلسات" placeholder="نام انبار، عنوان یا شماره جلسه">
                    <select wire:model.live="filter" aria-label="وضعیت جلسه">
                        <option value="">همهٔ وضعیت‌ها</option>
                        @foreach(\Modules\Inventory\Models\StocktakeSession::STATUSES as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
                    </select>
                </div>
            </header>
            <div wire:loading.class="stocktake-busy" wire:target="search,filter">
                @if($sessions->count())
                    <div class="stocktake-archive-labels" aria-hidden="true"><span>جلسه / زمان شروع</span><span>انبار</span><span>شمارشگر</span><span>وضعیت</span><span></span></div>
                @endif
                @forelse($sessions as $row)
                    <a class="stocktake-archive-row" href="{{ route('panel.inventory.stocktakes.show', $row) }}" wire:key="stocktake-{{ $row->id }}">
                        <span><strong>{{ $row->title }}</strong><small><bdi>{{ $row->number }}</bdi> · <bdi>{{ \Morilog\Jalali\Jalalian::fromCarbon($row->created_at->copy()->timezone('Asia/Tehran'))->format('Y/m/d H:i') }}</bdi></small></span>
                        <span>{{ $row->warehouse_name }}<small>{{ number_format($row->lines_count) }} ردیف</small></span>
                        <span class="stocktake-archive-counter">{{ $row->counter->name }}</span>
                        <span class="stocktake-badge" data-status="{{ $row->status }}">{{ $row::STATUSES[$row->status] }}</span>
                        <i data-lucide="chevron-left" aria-hidden="true"></i>
                    </a>
                @empty
                    <div class="stocktake-empty"><i data-lucide="clipboard-list" aria-hidden="true"></i>
                        <strong>{{ $search || $filter ? 'جلسه‌ای با این فیلتر پیدا نشد' : 'هنوز جلسه‌ای در فهرست شما نیست' }}</strong>
                        @if(!$search && !$filter && \Modules\Inventory\Support\StocktakeAccess::allows('session', true))<a href="{{ route('panel.inventory.stocktakes.create') }}">شروع اولین انبارگردانی</a>@endif
                    </div>
                @endforelse
            </div>
            @if($sessions->hasPages())<div class="stocktake-pages">{{ $sessions->links() }}</div>@endif
        </section>
    @endif
</div>
