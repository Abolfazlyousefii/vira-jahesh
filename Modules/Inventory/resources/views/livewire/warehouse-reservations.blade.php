<div class="v-workspace v-unified-workspace stocktake warehouse-reservations" wire:poll.60s.visible>
    <header class="stocktake-heading">
        <div class="stocktake-heading-main">
            <span class="stocktake-heading-icon"><i data-lucide="clock" aria-hidden="true"></i></span>
            <div>
                <h1>رزرو موجودی</h1>
                <p>اقلام کنار گذاشته‌شده برای فروش و مهلت نگهداری آن‌ها</p>
            </div>
        </div>
        <a class="stocktake-button" href="{{ route('panel.inventory') }}"><i data-lucide="files" aria-hidden="true"></i> حواله‌های انبار</a>
    </header>

    <section class="stocktake-panel" aria-label="فهرست رزرو موجودی">
        <div class="reservation-status-tabs" role="group" aria-label="وضعیت رزرو">
            @foreach($filters as $key => $label)
                <button type="button" wire:click="showStatus('{{ $key }}')" aria-pressed="{{ $key === $statusFilter ? 'true' : 'false' }}">
                    {{ $label }} <strong>{{ number_format($key === 'active' ? $counts['pending'] + $counts['committed'] : $counts[$key]) }}</strong>
                </button>
            @endforeach
        </div>
        <div class="reservation-toolbar">
            <label class="reservation-search">
                <i data-lucide="search" aria-hidden="true"></i>
                <input type="search" wire:model.live.debounce.300ms="search" aria-label="جست‌وجوی کالای رزروشده"
                    placeholder="نام کالا، کد یا بارکد" maxlength="100">
            </label>
            <select wire:model.live="warehouse" aria-label="انبار">
                <option value="">همهٔ انبارها</option>
                @foreach($warehouses as $option)<option value="{{ $option->id }}">{{ $option->name }}</option>@endforeach
            </select>
            <span class="reservation-results" role="status">
                <span wire:loading.delay wire:target="search,warehouse,showStatus">در حال دریافت…</span>
                <span wire:loading.remove wire:target="search,warehouse,showStatus">{{ number_format($rows->total()) }} ردیف رزرو</span>
            </span>
        </div>

        @if($rows->isNotEmpty())
            <div class="reservation-table-wrap">
                <table class="reservation-table" aria-label="اقلام رزرو موجودی">
                    <thead>
                        <tr><th scope="col">کالا و تنوع</th><th scope="col">انبار</th><th scope="col">مقدار</th>
                            <th scope="col">وضعیت</th><th scope="col">مهلت / پایان</th><th scope="col">پیش‌فاکتور</th></tr>
                    </thead>
                    <tbody>
                        @foreach($rows as $row)
                            @php
                                $reference = $references[$row->source] ?? null;
                                $label = $row->state === 'history' ? ($outcomes[$row->outcome] ?? ($row->closed_at ? 'پایان‌یافته' : $outcomes['expired'])) : $filters[$row->state];
                                $date = ($row->outcome === 'expired' ? $row->expires_at : $row->closed_at) ?? $row->expires_at;
                            @endphp
                            <tr wire:key="inventory-reservation-{{ $row->id }}">
                                <td><strong>{{ $row->family_name ?? $row->name }}</strong>
                                    <small>
                                        <bdi data-number-format="latin">{{ $row->sku }}</bdi>
                                        @foreach(array_filter([$row->color, $row->size]) as $attribute)<span> · {{ $attribute }}</span>@endforeach
                                    </small>
                                </td>
                                <td data-label="انبار">{{ $row->warehouse_name }}</td>
                                <td data-label="مقدار"><strong>{{ number_format($row->quantity) }}</strong> {{ $row->unit ?: 'عدد' }}</td>
                                <td data-label="وضعیت"><span class="reservation-badge" data-state="{{ $row->state }}">{{ $label }}</span></td>
                                <td data-label="مهلت / پایان">
                                    @if($date)
                                        <bdi dir="ltr">{{ \Morilog\Jalali\Jalalian::fromCarbon(\Illuminate\Support\Carbon::parse($date, 'UTC')->timezone('Asia/Tehran'))->format('Y/m/d · H:i') }}</bdi>
                                    @elseif($row->state === 'committed')
                                        تا ثبت خروج
                                    @else
                                        —
                                    @endif
                                </td>
                                <td data-label="پیش‌فاکتور">
                                    @if($reference)
                                        <a class="reservation-reference" href="{{ $reference['url'] }}" aria-label="دیدن پیش‌فاکتور {{ $reference['number'] }}"><bdi data-number-format="latin">{{ $reference['number'] }}</bdi></a>
                                    @else
                                        <span aria-label="مرجع در دسترس نیست">—</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="stocktake-empty">
                <i data-lucide="package-search" aria-hidden="true"></i>
                <strong>{{ $search || $warehouse ? 'ردیفی با این فیلترها پیدا نشد' : ($statusFilter === 'history' ? 'هنوز سابقهٔ رزروی ثبت نشده است' : 'در این وضعیت رزروی وجود ندارد') }}</strong>
                @if(!$search && !$warehouse && $statusFilter === 'active')
                    <small>رزرو اقلام پس از ارسال پیش‌فاکتور به مالی در اینجا دیده می‌شود.</small>
                @endif
            </div>
        @endif
        @if($rows->hasPages())<div class="stocktake-pages">{{ $rows->links() }}</div>@endif
    </section>
</div>
