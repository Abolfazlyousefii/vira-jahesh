<div class="commerce-surface c360 vt-workspace">
    <x-commerce.heading title="مدیریت انتقالات" description="آرشیو و ثبت انتقال مسئولیت مشتریان و فاکتورها" icon="arrow-left-right">
            @if($canTransfer)
                <button type="button" class="c360-button c360-button-primary vt-new-button" wire:click="openTransferModal('{{ $canTransferCustomers ? 'customers' : 'sales' }}')">
                    <i data-lucide="plus"></i>
                    ثبت انتقال جدید
                </button>
            @else
                <span class="vt-role"><i data-lucide="list"></i> دسترسی مشاهده</span>
            @endif
    </x-commerce.heading>

    <x-workspace.feedback :notice="$notice" />
    <x-commerce.loading target="search,documentSource,documentTarget,documentType,setDocumentType,clearDocumentFilters,openDocument" />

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
                            <td><x-commerce.badge tone="success" icon="check">ثبت‌شده</x-commerce.badge></td>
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
        <div x-data="{ opener: document.activeElement, destroy() { if(this.opener?.isConnected) this.opener.focus(); } }" x-init="$nextTick(() => $refs.transfer.showModal())">
            <dialog data-commerce-dialog @class(['vt-modal', 'vt-modal--customers' => $tab === 'customers', 'vt-modal--sales' => $tab === 'sales']) wire:ignore.self x-ref="transfer" aria-labelledby="vt-modal-title" @close="$wire.closeTransferModal(); if(opener?.isConnected) opener.focus()" @click="if ($event.target === $el) $el.close()">
                <header class="vt-modal-header">
                    <div>
                        <span class="vt-modal-icon"><i data-lucide="arrow-left-right"></i></span>
                        <div>
                            <h2 id="vt-modal-title">ثبت انتقال جدید</h2>
                            <p>مشتری یا فاکتور را بین مسئولان جابه‌جا کنید.</p>
                        </div>
                    </div>
                    <button type="button" class="vt-modal-close" @click="$refs.transfer.close()" aria-label="بستن پنجره"><i data-lucide="x"></i></button>
                </header>

                <form wire:submit="submitTransfer" wire:confirm="مسئولیت موارد انتخاب‌شده تغییر می‌کند و سند انتقال ثبت خواهد شد. ادامه می‌دهید؟" class="vt-modal-form">
                    <div class="vt-modal-body">
                    @if($errors->any())<p class="crm-cycle-error" data-commerce-dialog-error tabindex="-1" role="alert">{{ $errors->first() }}</p>@endif
                        <div class="vt-type-switch" role="group" aria-label="نوع انتقال">
                            @if($canTransferCustomers)<button type="button" wire:click="setTab('customers')" @class(['is-active' => $tab === 'customers']) aria-pressed="{{ $tab === 'customers' ? 'true' : 'false' }}">
                                <i data-lucide="users"></i> انتقال مشتری
                            </button>@endif
                            @if($canTransferSales)
                                <button type="button" wire:click="setTab('sales')" @class(['is-active' => $tab === 'sales']) aria-pressed="{{ $tab === 'sales' ? 'true' : 'false' }}">
                                    <i data-lucide="receipt-text"></i> انتقال فاکتور
                                </button>
                            @endif
                        </div>

                        <div class="vt-modal-fields">
                            <label class="vt-field">
                                <span class="vt-field-label">مسئول مبدأ <span class="vt-required" aria-hidden="true">*</span></span>
                                <select wire:model.live="sourceId" required aria-label="مسئول مبدأ">
                                    <option value="">انتخاب مسئول مبدأ</option>
                                    @if($canUseUnassigned)<option value="unassigned">بدون مسئول</option>@endif
                                    @foreach($sourceEmployees as $sourceEmployee)
                                        <option value="{{ $sourceEmployee->id }}">{{ $sourceEmployee->name }}{{ $sourceEmployee->is_active && (!$sourceEmployee->user || $sourceEmployee->user->is_active) ? '' : ' · غیرفعال' }}</option>
                                    @endforeach
                                </select>
                                @error('sourceId')<small class="vt-error">{{ $message }}</small>@enderror
                            </label>
                            <label class="vt-field">
                                <span class="vt-field-label">مسئول مقصد <span class="vt-required" aria-hidden="true">*</span></span>
                                <select wire:model="targetId" required aria-label="مسئول مقصد">
                                    <option value="">انتخاب مسئول مقصد</option>
                                    @foreach($sellers as $seller)
                                        <option value="{{ $seller->id }}">{{ $seller->name }}</option>
                                    @endforeach
                                </select>
                                @error('targetId')<small class="vt-error">{{ $message }}</small>@enderror
                                @if($sellers->isEmpty())<small class="vt-error">فروشندهٔ مقصد فعالی در محدودهٔ شما تعریف نشده است.</small>@endif
                            </label>
                        </div>

                        @if($sourceId !== '' && $sourceId !== 'unassigned' && $sourceId === $targetId)
                            <p class="vt-error">مسئول مبدأ و مقصد نمی‌توانند یکسان باشند.</p>
                        @endif

                        <label @class(['vt-modal-search', 'vt-modal-search--customer' => $tab === 'customers', 'vt-modal-search--invoice' => $tab === 'sales'])>
                            <i data-lucide="{{ $tab === 'customers' ? 'search' : 'receipt' }}"></i>
                            <input type="search" wire:model.live.debounce.350ms="recordSearch" maxlength="120"
                                placeholder="{{ $tab === 'customers' ? 'نام، کد مشتری یا شماره تماس را جست‌وجو کنید...' : 'شماره فاکتور را وارد کنید...' }}"
                                aria-label="{{ $tab === 'customers' ? 'جست‌وجوی مشتری بر اساس نام، کد یا شماره تماس' : 'جست‌وجوی شماره فاکتور' }}"
                                @disabled($sourceId === '')>
                        </label>

                        <div class="vt-modal-section-head">
                            <div>
                                <h3>نتایج جست‌وجو</h3>
                                <span class="vt-sub">
                                    @if($sourceId === '')
                                        ابتدا مسئول مبدأ را انتخاب کنید.
                                    @elseif(trim($recordSearch) === '')
                                        {{ $tab === 'customers' ? 'نام، کد یا شماره تماس مشتری را بنویسید.' : 'شماره فاکتور را وارد کنید.' }}
                                    @else
                                        {{ number_format($records->count()) }} مورد پیدا شد
                                    @endif
                                </span>
                            </div>
                            <div class="vt-selection-actions">
                                <span class="vt-selected-count"><strong>{{ number_format(count($selected)) }}</strong> انتخاب‌شده</span>
                                @if($records->isNotEmpty())
                                    <button type="button" class="vt-link" wire:click="selectSearchResults" wire:loading.attr="disabled">انتخاب همه نتایج</button>
                                @endif
                                @if(count($selected) > 0)
                                    <button type="button" class="vt-link" wire:click="clearSelection" wire:loading.attr="disabled">پاک کردن انتخاب‌ها</button>
                                @endif
                            </div>
                        </div>

                        <div class="vt-result-list vt-modal-scroll-region" wire:key="vt-results-{{ $tab }}-{{ $sourceId !== '' ? $sourceId : 'none' }}" role="region" aria-label="نتایج جست‌وجو" tabindex="0" aria-live="polite">
                            @if($sourceId === '')
                                <div class="vt-empty-state">
                                    <i data-lucide="users"></i>
                                    <strong>مسئول مبدأ را انتخاب کنید</strong>
                                    <span>فهرست مشتریان یا فاکتورها بر اساس مسئول انتخاب‌شده نمایش داده می‌شود.</span>
                                </div>
                            @elseif(trim($recordSearch) === '')
                                <div class="vt-empty-state">
                                    <i data-lucide="{{ $tab === 'customers' ? 'search' : 'receipt-text' }}"></i>
                                    <strong>{{ $tab === 'customers' ? 'جست‌وجوی مشتری' : 'جست‌وجوی فاکتور' }}</strong>
                                    <span>{{ $tab === 'customers' ? 'نام، کد مشتری یا شماره تماس را وارد کنید.' : 'شماره فاکتور را وارد کنید تا همان فاکتور پیدا شود.' }}</span>
                                </div>
                            @elseif($records->isEmpty())
                                <div class="vt-empty-state">
                                    <i data-lucide="search-x"></i>
                                    <strong>موردی پیدا نشد</strong>
                                    <span>عبارت جست‌وجو یا مسئول مبدأ را بررسی کنید.</span>
                                </div>
                            @else
                                @foreach($records as $record)
                                    <label @class(['vt-result-row', 'vt-result-customer' => $tab === 'customers', 'vt-result-invoice' => $tab === 'sales']) wire:key="result-{{ $tab }}-{{ $record->id }}">
                                        <input type="checkbox" wire:click="toggleRecord({{ $record->id }})" wire:loading.attr="disabled" @checked(in_array($record->id, $selected, true)) aria-label="انتخاب مورد {{ $record->id }}">
                                        <span class="vt-result-main">
                                            @if($tab === 'customers')
                                                <strong>{{ $record->name }}</strong>
                                                <small>کد مشتری: <bdi>{{ number_format($record->id) }}</bdi> <span aria-hidden="true">·</span> {{ $record->mobile ?: 'بدون شماره تماس' }}</small>
                                            @else
                                                <strong>فاکتور <bdi>#{{ number_format((int) $record->invoice_number) }}</bdi></strong>
                                                <small>{{ $record->customer_name ?: 'فروش بدون مشتری' }} <span aria-hidden="true">·</span> <bdi>{{ number_format($record->total_toman) }}</bdi> تومان</small>
                                            @endif
                                        </span>
                                        <span class="vt-result-owner">
                                            <small>مسئول فعلی</small>
                                            <strong>{{ $record->assignedEmployee?->name ?? 'بدون مسئول' }}</strong>
                                        </span>
                                    </label>
                                @endforeach
                            @endif
                        </div>

                        @if(count($selected) > 0)
                            <div @class(['vt-selected-summary', 'vt-selected-summary--customer' => $tab === 'customers', 'vt-selected-summary--invoice' => $tab === 'sales']) aria-live="polite">
                                <div class="vt-selected-summary-head">
                                    <strong>{{ number_format(count($selected)) }} مورد برای انتقال انتخاب شده</strong>
                                    <span>با یک سند ثبت می‌شوند</span>
                                </div>
                                <div class="vt-selected-chips">
                                    @foreach($selectedRecords as $selectedRecord)
                                        <span class="vt-selected-chip" wire:key="selected-{{ $selectedRecord->id }}">
                                            {{ $tab === 'customers' ? $selectedRecord->name : 'فاکتور #'.$selectedRecord->invoice_number }}
                                            <button type="button" wire:click="toggleRecord({{ $selectedRecord->id }})" aria-label="حذف از انتخاب‌ها"><i data-lucide="x"></i></button>
                                        </span>
                                    @endforeach
                                    @if(count($selected) > $selectedRecords->count())
                                        <span class="vt-sub">و {{ number_format(count($selected) - $selectedRecords->count()) }} مورد دیگر</span>
                                    @endif
                                </div>
                            </div>
                        @endif

                        @if($tab === 'customers' && count($selected) > 0)
                            <fieldset class="crm-transfer-choice">
                                <legend>پیگیری‌های باز مشتریان انتخاب‌شده</legend>
                                @if($followUpPreview['blocked'])
                                    <p class="crm-cycle-error" role="alert">{{ $followUpPreview['blocked'] }}</p>
                                @elseif($followUpPreview['count'] > 0)
                                    <p>{{ number_format($followUpPreview['count']) }} پیگیری باز؛ کارهای انجام‌شده تغییر نمی‌کنند.</p>
                                    <label><input type="radio" wire:model="followUpPolicy" value="transfer"><span>واگذاری به مسئول جدید مشتری<small>همهٔ پیگیری‌های باز به صف کار مقصد منتقل شوند.</small></span></label>
                                    <label><input type="radio" wire:model="followUpPolicy" value="retain"><span>ادامه توسط مسئول فعلی پیگیری<small>دسترسی محدود به همان کار؛ بدون باز شدن پرونده و اطلاعات مالی مشتری.</small></span></label>
                                @else
                                    <p>پیگیری بازی برای این انتخاب وجود ندارد.</p>
                                @endif
                                @error('followUpPolicy')<small class="crm-cycle-error">{{ $message }}</small>@enderror
                            </fieldset>
                        @endif

                        <label class="vt-field vt-reason-field">
                            <span class="vt-field-label">علت انتقال <span class="vt-required" aria-hidden="true">*</span></span>
                            <textarea wire:model="reason" maxlength="2000" rows="2" required placeholder="علت تغییر مسئولیت را بنویسید..."></textarea>
                            @error('reason')<small class="vt-error">{{ $message }}</small>@enderror
                        </label>

                        <div class="vt-hint">
                            <i data-lucide="shield-check"></i>
                            <span>{{ $tab === 'customers' ? 'مسئول مشتری و تکلیف پیگیری‌های باز طبق انتخاب شما ثبت می‌شود؛ فاکتورهای گذشته تغییر نمی‌کنند.' : 'فقط مسئول فاکتور تغییر می‌کند؛ مبلغ، مشتری، اقلام و پرداخت‌ها بدون تغییر می‌مانند.' }}</span>
                        </div>
                    </div>

                    <footer class="vt-modal-footer">
                        <button type="button" class="c360-button c360-button-outline" @click="$refs.transfer.close()">انصراف</button>
                        <button class="c360-button c360-button-primary vt-submit" type="submit" wire:loading.attr="disabled" @disabled(count($selected) === 0 || $sourceId === '' || $targetId === '' || ($sourceId !== 'unassigned' && $sourceId === $targetId))>
                            <i data-lucide="check"></i>
                            ثبت سند و انتقال
                            <span>({{ number_format(count($selected)) }})</span>
                        </button>
                    </footer>
                </form>
            </dialog>
        </div>
    @endif
</div>
