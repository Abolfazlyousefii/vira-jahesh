<div class="commerce-surface customer-workspace" wire:key="customer-workspace-{{ $customer->id }}">
    <x-workspace.feedback :notice="$notice" />
    @if($summaryError)
        <div class="vcw-alert" role="status">{{ $summaryError }}</div>
    @endif

    <section class="vcw-identity-card">
        <div class="vcw-identity">
            <img
                class="vcw-avatar customer-avatar-image"
                src="{{ app(\Modules\Customers\Support\CustomerAvatar::class)->dataUri($customer) }}"
                alt=""
                width="66"
                height="66"
                loading="lazy"
            >
            <div class="vcw-identity-copy">
                <div class="vcw-name-line">
                    <h1>{{ $customer->name }}</h1>
                    <span class="vcw-badge vcw-badge-indigo">{{ $customer->customer_type === 'business' ? 'مشتری حقوقی' : 'مشتری حقیقی' }}</span>
                    <span class="vcw-badge vcw-badge-green">فعال</span>
                </div>
                <div class="vcw-meta">
                    <span>پرونده <bdi>#{{ $customer->id }}</bdi></span>
                </div>
            </div>
        </div>
        <div class="vcw-header-actions">
            @if($canCreateSales)
                <a class="vcw-button vcw-button-primary" href="{{ route('panel.sales.create', ['customer' => $customer->id]) }}"><i data-lucide="receipt-text"></i>صدور فاکتور</a>
            @endif
            <a class="vcw-button vcw-button-outline" href="tel:{{ $customer->mobile }}">
                <i data-lucide="phone"></i>
                تماس
            </a>
            @if($canManageCrm)
                <button type="button" class="vcw-button vcw-button-primary" wire:click="openFollowUpModal">
                    <i data-lucide="calendar-plus"></i>
                    پیگیری جدید
                </button>
            @endif
            @if($canManageCustomer)
                <button type="button" class="vcw-button vcw-button-soft" wire:click="openCustomerModal">
                    <i data-lucide="pencil"></i>
                    ویرایش اطلاعات
                </button>
            @endif
            <a class="vcw-button vcw-button-quiet" href="{{ route('panel.customers') }}">
                <i data-lucide="arrow-right"></i>
                همه مشتریان
            </a>
        </div>
    </section>

    <section class="vcw-metrics" aria-label="خلاصه پرونده مشتری">
        @if($canSales && $summary)
            <article class="vcw-metric">
                <span class="vcw-metric-icon vcw-icon-indigo"><i data-lucide="wallet"></i></span>
                <div>
                    <small>مجموع خرید خالص</small>
                    <strong>{{ number_format($summary['net']) }} <em>تومان</em></strong>
                    <span>فروش {{ number_format($summary['gross']) }} · مرجوعی {{ number_format($summary['return_amount']) }}</span>
                </div>
            </article>
            <article class="vcw-metric">
                <span class="vcw-metric-icon vcw-icon-amber"><i data-lucide="receipt-text"></i></span>
                <div>
                    <small>تعداد فاکتورها</small>
                    <strong>{{ number_format($summary['sale_count']) }}</strong>
                    <span>{{ number_format($summary['return_count']) }} سند مرجوعی</span>
                </div>
            </article>
            <article class="vcw-metric">
                <span class="vcw-metric-icon vcw-icon-coral"><i data-lucide="calendar-days"></i></span>
                <div>
                    <small>آخرین خرید</small>
                    <strong class="vcw-metric-date">{{ $summary['last_sale_at'] ? \Morilog\Jalali\Jalalian::fromCarbon($summary['last_sale_at']->copy()->timezone('Asia/Tehran'))->format('Y/m/d') : '—' }}</strong>
                </div>
            </article>
        @else
            <article class="vcw-metric">
                <span class="vcw-metric-icon vcw-icon-indigo"><i data-lucide="contact-round"></i></span>
                <div>
                    <small>شماره پرونده</small>
                    <strong>#{{ $customer->id }}</strong>
                    <span>پرونده مشتری</span>
                </div>
            </article>
        @endif

        @if($canCrm && $followUpSummary)
            <article class="vcw-metric">
                <span class="vcw-metric-icon vcw-icon-green"><i data-lucide="clock"></i></span>
                <div>
                    <small>پیگیری‌های باز</small>
                    <strong>{{ number_format($followUpSummary['open']) }} مورد</strong>
                    <span>{{ number_format($followUpSummary['overdue']) }} مورد عقب‌افتاده</span>
                </div>
            </article>
        @endif
    </section>

    @if($selectedSale)
        <section class="vcw-panel vcw-receipt-panel" wire:key="profile-receipt-{{ $selectedSale->id }}" tabindex="-1" x-init="$nextTick(() => $el.focus())">
            <div class="vcw-panel-heading">
                <div>
                    <h2>فاکتور شماره {{ $selectedSale->invoice_number }}</h2>
                    <p>{{ $selectedSale->customer_name }} · {{ \Morilog\Jalali\Jalalian::fromCarbon($selectedSale->created_at->copy()->timezone('Asia/Tehran'))->format('Y/m/d H:i') }}</p>
                    @include('sales::partials.invoice-attribution', ['sale' => $selectedSale, 'attributionClass' => 'customer-caption'])
                </div>
                <button class="vcw-text-button" type="button" wire:click="closeReceipt"><i data-lucide="x"></i> بستن جزئیات</button>
            </div>
            <div class="vcw-table-wrap">
                <table class="vcw-table">
                    <thead><tr><th>کالا / کد تاریخی</th><th>تعداد</th><th>قیمت واحد</th><th>مرجوع‌شده</th><th>جمع</th></tr></thead>
                    <tbody>
                        @foreach($selectedSale->items as $line)
                            <tr>
                                <td>{{ $line->name }}<small>{{ $line->sku }}</small></td>
                                <td>{{ number_format($line->quantity) }}</td>
                                <td>{{ number_format($line->unit_price_toman) }} تومان</td>
                                <td>{{ number_format($line->returned_quantity) }}</td>
                                <td>{{ number_format($line->quantity * $line->unit_price_toman) }} تومان</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="vcw-receipt-total">مبلغ فروش اصلی: <strong>{{ number_format($selectedSale->total_toman) }} تومان</strong> · {{ $selectedSale->channel === 'pos' ? 'صندوق' : 'فروش مستقیم' }} · {{ $selectedSale->payment_label }}</p>
            @foreach($selectedSale->items as $line)
                @foreach($line->returns as $return)
                    <p class="vcw-refund-line">مرجوعی #{{ $return->id }} · {{ $line->name }} · {{ $return->refund_method === 'debt' ? 'کاهش بدهی' : 'بازپرداخت' }} · {{ number_format($return->refund_toman) }} تومان · {{ $return->reason }} · {{ $return->user->name }}</p>
                @endforeach
            @endforeach
        </section>
    @endif

    <div class="vcw-layout">
        <main class="vcw-main-column">
            <section class="vcw-panel vcw-workspace-panel">
                <nav class="vcw-tabs" aria-label="بخش‌های پرونده مشتری">
                    <button type="button" class="{{ $activeTab === 'overview' ? 'is-active' : '' }}" wire:click="setTab('overview')" aria-current="{{ $activeTab === 'overview' ? 'page' : 'false' }}">نمای کلی</button>
                    @if($canCrm)
                        <button type="button" class="{{ $activeTab === 'followups' ? 'is-active' : '' }}" wire:click="setTab('followups')" aria-current="{{ $activeTab === 'followups' ? 'page' : 'false' }}">
                            پیگیری و ارتباطات
                            <span class="vcw-tab-count">{{ number_format($followUpSummary['open']) }}</span>
                        </button>
                    @endif
                    @if($canSales)
                        <button type="button" class="{{ $activeTab === 'purchases' ? 'is-active' : '' }}" wire:click="setTab('purchases')" aria-current="{{ $activeTab === 'purchases' ? 'page' : 'false' }}">خریدها و فاکتورها</button>
                    @endif
                    <button type="button" class="{{ $activeTab === 'details' ? 'is-active' : '' }}" wire:click="setTab('details')" aria-current="{{ $activeTab === 'details' ? 'page' : 'false' }}">اطلاعات تکمیلی</button>
                </nav>

                @if($activeTab === 'overview')
                    <div class="vcw-tab-content">
                        <div class="vcw-section-heading">
                            <div><h2>آخرین فعالیت‌ها</h2></div>
                            @if($canCrm)
                                <button type="button" class="vcw-text-button" wire:click="setTab('followups')">مشاهده همه <i data-lucide="arrow-left"></i></button>
                            @endif
                        </div>

                        @if($activities->isNotEmpty())
                            <div class="vcw-activity-list">
                                @foreach($activities as $activity)
                                    <article class="vcw-activity-row" wire:key="customer-activity-{{ $loop->index }}">
                                        <span class="vcw-activity-icon {{ $activity['kind'] === 'sale' ? 'vcw-icon-indigo' : 'vcw-icon-amber' }}">
                                            <i data-lucide="{{ $activity['kind'] === 'sale' ? 'receipt-text' : 'message-circle' }}"></i>
                                        </span>
                                        <div class="vcw-activity-copy">
                                            <strong>{{ $activity['title'] }}</strong>
                                            <small>{{ $activity['meta'] }}</small>
                                        </div>
                                        <div class="vcw-activity-end">
                                            @if($activity['kind'] === 'sale')
                                                <bdi>{{ number_format($activity['amount']) }} تومان</bdi>
                                            @elseif($activity['status'] === 'done')
                                                <span class="vcw-badge vcw-badge-green">انجام‌شده</span>
                                            @else
                                                <span class="vcw-badge vcw-badge-amber">پیگیری</span>
                                            @endif
                                        </div>
                                    </article>
                                @endforeach
                            </div>
                        @else
                            <div class="vcw-empty-state"><i data-lucide="activity"></i><strong>هنوز فعالیتی ثبت نشده است</strong></div>
                        @endif

                        @if($canSales && $purchases)
                            <div class="vcw-section-heading vcw-section-heading-spaced">
                                <div><h2>خریدها و فاکتورها</h2></div>
                                <button type="button" class="vcw-text-button" wire:click="setTab('purchases')">مشاهده همه <i data-lucide="arrow-left"></i></button>
                            </div>
                            @if($purchases->count())
                                <div class="vcw-table-wrap">
                                    <table class="vcw-table">
                                        <thead><tr><th>شماره فاکتور</th><th>تاریخ</th><th>نوع فروش</th><th>مبلغ</th><th></th></tr></thead>
                                        <tbody>
                                            @foreach($purchases->take(3) as $sale)
                                                <tr wire:key="customer-overview-sale-{{ $sale->id }}">
                                                    <td><strong>{{ $sale->invoice_number }}</strong></td>
                                                    <td>{{ \Morilog\Jalali\Jalalian::fromCarbon($sale->created_at->copy()->timezone('Asia/Tehran'))->format('Y/m/d') }}</td>
                                                    <td>{{ $sale->channel === 'pos' ? 'صندوق' : 'فروش مستقیم' }}</td>
                                                    <td>{{ number_format($sale->total_toman) }} تومان</td>
                                                    <td><button class="vcw-text-button" type="button" wire:click="selectReceipt({{ $sale->id }})">جزئیات</button></td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @else
                                <div class="vcw-empty-inline">هنوز خریدی برای این مشتری ثبت نشده است.</div>
                            @endif
                        @endif
                    </div>
                @elseif($activeTab === 'followups' && $canCrm && $followUps)
                    <div class="vcw-tab-content">
                        <div class="vcw-section-heading">
                            <div><h2>پیگیری و ارتباطات</h2></div>
                            @if($canManageCrm)
                                <button type="button" class="vcw-button vcw-button-primary" wire:click="openFollowUpModal"><i data-lucide="plus"></i> ثبت پیگیری</button>
                            @endif
                        </div>

                        <div class="vcw-followup-stats">
                            <button type="button" class="{{ $followUpFilter === 'overdue' ? 'is-selected' : '' }}" wire:click="$set('followUpFilter', 'overdue')">
                                <strong class="vcw-number-coral">{{ number_format($followUpSummary['overdue']) }}</strong><span>عقب‌افتاده</span>
                            </button>
                            <button type="button" class="{{ $followUpFilter === 'today' ? 'is-selected' : '' }}" wire:click="$set('followUpFilter', 'today')">
                                <strong class="vcw-number-amber">{{ number_format($followUpSummary['today']) }}</strong><span>امروز</span>
                            </button>
                            <button type="button" class="{{ $followUpFilter === 'upcoming' ? 'is-selected' : '' }}" wire:click="$set('followUpFilter', 'upcoming')">
                                <strong class="vcw-number-indigo">{{ number_format($followUpSummary['upcoming']) }}</strong><span>آینده</span>
                            </button>
                        </div>

                        <div class="vcw-filter-bar">
                            <div class="vcw-filter-list" role="group" aria-label="فیلتر پیگیری‌ها">
                                @foreach(['open' => 'همه بازها', 'overdue' => 'عقب‌افتاده', 'today' => 'امروز', 'upcoming' => 'آینده', 'done' => 'انجام‌شده', 'all' => 'همه'] as $filter => $label)
                                    <button type="button" class="{{ $followUpFilter === $filter ? 'is-active' : '' }}" wire:click="$set('followUpFilter', '{{ $filter }}')" aria-pressed="{{ $followUpFilter === $filter ? 'true' : 'false' }}">{{ $label }}</button>
                                @endforeach
                            </div>
                        </div>

                        @if($followUps->count())
                            <div class="vcw-followup-list">
                                @foreach($followUps as $followUp)
                                    @php
                                        $todayStart = now('Asia/Tehran')->startOfDay();
                                        $tomorrowStart = $todayStart->copy()->addDay();
                                        $isOverdue = $followUp->status === 'open' && $followUp->due_at->lt($todayStart);
                                        $isToday = $followUp->status === 'open' && $followUp->due_at->gte($todayStart) && $followUp->due_at->lt($tomorrowStart);
                                    @endphp
                                    <article class="vcw-followup-row" wire:key="followup-{{ $followUp->id }}">
                                        <button type="button" class="vcw-followup-open" wire:click="openFollowUpDetails({{ $followUp->id }})">
                                            <span class="vcw-followup-icon"><i data-lucide="{{ $followUp->status === 'done' ? 'check-check' : 'calendar-days' }}"></i></span>
                                            <span class="vcw-followup-copy">
                                                <strong>{{ $followUp->title }}</strong>
                                                <small>موعد {{ \Morilog\Jalali\Jalalian::fromCarbon($followUp->due_at->copy()->timezone('Asia/Tehran'))->format('Y/m/d') }}</small>
                                                @if($followUp->note)<span class="vcw-followup-note">{{ $followUp->note }}</span>@endif
                                            </span>
                                            <span class="vcw-followup-status">
                                                @if($followUp->status === 'done')
                                                    <span class="vcw-badge vcw-badge-green">انجام‌شده</span>
                                                @elseif($isOverdue)
                                                    <span class="vcw-badge vcw-badge-coral">عقب‌افتاده</span>
                                                @elseif($isToday)
                                                    <span class="vcw-badge vcw-badge-amber">امروز</span>
                                                @else
                                                    <span class="vcw-badge vcw-badge-indigo">آینده</span>
                                                @endif
                                                <i data-lucide="chevron-left"></i>
                                            </span>
                                        </button>
                                        @if($followUp->status === 'open' && $canManageCrm)
                                            <button type="button" class="vcw-complete-button" wire:click="beginCompletion({{ $followUp->id }})" wire:loading.attr="disabled" wire:target="beginCompletion({{ $followUp->id }})">
                                                <i data-lucide="check"></i><span>ثبت نتیجه</span>
                                            </button>
                                        @endif
                                    </article>
                                @endforeach
                            </div>
                            <div class="vcw-pagination">{{ $followUps->links() }}</div>
                        @else
                            <div class="vcw-empty-state"><i data-lucide="calendar-days"></i><strong>پیگیری‌ای در این دسته وجود ندارد</strong><span>می‌توانید برای این مشتری یک پیگیری جدید ثبت کنید.</span>
                                @if($canManageCrm)<button type="button" class="vcw-button vcw-button-soft" wire:click="openFollowUpModal">ثبت پیگیری جدید</button>@endif
                            </div>
                        @endif
                    </div>
                @elseif($activeTab === 'purchases' && $canSales && $purchases && $refunds)
                    <div class="vcw-tab-content">
                        <div class="vcw-section-heading">
                            <div><h2>خریدها و فاکتورها</h2></div>
                            <span class="vcw-badge vcw-badge-indigo">{{ number_format($purchases->total()) }} فاکتور</span>
                        </div>
                        @if($purchases->count())
                            <div class="vcw-table-wrap">
                                <table class="vcw-table">
                                    <thead><tr><th>فاکتور / تاریخ</th><th>کانال فروش</th><th>مبلغ اصلی</th><th>جزئیات</th></tr></thead>
                                    <tbody>
                                        @foreach($purchases as $sale)
                                            <tr wire:key="customer-sale-{{ $sale->id }}">
                                                <td><strong>{{ $sale->invoice_number }}</strong><small>{{ \Morilog\Jalali\Jalalian::fromCarbon($sale->created_at->copy()->timezone('Asia/Tehran'))->format('Y/m/d H:i') }}</small></td>
                                                <td>{{ $sale->channel === 'pos' ? 'صندوق' : 'فروش مستقیم' }}</td>
                                                <td>{{ number_format($sale->total_toman) }} تومان</td>
                                                <td><button class="vcw-text-button" type="button" wire:click="selectReceipt({{ $sale->id }})">مشاهده فاکتور</button></td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                            <div class="vcw-pagination">{{ $purchases->links() }}</div>
                        @else
                            <div class="vcw-empty-inline">فاکتوری برای این مشتری ثبت نشده است.</div>
                        @endif

                        <details class="vcw-collapse">
                            <summary>مرجوعی‌ها <span>{{ number_format($refunds->total()) }} سند</span></summary>
                            @if($refunds->count())
                                <div class="vcw-table-wrap">
                                    <table class="vcw-table">
                                        <thead><tr><th>سند / کالا</th><th>تعداد</th><th>اثر مرجوعی</th><th>دلیل و زمان</th></tr></thead>
                                        <tbody>
                                            @foreach($refunds as $return)
                                                <tr wire:key="refund-{{ $return->id }}">
                                                    <td><strong>مرجوعی #{{ $return->id }}</strong><small>فاکتور {{ \Modules\Sales\Models\Sale::invoiceNumberFor($return->item->sale_id) }} · {{ $return->item->name }}</small></td>
                                                    <td>{{ $return->quantity }}</td>
                                                    <td>{{ $return->refund_method === 'debt' ? 'کاهش بدهی' : 'بازپرداخت' }} · {{ number_format($return->refund_toman) }} تومان</td>
                                                    <td>{{ $return->reason }}<small>{{ \Morilog\Jalali\Jalalian::fromCarbon($return->created_at->copy()->timezone('Asia/Tehran'))->format('Y/m/d') }} · {{ $return->user->name }}</small></td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                                <div class="vcw-pagination">{{ $refunds->links() }}</div>
                            @else
                                <p class="vcw-empty-inline">مرجوعی ثبت‌شده‌ای وجود ندارد.</p>
                            @endif
                        </details>
                    </div>
                @elseif($activeTab === 'details')
                    <div class="vcw-tab-content">
                        <div class="vcw-section-heading"><div><h2>اطلاعات تکمیلی مشتری</h2></div></div>
                        <dl class="vcw-details-grid">
                            <div><dt>نام مشتری</dt><dd>{{ $customer->name }}</dd></div>
                            <div><dt>نوع مشتری</dt><dd>{{ $customer->customer_type === 'business' ? 'حقوقی / مجموعه' : 'حقیقی' }}</dd></div>
                            <div><dt>شماره موبایل اصلی</dt><dd><bdi>{{ $customer->mobile }}</bdi></dd></div>
                            <div><dt>ایمیل</dt><dd><bdi>{{ $customer->email ?: 'ثبت نشده' }}</bdi></dd></div>
                            <div><dt>استان</dt><dd>{{ $customer->province ?: 'ثبت نشده' }}</dd></div>
                            <div><dt>شهر</dt><dd>{{ $customer->city ?: 'ثبت نشده' }}</dd></div>
                            <div><dt>نشانی</dt><dd>{{ $customer->address ?: 'ثبت نشده' }}</dd></div>
                            <div class="vcw-detail-wide"><dt>یادداشت داخلی</dt><dd>{{ $customer->note ?: 'یادداشتی ثبت نشده است.' }}</dd></div>
                        </dl>
                        @if($canManageCustomer)
                            <div class="vcw-details-actions"><button type="button" class="vcw-button vcw-button-soft" wire:click="openCustomerModal"><i data-lucide="pencil"></i> ویرایش اطلاعات مشتری</button></div>
                        @endif
                    </div>
                @endif
            </section>
        </main>

        <aside class="vcw-sidebar">
            <section class="vcw-panel vcw-side-card">
                <div class="vcw-side-heading"><h2>اطلاعات تماس</h2><i data-lucide="contact-round"></i></div>
                <div class="vcw-contact-row">
                    <span class="vcw-contact-icon vcw-icon-indigo"><i data-lucide="smartphone"></i></span>
                    <div><small>شماره موبایل اصلی</small><strong dir="ltr">{{ $customer->mobile }}</strong></div>
                    <a href="tel:{{ $customer->mobile }}" aria-label="تماس با شماره اصلی"><i data-lucide="phone"></i></a>
                </div>
                @foreach($customer->phoneNumbers as $phone)
                    <div class="vcw-contact-row" wire:key="phone-{{ $phone->id }}">
                        <span class="vcw-contact-icon vcw-icon-amber"><i data-lucide="phone"></i></span>
                        <div>
                            <small>{{ ['mobile' => 'موبایل دیگر', 'landline' => 'تلفن ثابت', 'work' => 'شماره کاری', 'other' => 'شماره دیگر'][$phone->type] ?? 'شماره دیگر' }}{{ $phone->label ? ' · '.$phone->label : '' }}</small>
                            <strong dir="ltr">{{ $phone->number_normalized }}</strong>
                        </div>
                        <a href="tel:{{ $phone->number_normalized }}" aria-label="تماس با شماره فرعی"><i data-lucide="phone"></i></a>
                        @can('customers.manage')
                            <button type="button" wire:click="editPhone({{ $phone->id }})" aria-label="ویرایش شماره تماس"><i data-lucide="pencil"></i></button>
                            <button type="button" wire:click="removePhone({{ $phone->id }})" wire:confirm="شماره فرعی حذف شود؟" aria-label="حذف شماره تماس"><i data-lucide="trash-2"></i></button>
                        @endcan
                    </div>
                @endforeach
                @if($customer->city)
                    <div class="vcw-contact-row">
                        <span class="vcw-contact-icon vcw-icon-amber"><i data-lucide="map-pin"></i></span>
                        <div><small>شهر</small><strong>{{ $customer->city }}</strong></div>
                    </div>
                @endif
                @can('customers.manage')
                    <details class="vcw-phone-editor" @if($editingPhoneId) open @endif>
                        <summary><i data-lucide="plus"></i>{{ $editingPhoneId ? 'ویرایش شماره تماس' : 'افزودن شماره دیگر' }}</summary>
                        <form wire:submit="savePhone">
                            <label class="vcw-field">نوع شماره
                                <select wire:model="phoneForm.type"><option value="mobile">موبایل</option><option value="landline">ثابت</option><option value="work">کاری</option><option value="other">دیگر</option></select>
                                @error('phoneForm.type')<small class="vcw-error">{{ $message }}</small>@enderror
                            </label>
                            <label class="vcw-field">شماره تماس *
                                <input type="tel" wire:model="phoneForm.number" dir="ltr" required maxlength="20" placeholder="0912... / 021...">
                                @error('phoneForm.number')<small class="vcw-error">{{ $message }}</small>@enderror
                            </label>
                            <label class="vcw-field">عنوان (اختیاری)<input type="text" wire:model="phoneForm.label" maxlength="60" placeholder="دفتر، منزل و..."></label>
                            <div class="vcw-form-actions">
                                <button class="vcw-button vcw-button-primary" wire:loading.attr="disabled" wire:target="savePhone">ذخیره شماره</button>
                                @if($editingPhoneId)<button class="vcw-button vcw-button-outline" type="button" wire:click="newPhone">انصراف</button>@endif
                            </div>
                        </form>
                    </details>
                @endcan
            </section>

            @if($canCrm)
                <section class="vcw-panel vcw-side-card">
                    <div class="vcw-side-heading"><h2>پیگیری‌های نزدیک</h2><button type="button" class="vcw-text-button" wire:click="setTab('followups')">مشاهده همه</button></div>
                    @forelse($recentFollowUps->take(3) as $followUp)
                        @php
                            $isOverdue = $followUp->status === 'open' && $followUp->due_at->lt(now('Asia/Tehran')->startOfDay());
                        @endphp
                        <button type="button" class="vcw-near-followup" wire:click="openFollowUpDetails({{ $followUp->id }})">
                            <span class="vcw-near-dot {{ $followUp->status === 'done' ? 'is-done' : ($isOverdue ? 'is-overdue' : 'is-open') }}"></span>
                            <span><strong>{{ $followUp->title }}</strong><small>{{ \Morilog\Jalali\Jalalian::fromCarbon($followUp->due_at->copy()->timezone('Asia/Tehran'))->format('Y/m/d') }}</small></span>
                            <i data-lucide="chevron-left"></i>
                        </button>
                    @empty
                        <p class="vcw-side-empty">پیگیری بازی ثبت نشده است.</p>
                    @endforelse
                </section>
            @endif

            <section class="vcw-panel vcw-side-card">
                <div class="vcw-side-heading"><h2>یادداشت داخلی</h2><i data-lucide="message-circle"></i></div>
                @if($customer->note)
                    <p class="vcw-note-text">{{ $customer->note }}</p>
                @else
                    <p class="vcw-side-empty">برای این مشتری یادداشت داخلی ثبت نشده است.</p>
                @endif
            </section>
        </aside>
    </div>

    @if($showFollowUpModal && $canManageCrm)
        <div x-data="{ opener: document.activeElement, destroy() { if(this.opener?.isConnected) this.opener.focus(); } }" x-init="$nextTick(() => $refs.profileFollowup.showModal())">
            <dialog data-commerce-dialog class="vcw-modal crm-profile-dialog" wire:ignore.self x-ref="profileFollowup" aria-labelledby="vcw-followup-modal-title" @close="$wire.closeFollowUpModal(); if(opener?.isConnected) opener.focus()" @click="if ($event.target === $el) $el.close()" wire:key="followup-modal-{{ $editingFollowUpId ?? 'new' }}">
                <header class="vcw-modal-header">
                    <div><h2 id="vcw-followup-modal-title">{{ $editingFollowUpId ? 'ویرایش پیگیری' : 'ثبت پیگیری جدید' }}</h2></div>
                    <button type="button" class="vcw-modal-close" @click="$refs.profileFollowup.close()" aria-label="بستن"><i data-lucide="x"></i></button>
                </header>
                <form wire:submit="saveFollowUp">
                    <div class="vcw-modal-body">
                    @if($errors->any())<p class="crm-cycle-error" data-commerce-dialog-error tabindex="-1" role="alert">{{ $errors->first() }}</p>@endif
                        <label class="vcw-field">عنوان پیگیری *
                            <input type="text" wire:model="followUpForm.title" maxlength="160" required autofocus placeholder="مثلاً تماس برای اعلام قیمت">
                            @error('followUpForm.title')<small class="vcw-error">{{ $message }}</small>@enderror
                        </label>
                        <label class="vcw-field">موعد پیگیری — تاریخ شمسی *
                            <input type="text" wire:model="followUpForm.due_date" dir="ltr" maxlength="10" required placeholder="۱۴۰۵/۰۹/۰۸">
                            @error('followUpForm.due_date')<small class="vcw-error">{{ $message }}</small>@enderror
                            <small class="vcw-field-hint">تاریخ را به شکل سال/ماه/روز وارد کنید.</small>
                        </label>
                        @include('crm::components.responsibility-fields', ['model' => 'followUpForm'])
                        <label class="vcw-field">یادداشت
                            <textarea wire:model="followUpForm.note" rows="4" maxlength="3000" placeholder="جزئیات تماس یا کاری که باید انجام شود..."></textarea>
                            @error('followUpForm.note')<small class="vcw-error">{{ $message }}</small>@enderror
                        </label>
                    </div>
                    <footer class="vcw-modal-footer">
                        <button class="vcw-button vcw-button-primary" type="submit" wire:loading.attr="disabled" wire:target="saveFollowUp">
                            <span wire:loading.remove wire:target="saveFollowUp">{{ $editingFollowUpId ? 'ذخیره تغییرات' : 'ذخیره پیگیری' }}</span>
                            <span wire:loading wire:target="saveFollowUp">در حال ذخیره...</span>
                        </button>
                        <button class="vcw-button vcw-button-outline" type="button" @click="$refs.profileFollowup.close()">انصراف</button>
                    </footer>
                </form>
            </dialog>
        </div>
    @endif

    @if($showFollowUpDetailModal && $selectedFollowUp && $canCrm)
        @php
            $detailOverdue = $selectedFollowUp->status === 'open' && $selectedFollowUp->due_at->lt(now('Asia/Tehran')->startOfDay());
        @endphp
        <div x-data="{ opener: document.activeElement, destroy() { if(this.opener?.isConnected) this.opener.focus(); } }" x-init="$nextTick(() => $refs.profileFollowupDetail.showModal())">
            <dialog data-commerce-dialog class="vcw-modal crm-profile-dialog" wire:ignore.self x-ref="profileFollowupDetail" aria-labelledby="vcw-followup-detail-title" @close="$wire.closeFollowUpDetailModal(); if(opener?.isConnected) opener.focus()" @click="if ($event.target === $el) $el.close()">
                <header class="vcw-modal-header">
                    <div><h2 id="vcw-followup-detail-title">جزئیات پیگیری</h2></div>
                    <button type="button" class="vcw-modal-close" @click="$refs.profileFollowupDetail.close()" aria-label="بستن"><i data-lucide="x"></i></button>
                </header>
                <div class="vcw-modal-body">
                    @if($errors->any())<p class="crm-cycle-error" data-commerce-dialog-error tabindex="-1" role="alert">{{ $errors->first() }}</p>@endif
                    <div class="vcw-detail-title-line">
                        <h3>{{ $selectedFollowUp->title }}</h3>
                        @if($selectedFollowUp->status === 'done')
                            <span class="vcw-badge vcw-badge-green">انجام‌شده</span>
                        @elseif($detailOverdue)
                            <span class="vcw-badge vcw-badge-coral">عقب‌افتاده</span>
                        @else
                            <span class="vcw-badge vcw-badge-amber">باز</span>
                        @endif
                    </div>
                    <dl class="vcw-detail-meta">
                        <div><dt>موعد پیگیری</dt><dd>{{ \Morilog\Jalali\Jalalian::fromCarbon($selectedFollowUp->due_at->copy()->timezone('Asia/Tehran'))->format('Y/m/d') }}</dd></div>
                        <div><dt>مسئول پیگیری</dt><dd>{{ $selectedFollowUp->assignee?->name ?? 'تعیین نشده' }}</dd></div><div><dt>ثبت‌کننده</dt><dd>{{ $selectedFollowUp->user?->name ?: 'کاربر حذف‌شده' }}</dd></div>
                        <div><dt>تاریخ ثبت</dt><dd>{{ \Morilog\Jalali\Jalalian::fromCarbon($selectedFollowUp->created_at->copy()->timezone('Asia/Tehran'))->format('Y/m/d H:i') }}</dd></div>
                        @if($selectedFollowUp->completed_at)
                            <div><dt>تاریخ انجام</dt><dd>{{ \Morilog\Jalali\Jalalian::fromCarbon($selectedFollowUp->completed_at->copy()->timezone('Asia/Tehran'))->format('Y/m/d H:i') }}</dd></div>
                        @endif
                    </dl>
                    <div class="vcw-detail-note"><small>یادداشت</small><p>{{ $selectedFollowUp->note ?: 'برای این پیگیری یادداشتی ثبت نشده است.' }}</p></div>
                </div>
                <footer class="vcw-modal-footer">
                    @if($canManageCrm)
                        @if($selectedFollowUp->status === 'open')<button type="button" class="vcw-button vcw-button-soft" wire:click="editFollowUp({{ $selectedFollowUp->id }})"><i data-lucide="pencil"></i> ویرایش</button>@endif
                        @if($selectedFollowUp->status === 'open')
                            <button type="button" class="vcw-button vcw-button-primary" wire:click="beginCompletion({{ $selectedFollowUp->id }})" wire:loading.attr="disabled" wire:target="beginCompletion({{ $selectedFollowUp->id }})"><i data-lucide="check-check"></i> ثبت نتیجه پیگیری</button>
                        @endif
                    @endif
                    <button type="button" class="vcw-button" wire:click="showActivity({{ $selectedFollowUp->id }})">سابقه و نتیجه</button>
                    <button type="button" class="vcw-button vcw-button-outline" @click="$refs.profileFollowupDetail.close()">بستن</button>
                </footer>
            </dialog>
        </div>
    @endif

    @if($showCustomerModal && $canManageCustomer)
        <div class="vcw-modal-backdrop" wire:click.self="closeCustomerModal" x-on:keydown.escape.window="$wire.closeCustomerModal()" role="presentation">
            <section class="vcw-modal vcw-modal-wide" role="dialog" aria-modal="true" aria-labelledby="vcw-customer-modal-title">
                <header class="vcw-modal-header">
                    <div><h2 id="vcw-customer-modal-title">ویرایش اطلاعات مشتری</h2></div>
                    <button type="button" class="vcw-modal-close" wire:click="closeCustomerModal" aria-label="بستن"><i data-lucide="x"></i></button>
                </header>
                <form wire:submit="saveCustomer">
                    <div class="vcw-modal-body vcw-customer-form-grid">
                        <label class="vcw-field">نام مشتری *
                            <input type="text" wire:model="customerForm.name" maxlength="120" required>
                            @error('customerForm.name')<small class="vcw-error">{{ $message }}</small>@enderror
                        </label>
                        <label class="vcw-field">شماره موبایل اصلی *
                            <input type="tel" wire:model="customerForm.mobile" dir="ltr" maxlength="11" required>
                            @error('customerForm.mobile')<small class="vcw-error">{{ $message }}</small>@enderror
                        </label>
                        <label class="vcw-field">نوع مشتری *
                            <select wire:model="customerForm.customer_type"><option value="person">شخص حقیقی</option><option value="business">شخص حقوقی / مجموعه</option></select>
                            @error('customerForm.customer_type')<small class="vcw-error">{{ $message }}</small>@enderror
                        </label>
                        <label class="vcw-field">ایمیل
                            <input type="email" wire:model="customerForm.email" maxlength="190" dir="ltr">
                            @error('customerForm.email')<small class="vcw-error">{{ $message }}</small>@enderror
                        </label>
                        <label class="vcw-field">استان
                            <select wire:model="customerForm.province">
                                <option value="">انتخاب استان</option>
                                @foreach($provinces as $province)
                                    <option value="{{ $province }}">{{ $province }}</option>
                                @endforeach
                            </select>
                            @error('customerForm.province')<small class="vcw-error">{{ $message }}</small>@enderror
                        </label>
                        <label class="vcw-field">شهر
                            <input type="text" wire:model="customerForm.city" maxlength="100">
                            @error('customerForm.city')<small class="vcw-error">{{ $message }}</small>@enderror
                        </label>
                        <label class="vcw-field vcw-field-wide">نشانی
                            <input type="text" wire:model="customerForm.address" maxlength="1000">
                            @error('customerForm.address')<small class="vcw-error">{{ $message }}</small>@enderror
                        </label>
                        <label class="vcw-field vcw-field-wide">یادداشت داخلی
                            <textarea wire:model="customerForm.note" rows="3" maxlength="2000"></textarea>
                            @error('customerForm.note')<small class="vcw-error">{{ $message }}</small>@enderror
                        </label>
                    </div>
                    <footer class="vcw-modal-footer">
                        <button class="vcw-button vcw-button-primary" type="submit" wire:loading.attr="disabled" wire:target="saveCustomer">
                            <span wire:loading.remove wire:target="saveCustomer">ذخیره تغییرات</span>
                            <span wire:loading wire:target="saveCustomer">در حال ذخیره...</span>
                        </button>
                        <button class="vcw-button vcw-button-outline" type="button" wire:click="closeCustomerModal">انصراف</button>
                    </footer>
                </form>
            </section>
        </div>
    @endif
    @if($canCrm) @include('crm::components.activity-dialogs') @endif
</div>
