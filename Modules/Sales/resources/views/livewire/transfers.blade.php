<div class="c360 vt-workspace">
    <header class="c360-heading vt-heading">
        <div>
            <div class="c360-crumb"><a href="{{ route('panel.customers') }}">مشتریان</a> / انتقالات</div>
            <h1>مدیریت انتقالات</h1>
            <p>واگذاری مسئولیت مشتریان و فاکتورها، همراه با سند و حفظ سوابق</p>
        </div>
        <span class="vt-role"><i data-lucide="{{ $canTransfer ? 'shield-check' : 'list' }}"></i>{{ $canTransfer ? 'مدیر فروش · ثبت و مشاهده' : 'دسترسی مشاهده' }}</span>
    </header>
    <x-workspace.feedback :notice="$notice" />

    <div class="vt-metrics">
        <section class="c360-panel vt-metric"><span class="vt-mark vt-blue"><i data-lucide="users"></i></span><div><p>مشتریان قابل مشاهده</p><strong>{{ number_format($customerCount) }}</strong></div></section>
        @if($canSales)
            <section class="c360-panel vt-metric"><span class="vt-mark vt-coral"><i data-lucide="receipt-text"></i></span><div><p>فاکتورهای قابل مشاهده</p><strong>{{ number_format($saleCount) }}</strong></div></section>
        @endif
        <section class="c360-panel vt-metric"><span class="vt-mark vt-teal"><i data-lucide="arrow-left-right"></i></span><div><p>اسناد قابل مشاهده</p><strong>{{ number_format($documentCount) }}</strong></div></section>
    </div>

    <nav class="vt-tabs" aria-label="بخش‌های انتقالات">
        @if($canTransfer)
            <button type="button" wire:click="setTab('customers')" @class(['is-active' => $tab === 'customers']) @if($tab === 'customers') aria-current="page" @endif><i data-lucide="users"></i> انتقال مشتری</button>
            @if($canSales)
                <button type="button" wire:click="setTab('sales')" @class(['is-active' => $tab === 'sales']) @if($tab === 'sales') aria-current="page" @endif><i data-lucide="receipt-text"></i> انتقال فاکتور</button>
            @endif
        @endif
        <button type="button" wire:click="setTab('documents')" @class(['is-active' => $tab === 'documents']) @if($tab === 'documents') aria-current="page" @endif><i data-lucide="list"></i> آرشیو اسناد</button>
    </nav>

    @if($tab !== 'documents')
        <div class="vt-grid" wire:key="transfer-{{ $tab }}">
            <section class="c360-panel vt-list">
                <div class="c360-panel-title"><div><h2>{{ $tab === 'customers' ? 'انتخاب مشتریان' : 'انتخاب فاکتورها' }}</h2><p>موارد موردنظر برای انتقال را مشخص کنید.</p></div><span class="vt-count">{{ number_format($records->total()) }} مورد</span></div>
                <div class="vt-toolbar">
                    <label class="vt-search"><i data-lucide="search"></i><input type="search" wire:model.live.debounce.350ms="search" maxlength="120" placeholder="{{ $tab === 'customers' ? 'نام یا شماره تماس...' : 'شماره فاکتور یا نام مشتری...' }}" aria-label="جست‌وجوی موارد"></label>
                    <select wire:model.live="sourceId" aria-label="فروشنده فعلی"><option value="">همه مسئولان</option><option value="unassigned">بدون مسئول</option>@foreach($employees as $employee)<option value="{{ $employee->id }}">{{ $employee->name }}</option>@endforeach</select>
                </div>
                <div class="vt-selection">
                    <span aria-live="polite"><strong>{{ number_format(count($selected)) }}</strong> مورد انتخاب‌شده</span>
                    <div><button type="button" class="vt-link" wire:click="selectPage" wire:loading.attr="disabled">انتخاب همین صفحه</button><button type="button" class="vt-link" wire:click="clearSelection" wire:loading.attr="disabled">پاک کردن انتخاب‌ها</button></div>
                </div>
                <div class="vt-scroll"><table class="vt-table">
                    <thead><tr><th scope="col">انتخاب</th><th scope="col">{{ $tab === 'customers' ? 'مشتری' : 'فاکتور / مشتری' }}</th><th scope="col">مسئول فعلی</th>@if($tab === 'sales')<th scope="col">مبلغ (تومان)</th>@else<th scope="col">نوع مشتری</th>@endif</tr></thead>
                    <tbody>
                    @forelse($records as $record)
                        <tr wire:key="{{ $tab }}-{{ $record->id }}" @class(['vt-selected' => in_array($record->id, $selected, true)])>
                            <td><input type="checkbox" aria-label="انتخاب مورد {{ $record->id }}" wire:click="toggleRecord({{ $record->id }})" wire:loading.attr="disabled" @checked(in_array($record->id, $selected, true))></td>
                            <td>
                                @if($tab === 'customers')
                                    <strong>{{ $record->name }}</strong><bdi class="vt-sub">{{ $record->mobile }}</bdi>
                                @else
                                    <strong>#{{ $record->id }}</strong><span class="vt-sub">{{ $record->customer_name ?: 'فروش بدون مشتری' }}</span>
                                @endif
                            </td>
                            <td>{{ $record->assignedEmployee?->name ?? 'بدون مسئول' }}</td>
                            @if($tab === 'sales')<td><bdi>{{ number_format($record->total_toman) }}</bdi></td>@else<td>{{ $record->customer_type === 'business' ? 'حقوقی' : 'حقیقی' }}</td>@endif
                        </tr>
                    @empty
                        <tr><td colspan="4" class="vt-empty">موردی مطابق جست‌وجو پیدا نشد.</td></tr>
                    @endforelse
                    </tbody>
                </table></div>
                <div class="vt-pagination">{{ $records->links() }}</div>
            </section>
            <section class="c360-panel vt-form-panel">
                <div class="c360-panel-title"><h2>ثبت سند جدید</h2><span class="vt-count">شماره خودکار</span></div>
                <form wire:submit="submitTransfer" wire:confirm="مسئولیت تمام موارد انتخاب‌شده تغییر می‌کند و سند ثبت خواهد شد. تأیید می‌کنید؟" class="vt-form">
                    <label class="vt-field">فروشنده مقصد <span aria-hidden="true">*</span>
                        <select wire:model="targetId" required><option value="">انتخاب فروشنده</option>@foreach($sellers as $seller)<option value="{{ $seller->id }}">{{ $seller->name }} · {{ $seller->position_title }}</option>@endforeach</select>
                    </label>
                    <label class="vt-field">شماره سند<input value="پس از ثبت ایجاد می‌شود" readonly></label>
                    <label class="vt-field">تاریخ ثبت<input value="{{ \Morilog\Jalali\Jalalian::fromCarbon(now('Asia/Tehran'))->format('Y/m/d') }}" readonly></label>
                    <label class="vt-field">علت انتقال <span aria-hidden="true">*</span><textarea wire:model="reason" maxlength="2000" rows="3" required placeholder="دلیل واگذاری مسئولیت را بنویسید..."></textarea></label>
                    <label class="vt-upload" wire:key="transfer-upload-{{ $uploadKey }}">
                        <i data-lucide="image-plus"></i><strong>افزودن پیوست</strong><span>PDF، JPEG، PNG، WebP · حداکثر ۵ فایل، هر فایل ۵ مگابایت</span>
                        <input type="file" wire:model="files" multiple accept=".pdf,.jpg,.jpeg,.png,.webp">
                    </label>
                    <div wire:loading wire:target="files" role="status" class="vt-sub">در حال بارگذاری فایل‌ها...</div>
                    @foreach($files as $index => $file)
                        @if($file instanceof \Illuminate\Http\UploadedFile)
                            <div class="vt-file" wire:key="attachment-{{ $index }}"><i data-lucide="receipt-text"></i><span>{{ $file->getClientOriginalName() }}</span><button type="button" class="vt-link" wire:click="removeFile({{ $index }})" aria-label="حذف پیوست"><i data-lucide="x"></i></button></div>
                        @endif
                    @endforeach
                    <div class="vt-hint"><i data-lucide="shield-check"></i><span>{{ $tab === 'customers' ? 'تنها مسئول مشتری تغییر می‌کند؛ فاکتورها، پیگیری‌ها و سوابق خرید حفظ می‌شوند.' : 'فقط مسئول فاکتور تغییر می‌کند؛ مبلغ، مشتری، اقلام، پرداخت‌ها و ثبت‌کننده اولیه ثابت می‌مانند.' }}</span></div>
                    <p class="vt-sub">انتخاب‌ها در صفحات و فیلترهای مختلف حفظ می‌شوند.</p>
                    <button class="c360-button c360-button-primary vt-submit" type="submit" wire:loading.attr="disabled" @disabled(count($selected) === 0)><i data-lucide="check"></i> ثبت سند و انتقال {{ number_format(count($selected)) }} مورد</button>
                </form>
            </section>
        </div>
    @else
        <section class="c360-panel vt-list" wire:key="transfer-documents">
            <div class="c360-panel-title"><div><h2>آرشیو اسناد انتقال</h2><p>اسناد ثبت‌شده فقط خواندنی هستند.</p></div><span class="vt-count">{{ number_format($documents->total()) }} سند</span></div>
            <div class="vt-toolbar">
                <label class="vt-search"><i data-lucide="search"></i><input type="search" wire:model.live.debounce.350ms="search" maxlength="120" placeholder="شماره سند..." aria-label="جست‌وجوی شماره سند"></label>
                <select wire:model.live="documentType" aria-label="نوع سند"><option value="">همه انواع</option><option value="customers">انتقال مشتری</option>@if($canSales)<option value="sales">انتقال فاکتور</option>@endif</select>
                <input type="search" wire:model.live.debounce.350ms="documentSource" maxlength="120" placeholder="نام مسئول مبدأ" aria-label="مسئول مبدأ">
                <input type="search" wire:model.live.debounce.350ms="documentTarget" maxlength="120" placeholder="نام مسئول مقصد" aria-label="مسئول مقصد">
            </div>
            <div class="vt-scroll"><table class="vt-table">
                <thead><tr><th scope="col">شماره سند</th><th scope="col">نوع</th><th scope="col">مبدأ</th><th scope="col">مقصد</th><th scope="col">تعداد</th><th scope="col">تاریخ</th><th scope="col">ثبت‌کننده</th><th scope="col">پیوست</th><th scope="col">جزئیات</th></tr></thead>
                <tbody>
                @forelse($documents as $document)
                    <tr wire:key="document-{{ $document->id }}">
                        <td><bdi class="vt-docno">{{ $document->document_number }}</bdi></td>
                        <td>{{ $document->type === 'customers' ? 'مشتری' : 'فاکتور' }}</td>
                        @php($sources = ($document->type === 'customers' ? $document->customers : $document->sales)->map(fn ($item) => $item->from_employee_name ?? 'بدون مسئول')->unique()->values())
                        <td>{{ $sources->count() > 1 ? 'چند مسئول ('.$sources->count().')' : ($sources->first() ?? '—') }}</td>
                        <td>{{ $document->to_employee_name }}</td>
                        <td>{{ number_format($document->customers_count + $document->sales_count) }}</td>
                        <td><bdi>{{ \Morilog\Jalali\Jalalian::fromCarbon($document->created_at->copy()->timezone('Asia/Tehran'))->format('Y/m/d') }}</bdi></td>
                        <td>{{ $document->creator?->name }}</td>
                        <td>{{ number_format($document->attachments_count) }}</td>
                        <td><button type="button" class="c360-button c360-button-outline" wire:click="openDocument({{ $document->id }})">مشاهده</button></td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="vt-empty">سند قابل مشاهده‌ای یافت نشد.</td></tr>
                @endforelse
                </tbody>
            </table></div>
            <div class="vt-pagination">{{ $documents->links() }}</div>
        </section>
        @if($detail)
            <section class="c360-panel vt-detail" wire:key="detail-{{ $detail->id }}">
                <div class="c360-panel-title"><h2>جزئیات سند انتقال</h2><div class="vt-heading-actions"><a class="c360-button c360-button-outline" href="{{ route('panel.customers.transfers.print', $detail->id) }}" target="_blank" rel="noopener">نسخه چاپی</a><button type="button" class="c360-button c360-button-outline" wire:click="closeDocument">بستن</button></div></div>
                <div class="vt-detail-body">@include('sales::partials.transfer-document', ['detail' => $detail, 'print' => false])</div>
            </section>
        @endif
    @endif
</div>
