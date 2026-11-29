@php
    // The dashboard is a presentation of already-authorized, module-filtered widget resolvers.
    $indexed = collect($widgets)->keyBy('key');
    $visible = fn (string $key): bool => isset($indexed[$key]) && $indexed[$key]['is_visible'];
    $metricKeys = ['sales.today', 'customers.count', 'crm.open', 'catalog.count', 'inventory.units', 'pos.count', 'storefront.published'];
    $metrics = collect($metricKeys)->filter($visible)->take(3)->map(fn ($key) => $indexed[$key])->values();
    $featured = ['sales.trend', 'crm.due', 'sales.recent'];
    $pinned = array_merge($metrics->pluck('key')->all(), $featured);
    $extras = collect($widgets)->filter(fn ($w) => $w['is_visible'] && !in_array($w['key'], $pinned, true))->values();
    $icons = ['sales.today' => 'wallet', 'customers.count' => 'users', 'crm.open' => 'clock', 'catalog.count' => 'package', 'inventory.units' => 'boxes', 'pos.count' => 'scan-line', 'storefront.published' => 'store'];
    $colors = ['teal', 'blue', 'purple'];
@endphp
<div class="v4-dashboard dashboard-layout v5-workdesk">
    <div class="page-heading">
        <div class="heading-copy">

            <div class="page-title-row"><h1 class="page-title">میز کار</h1><span class="page-subtitle">خلاصه وضعیت مجموعه و کارهای پیش رو</span></div>
        </div>
        <div class="heading-actions">
            <span class="date-button"><i data-lucide="calendar-days"></i>{{ \Morilog\Jalali\Jalalian::fromCarbon(now('Asia/Tehran'))->format('Y/m/d') }}</span>
            <button type="button" class="text-link" wire:click="$toggle('editing')" :aria-pressed="$wire.editing ? 'true' : 'false'">{{ $editing ? 'پایان ویرایش' : 'تنظیم ویجت‌ها' }}</button>
        </div>
    </div>
    @if($editing)
        <div class="v4-edit-panel">
            <h2>تنظیم نمایش و ترتیب ویجت‌ها</h2>
            @foreach($widgets as $widget)
                <div class="v4-edit-row" wire:key="v4-widget-edit-{{ $widget['key'] }}">
                    <span>{{ $widget['title'] }}</span>
                    <div>
                        <button type="button" wire:click="toggleWidget('{{ $widget['key'] }}')">{{ $widget['is_visible'] ? 'مخفی کردن' : 'نمایش دادن' }}</button>
                        <button type="button" wire:click="moveWidget('{{ $widget['key'] }}', 'up')" @disabled($loop->first) aria-label="بالا بردن {{ $widget['title'] }}">↑</button>
                        <button type="button" wire:click="moveWidget('{{ $widget['key'] }}', 'down')" @disabled($loop->last) aria-label="پایین بردن {{ $widget['title'] }}">↓</button>
                        <button type="button" wire:click="resizeWidget('{{ $widget['key'] }}', '{{ $widget['size'] === 'wide' ? 'compact' : 'wide' }}')">{{ $widget['size'] === 'wide' ? 'عادی' : 'عریض' }}</button>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
    <section class="kpi-grid" aria-label="شاخص‌های کلیدی">
        @forelse($metrics as $widget)
            <a class="kpi-card" href="{{ route($widget['data']['route']) }}" wire:key="v4-kpi-{{ $widget['key'] }}">
                <span class="kpi-icon {{ $colors[$loop->index % count($colors)] }}"><i data-lucide="{{ $icons[$widget['key']] ?? 'activity' }}"></i></span>
                <div class="kpi-content">
                    <span class="kpi-label">{{ $widget['title'] }}</span>
                    <strong class="kpi-value num">{{ number_format($widget['data']['value']) }} <small>{{ $widget['data']['unit'] }}</small></strong>
                    <div class="kpi-foot">{{ $widget['data']['description'] }}</div>
                </div>
            </a>
        @empty
            <div class="v4-dashboard-empty">با فعال‌سازی ماژول‌های مجاز، خلاصه آن‌ها در این قسمت نمایش داده می‌شود.</div>
        @endforelse
    </section>
    <div class="dashboard-panels">
        <div class="panel-row top">
            @if($visible('sales.trend'))
                @include($indexed['sales.trend']['view'], ['data' => $indexed['sales.trend']['data']])
            @endif
            @if($visible('crm.due'))
                @include($indexed['crm.due']['view'], ['data' => $indexed['crm.due']['data']])
            @endif
        </div>
        <div class="panel-row bottom">
            @if($visible('sales.recent'))
                @include($indexed['sales.recent']['view'], ['data' => $indexed['sales.recent']['data']])
            @endif
        </div>
    </div>
    @if($extras->isNotEmpty())
        <details class="v4-extras">
            <summary>مشاهده سایر ویجت‌ها ({{ $extras->count() }})</summary>
            <div class="v4-extra-grid">
                @foreach($extras as $widget)
                    <section class="v4-extra-item {{ $widget['size'] === 'wide' ? 'v4-extra-wide' : '' }}" wire:key="v4-extra-{{ $widget['key'] }}">
                        <h2>{{ $widget['title'] }}</h2>
                        @include($widget['view'], ['data' => $widget['data']])
                    </section>
                @endforeach
            </div>
        </details>
    @endif
</div>


@if($dailyFollowUpReminder)
    <div class="v4-followup-reminder" x-data="{ open: true }" x-show="open" x-transition.opacity x-cloak @keydown.escape.window="open = false" @click.self="open = false" role="presentation">
        <section class="v4-followup-reminder-dialog" role="dialog" aria-modal="true" aria-labelledby="daily-followup-reminder-title" @click.stop x-init="$nextTick(() => $refs.reminderClose.focus())">
            <header class="v4-followup-reminder-head">
                <span class="v4-followup-reminder-icon"><i data-lucide="calendar-days"></i></span>
                <div class="v4-followup-reminder-copy">
                    <span class="v4-followup-reminder-eyebrow">یادآوری شروع روز کاری</span>
                    <h2 id="daily-followup-reminder-title">سلام {{ auth()->user()->name }}، امروز {{ number_format($dailyFollowUpReminder['total_count']) }} پیگیری داری</h2>
                    <p>این فهرست فقط پیگیری‌های باز خودت را نشان می‌دهد.</p>
                </div>
                <button type="button" class="v4-followup-reminder-close" x-ref="reminderClose" @click="open = false" aria-label="بستن یادآوری"><i data-lucide="x"></i></button>
            </header>
            <div class="v4-followup-reminder-body">
                <div class="v4-followup-reminder-stats">
                    <div class="v4-followup-reminder-stat"><span>پیگیری امروز</span><strong>{{ number_format($dailyFollowUpReminder['today_count']) }}</strong></div>
                    <div class="v4-followup-reminder-stat is-overdue"><span>عقب‌افتاده</span><strong>{{ number_format($dailyFollowUpReminder['overdue_count']) }}</strong></div>
                </div>
                <h3 class="v4-followup-reminder-list-title">کارهایی که باید بررسی کنی</h3>
                @foreach($dailyFollowUpReminder['items'] as $item)
                    <div class="v4-followup-reminder-item">
                        <div><strong>{{ $item['title'] }}</strong><small>{{ $item['customer'] }} · {{ $item['date'] }}</small></div>
                        <span class="v4-followup-reminder-tag {{ $item['is_overdue'] ? 'is-overdue' : '' }}">{{ $item['is_overdue'] ? 'عقب‌افتاده' : 'امروز' }}</span>
                    </div>
                @endforeach
                @if($dailyFollowUpReminder['total_count'] > count($dailyFollowUpReminder['items']))
                    <p class="v4-followup-reminder-more">و {{ number_format($dailyFollowUpReminder['total_count'] - count($dailyFollowUpReminder['items'])) }} پیگیری دیگر…</p>
                @endif
            </div>
            <footer class="v4-followup-reminder-foot">
                <button type="button" class="s-btn" @click="open = false">بعداً</button>
                <a class="s-btn s-mainbtn" href="{{ route('panel.crm', ['bucket' => 'today']) }}">مشاهده پیگیری‌های امروز <i data-lucide="arrow-left"></i></a>
            </footer>
        </section>
    </div>
@endif
