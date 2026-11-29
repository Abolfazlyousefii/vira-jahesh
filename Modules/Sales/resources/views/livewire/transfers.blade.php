<div class="c360 vt-workspace">
    <header class="c360-heading vt-heading">
        <div>
            <div class="c360-crumb"><a href="{{ route('panel.customers') }}">مشتریان</a> / انتقالات</div>
            <h1>مدیریت انتقالات</h1>
            <p>آرشیو و ثبت انتقال مسئولیت مشتریان و فاکتورها</p>
        </div>
        <div class="vt-heading-actions">
            @if($canTransfer)
                <button type="button" class="c360-button c360-button-primary vt-new-button" wire:click="openTransferModal('customers')">
                    <i data-lucide="plus"></i>
                    ثبت انتقال جدید
                </button>
            @else
                <span class="vt-role"><i data-lucide="list"></i> دسترسی مشاهده</span>
            @endif
        </div>
    </header>

    <x-workspace.feedback :notice="$notice" />

    <div class="vt-metrics">
        <section class="c360-panel vt-metric">
            <span class="vt-mark vt-blue"><i data-lucide="list"></i></span>
            <div><p>کل اسناد انتقال</p><strong>{{ number_format($documentCount) }}</strong></div>
        </section>
        <section class="c360-panel vt-metric">
            <span class="vt-mark vt-teal"><i data-lucide="users"></i></span>
            <div><p>اسناد انتقال مشتری</p><strong>{{ number_format($customerDocumentCount) }}</strong></div>
        </section>
        <section class="c360-panel vt-metric">
            <span class="vt-mark vt-purple"><i data-lucide="receipt-text"></i></span>
            <div><p>اسناد انتقال فاکتور</p><strong>{{ number_format($saleDocumentCount) }}</strong></div>
        </section>
    </div>

    <section class="c360-panel vt-archive">
        <div class="vt-archive-head">
            <div>
                <h2>آرشیو اسناد انتقال</h2>
                <p>سوابق ثبت‌شده به همراه جزئیات و پیوست‌ها</p>
            </div>
            <nav class="vt-tabs" aria-label="نوع اسناد انتقال">
                <button type="button" wire:click="setDocumentType('')" @class(['is-active' => $documentType === '']) aria-pressed="{{ $documentType === '' ? 'true' : 'false' }}">همه اسناد</button>
                <button type="button" wire:click="setDocumentType('customers')" @class(['is-active' => $documentType === 'customers']) aria-pressed="{{ $documentType === 'customers' ? 'true' : 'false' }}">انتقال مشتری</button>
                @if($canSales)
                    <button type="button" wire:click="setDocumentType('sales')" @class(['is-active' => $documentType === 'sales']) aria-pressed="{{ $documentType === 'sales' ? 'true' : 'false' }}">انتقال فاکتور</button>
                @endif
            </nav>
        </div>

        <div class="vt-toolbar">
            <label class="vt-filter vt-filter-search">
                <span>شماره سند</span>
                <div class="vt-filter-control vt-search">
                    <i data-lucide="search"></i>
                    <input type="search" wire:model.live.debounce.350ms="search" maxlength="120" placeholder="جست‌وجوی شماره سند..." aria-label="جست‌وجوی شماره سند">
                </div>
            </label>
            <label class="vt-filter">
                <span>مسئول مبدأ</span>
                <input type="search" wire:model.live.debounce.350ms="documentSource" maxlength="120" placeholder="نام مسئول مبدأ">
            </label>
            <label class="vt-filter">
                <span>مسئول مقصد</span>
                <input type="search" wire:model.live.debounce.350ms="documentTarget" maxlength="120" placeholder="نام مسئول مقصد">
            </label>
            <button type="button" class="c360-button c360-button-outline vt-clear" wire:click="clearDocumentFilters">پاک‌سازی فیلترها</button>
        </div>

        <div class="vt-scroll">
            <table class="vt-table vt-archive-table">
                <thead>
                    <tr>
                        <th scope="col">شماره سند</th>
                        <th scope="col">تاریخ</th>
                        <th scope="col">نوع انتقال</th>
                        <th scope="col">از مسئول</th>
                        <th scope="col">به مسئول</th>
                        <th scope="col">تعداد</th>
                        <th scope="col">پیوست</th>
                        <th scope="col">وضعیت</th>
                        <th scope="col">جزئیات</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($documents as $document)
                        @php($sources = ($document->type === 'customers' ? $document->customers : $document->sales)->map(fn ($item) => $item->from_employee_name ?? 'بدون مسئول')->unique()->values())
                        <tr wire:key="document-{{ $document->id }}">
                            <td><bdi class="vt-docno">{{ $document->document_number }}</bdi></td>
                            <td><bdi>{{ \Morilog\Jalali\Jalalian::fromCarbon($document->created_at->copy()->timezone('Asia/Tehran'))->format('Y/m/d') }}</bdi></td>
                            <td>
                                <span @class(['vt-type-pill', 'vt-customer-type' => $document->type === 'customers', 'vt-invoice-type' => $document->type === 'sales'])>
                                    <i data-lucide="{{ $document->type === 'customers' ? 'users' : 'receipt-text' }}"></i>
                                    {{ $document->type === 'customers' ? 'انتقال مشتری' : 'انتقال فاکتور' }}
                                </span>
                            </td>
                            <td>{{ $sources->count() > 1 ? 'چند مسئول ('.number_format($sources->count()).')' : ($sources->first() ?? '—') }}</td>
                            <td>{{ $document->to_employee_name }}</td>
                            <td>{{ number_format($document->customers_count + $document->sales_count) }}</td>
                            <td>{{ number_format($document->attachments_count) }}</td>
                            <td><span class="vt-status"><i data-lucide="check"></i> ثبت‌شده</span></td>
                            <td><button type="button" class="c360-button c360-button-outline vt-view-button" wire:click="openDocument({{ $document->id }})">مشاهده</button></td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="vt-empty">سندی مطابق فیلترهای انتخاب‌شده پیدا نشد.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="vt-pagination">{{ $documents->links() }}</div>
    </section>

    @if($detail)
        <section class="c360-panel vt-detail" wire:key="detail-{{ $detail->id }}">
            <div class="c360-panel-title">
                <div><h2>جزئیات سند انتقال</h2><p>مشاهده سوابق و فایل‌های پیوست سند</p></div>
                <div class="vt-heading-actions">
                    <a class="c360-button c360-button-outline" href="{{ route('panel.customers.transfers.print', $detail->id) }}" target="_blank" rel="noopener">نسخه چاپی</a>
                    <button type="button" class="c360-button c360-button-outline" wire:click="closeDocument">بستن</button>
                </div>
            </div>
            <div class="vt-detail-body">@include('sales::partials.transfer-document', ['detail' => $detail, 'print' => false])</div>
        </section>
    @endif

    @if($modalOpen)
        <div class="vt-modal-backdrop" wire:click.self="closeTransferModal" wire:keydown.escape.window="closeTransferModal">
            <section class="vt-modal" role="dialog" aria-modal="true" aria-labelledby="vt-modal-title">
                <header class="vt-modal-header">
                    <div>
                        <span class="vt-modal-icon"><i data-lucide="arrow-left-right"></i></span>
                        <div>
                            <h2 id="vt-modal-title">ثبت انتقال جدید</h2>
                            <p>مشتری یا فاکتور را بین مسئولان جابه‌جا کنید.</p>
                        </div>
                    </div>
                    <button type="button" class="vt-modal-close" wire:click="closeTransferModal" aria-label="بستن پنجره"><i data-lucide="x"></i></button>
                </header>

                <form wire:submit="submitTransfer" wire:confirm="مسئولیت موارد انتخاب‌شده تغییر می‌کند و سند انتقال ثبت خواهد شد. ادامه می‌دهید؟" class="vt-modal-form">
                    <div class="vt-modal-body">
                        <div class="vt-type-switch" role="group" aria-label="نوع انتقال">
                            <button type="button" wire:click="setTab('customers')" @class(['is-active' => $tab === 'customers']) aria-pressed="{{ $tab === 'customers' ? 'true' : 'false' }}">
                                <i data-lucide="users"></i> انتقال مشتری
                            </button>
                            @if($canSales)
                                <button type="button" wire:click="setTab('sales')" @class(['is-active' => $tab === 'sales']) aria-pressed="{{ $tab === 'sales' ? 'true' : 'false' }}">
                                    <i data-lucide="receipt-text"></i> انتقال فاکتور
                                </button>
                            @endif
                        </div>

                        <div class="vt-modal-fields">
                            <label class="vt-field">
                                از مسئول
                                <select wire:model.live="sourceId" aria-label="مسئول مبدأ">
                                    <option value="">همه مسئولان</option>
                                    <option value="unassigned">بدون مسئول</option>
                                    @foreach($employees as $employee)
                                        <option value="{{ $employee->id }}">{{ $employee->name }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="vt-field">
                                به مسئول <span aria-hidden="true">*</span>
                                <select wire:model="targetId" required aria-label="مسئول مقصد">
                                    <option value="">انتخاب مسئول مقصد</option>
                                    @foreach($sellers as $seller)
                                        <option value="{{ $seller->id }}">{{ $seller->name }} · {{ $seller->position_title }}</option>
                                    @endforeach
                                </select>
                                @error('targetId')<small class="vt-error">{{ $message }}</small>@enderror
                            </label>
                        </div>

                        <label class="vt-modal-search">
                            <i data-lucide="search"></i>
                            <input type="search" wire:model.live.debounce.350ms="search" maxlength="120" placeholder="{{ $tab === 'customers' ? 'جست‌وجوی نام یا شماره تماس مشتری...' : 'جست‌وجوی شماره فاکتور یا نام مشتری...' }}" aria-label="جست‌وجوی موارد انتقال">
                        </label>

                        <div class="vt-modal-section-head">
                            <div>
                                <h3>انتخاب موارد</h3>
                                <span class="vt-sub">{{ number_format($records->total()) }} مورد پیدا شد</span>
                            </div>
                            <div class="vt-selection-actions">
                                <span class="vt-selected-count"><strong>{{ number_format(count($selected)) }}</strong> انتخاب‌شده</span>
                                <button type="button" class="vt-link" wire:click="selectPage" wire:loading.attr="disabled">انتخاب همین صفحه</button>
                                <button type="button" class="vt-link" wire:click="clearSelection" wire:loading.attr="disabled">پاک کردن</button>
                            </div>
                        </div>

                        <div class="vt-modal-results">
                            <table class="vt-table">
                                <thead>
                                    <tr>
                                        <th scope="col">انتخاب</th>
                                        <th scope="col">{{ $tab === 'customers' ? 'مشتری' : 'فاکتور / مشتری' }}</th>
                                        <th scope="col">مسئول فعلی</th>
                                        <th scope="col">{{ $tab === 'customers' ? 'نوع مشتری' : 'مبلغ (تومان)' }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($records as $record)
                                        <tr wire:key="modal-{{ $tab }}-{{ $record->id }}" @class(['vt-selected' => in_array($record->id, $selected, true)])>
                                            <td><input type="checkbox" aria-label="انتخاب مورد {{ $record->id }}" wire:click="toggleRecord({{ $record->id }})" wire:loading.attr="disabled" @checked(in_array($record->id, $selected, true))></td>
                                            <td>
                                                @if($tab === 'customers')
                                                    <strong>{{ $record->name }}</strong><span class="vt-sub">{{ $record->mobile ?: 'بدون شماره تماس' }}</span>
                                                @else
                                                    <strong>فاکتور #{{ $record->id }}</strong><span class="vt-sub">{{ $record->customer_name ?: 'فروش بدون مشتری' }}</span>
                                                @endif
                                            </td>
                                            <td>{{ $record->assignedEmployee?->name ?? 'بدون مسئول' }}</td>
                                            @if($tab === 'customers')
                                                <td>{{ $record->customer_type === 'business' ? 'حقوقی' : 'حقیقی' }}</td>
                                            @else
                                                <td><bdi>{{ number_format($record->total_toman) }}</bdi></td>
                                            @endif
                                        </tr>
                                    @empty
                                        <tr><td colspan="4" class="vt-empty">موردی مطابق جست‌وجو پیدا نشد.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                        <div class="vt-pagination vt-modal-pagination">{{ $records->links() }}</div>

                        @if(count($selected) > 0)
                            <section class="vt-selected-box" aria-live="polite">
                                <div class="vt-modal-section-head">
                                    <div><h3>موارد انتخاب‌شده</h3><span class="vt-sub">حداکثر ۵۰۰ مورد در هر سند</span></div>
                                    <strong>{{ number_format(count($selected)) }} مورد</strong>
                                </div>
                                <div class="vt-selected-list">
                                    @foreach($selectedRecords as $selectedRecord)
                                        <div class="vt-selected-item" wire:key="selected-{{ $selectedRecord->id }}">
                                            <span class="vt-selected-check"><i data-lucide="check"></i></span>
                                            <strong>{{ $tab === 'customers' ? $selectedRecord->name : 'فاکتور #'.$selectedRecord->id }}</strong>
                                            <span class="vt-sub">{{ $tab === 'customers' ? ($selectedRecord->mobile ?: 'بدون شماره') : ($selectedRecord->customer_name ?: 'بدون مشتری') }}</span>
                                            <button type="button" class="vt-remove-selected" wire:click="toggleRecord({{ $selectedRecord->id }})" aria-label="حذف از انتخاب‌ها"><i data-lucide="x"></i></button>
                                        </div>
                                    @endforeach
                                    @if(count($selected) > $selectedRecords->count())
                                        <p class="vt-sub">و {{ number_format(count($selected) - $selectedRecords->count()) }} مورد دیگر...</p>
                                    @endif
                                </div>
                            </section>
                        @endif

                        <label class="vt-field vt-reason-field">
                            علت انتقال <span aria-hidden="true">*</span>
                            <textarea wire:model="reason" maxlength="2000" rows="3" required placeholder="دلیل واگذاری مسئولیت را بنویسید..."></textarea>
                            @error('reason')<small class="vt-error">{{ $message }}</small>@enderror
                        </label>

                        <label class="vt-upload" wire:key="transfer-upload-{{ $uploadKey }}">
                            <i data-lucide="image-plus"></i>
                            <strong>بارگذاری فایل (PDF یا تصویر)</strong>
                            <span>فایل را انتخاب کنید یا اینجا رها کنید · حداکثر ۵ فایل، هرکدام ۵ مگابایت</span>
                            <input type="file" wire:model="files" multiple accept=".pdf,.jpg,.jpeg,.png,.webp">
                        </label>
                        <div wire:loading wire:target="files" role="status" class="vt-sub">در حال بارگذاری فایل‌ها...</div>
                        @error('files')<small class="vt-error">{{ $message }}</small>@enderror
                        @foreach($files as $index => $file)
                            @if($file instanceof \Illuminate\Http\UploadedFile)
                                <div class="vt-file" wire:key="attachment-{{ $index }}">
                                    <i data-lucide="receipt-text"></i>
                                    <span>{{ $file->getClientOriginalName() }}</span>
                                    <button type="button" class="vt-link" wire:click="removeFile({{ $index }})" aria-label="حذف پیوست"><i data-lucide="x"></i></button>
                                </div>
                            @endif
                        @endforeach

                        <div class="vt-hint">
                            <i data-lucide="shield-check"></i>
                            <span>{{ $tab === 'customers' ? 'فقط مسئول مشتری تغییر می‌کند؛ فاکتورها، پیگیری‌ها و سوابق خرید حفظ می‌شوند.' : 'فقط مسئول فاکتور تغییر می‌کند؛ مبلغ، مشتری، اقلام، پرداخت‌ها و ثبت‌کننده اولیه ثابت می‌مانند.' }}</span>
                        </div>
                    </div>

                    <footer class="vt-modal-footer">
                        <button type="button" class="c360-button c360-button-outline" wire:click="closeTransferModal">انصراف</button>
                        <button class="c360-button c360-button-primary vt-submit" type="submit" wire:loading.attr="disabled" @disabled(count($selected) === 0 || $targetId === '')>
                            <i data-lucide="check"></i>
                            ثبت سند و انتقال
                            <span>({{ number_format(count($selected)) }})</span>
                        </button>
                    </footer>
                </form>
            </section>
        </div>
    @endif
</div>
