<div class="commerce-surface c360 c360-directory vp-parties vp-mine">
    <x-commerce.heading title="مشتریان من" description="پرونده، سوابق خرید و ارتباط با مشتریان مجموعه" icon="users">
        <button type="button" class="c360-button c360-button-outline" wire:click="directoryOutput('print')" wire:loading.attr="disabled"><i data-lucide="printer" aria-hidden="true"></i> چاپ فهرست</button>
        <button type="button" class="c360-button c360-button-outline" wire:click="directoryOutput('export')" wire:loading.attr="disabled"><i data-lucide="download" aria-hidden="true"></i> CSV</button>
        @can('customers.manage')
            <button id="customer-create-trigger" type="button" class="c360-button c360-button-primary" wire:click="create"><i data-lucide="user-plus"></i>مشتری جدید</button>
        @endcan
    </x-commerce.heading>

    <x-workspace.feedback :notice="$notice" />
    <x-commerce.loading target="search,provinceFilter,purchaseFrom,purchaseTo,purchaseFilter,followUpFilter,resetFilters,loadMore" />

    <section class="vp-metrics" aria-label="خلاصه مشتریان من">
        @foreach($metrics as $filter => [$label,$icon,$color,$count])
            <button type="button" class="vp-card vp-metric {{ $color }}" wire:click="filterDirectory('{{ $filter }}')"
                aria-pressed="{{ ($filter === 'all' && !$activeFilterCount) || ($filter !== 'all' && in_array($filter,[$purchaseFilter,$followUpFilter],true)) ? 'true' : 'false' }}">
                <span class="vp-icon {{ $color }}"><i data-lucide="{{ $icon }}" aria-hidden="true"></i></span>
                <span>{{ $label }}<strong>{{ number_format($count) }}</strong></span>
            </button>
        @endforeach
    </section>

    <section class="c360-panel customer-directory-panel" aria-label="فهرست مشتریان">
        <div class="vp-list-head">
            <div><h2>فهرست مشتریان</h2><small>{{ number_format($totalCustomers) }} نتیجه</small></div>
            @if(app(\Modules\Core\Actions\PartyDirectory::class)->canView('customer'))
                <div class="vp-segment"><a href="{{ route('panel.parties') }}">اشخاص</a><span aria-current="page">مشتریان من</span></div>
            @endif
        </div>
        <div
            class="customer-directory-tools"
            x-data="commerceDialog"
        >
            <div class="customer-list-toolbar">
                <label class="c360-search customer-directory-search">
                    <i data-lucide="search"></i>
                    <input type="search" wire:model.live.debounce.300ms="search" placeholder="جست‌وجو با نام یا شماره تماس..." maxlength="120" aria-label="جست‌وجوی مشتریان">
                </label>

                <button
                    type="button"
                    class="customer-directory-filter-toggle"
                    :class="{ 'is-open': isOpen }"
                    @click="open($refs.customerFilters)"
                    :aria-expanded="isOpen.toString()"
                    aria-controls="customer-archive-filters"
                >
                    <i data-lucide="sliders-horizontal"></i>
                    فیلترها
                    @if($activeFilterCount > 0)
                        <span class="customer-filter-count">{{ number_format($activeFilterCount) }}</span>
                    @endif
                </button>

                <div class="customer-list-summary" aria-live="polite">
                    <strong>{{ number_format($customers->count()) }}</strong>
                    <span>از</span>
                    <strong>{{ number_format($totalCustomers) }}</strong>
                    <span>مشتری</span>
                </div>

            </div>

            @if($activeFilterCount > 0)
                <div class="customer-active-filters" aria-label="فیلترهای فعال">
                    @if($provinceFilter !== '')
                        <button type="button" wire:click="$set('provinceFilter', '')">
                            استان: {{ $provinceFilter }}
                            <i data-lucide="x"></i>
                        </button>
                    @endif

                    @if($purchaseFrom !== '' || $purchaseTo !== '')
                        <button type="button" wire:click="clearPurchaseRange">
                            خرید: {{ $purchaseFrom ?: 'ابتدا' }} تا {{ $purchaseTo ?: 'امروز' }}
                            <i data-lucide="x"></i>
                        </button>
                    @elseif($canSales && $purchaseFilter !== 'all')
                        <button type="button" wire:click="$set('purchaseFilter', 'all')">
                            {{ $purchaseFilter === 'with_sales' ? 'دارای سابقه خرید' : 'بدون سابقه خرید' }}
                            <i data-lucide="x"></i>
                        </button>
                    @endif

                    @if($canCrm && $followUpFilter !== 'all')
                        <button type="button" wire:click="$set('followUpFilter', 'all')">
                            {{ ['overdue' => 'پیگیری عقب‌افتاده', 'today' => 'موعد امروز', 'upcoming' => 'پیگیری آینده', 'none' => 'بدون پیگیری باز'][$followUpFilter] ?? 'وضعیت پیگیری' }}
                            <i data-lucide="x"></i>
                        </button>
                    @endif

                    <button class="customer-active-filters-clear" type="button" wire:click="resetFilters">پاک کردن همه</button>
                </div>
            @endif

            <dialog data-commerce-dialog wire:ignore.self x-ref="customerFilters" id="customer-archive-filters" class="customer-filter-popover" aria-labelledby="customer-filter-title" @close="restore()" @click="if ($event.target === $el) $el.close()">
                <header class="customer-filter-popover-heading"><div><h2 id="customer-filter-title">فیلتر مشتریان</h2><span>نتایج با انتخاب هر فیلتر به‌روز می‌شوند.</span></div><button type="button" class="commerce-close" @click="$refs.customerFilters.close()" aria-label="بستن فیلتر مشتریان"><i data-lucide="x"></i></button></header>
                <div class="customer-filter-grid">
                    <label class="customer-filter-field">
                        استان
                        <select wire:model.live.debounce.200ms="provinceFilter">
                            <option value="">همه استان‌ها</option>
                            @foreach($provinces as $province)
                                <option value="{{ $province }}">{{ $province }}</option>
                            @endforeach
                        </select>
                    </label>

                    @if($canSales)
                        <label class="customer-filter-field">
                            سابقه خرید
                            <select wire:model.live="purchaseFilter">
                                @if($purchaseFrom === '' && $purchaseTo === '')
                                    <option value="all">همه مشتریان</option>
                                    <option value="without_sales">بدون سابقه خرید</option>
                                @endif
                                <option value="with_sales">دارای سابقه خرید در بازه انتخابی</option>
                            </select>
                        </label>

                        <div class="customer-filter-field customer-purchase-range-field">
                            <span>بازه تاریخ خرید</span>
                            <button type="button" class="customer-date-range-trigger" wire:click="openPurchaseCalendar" aria-expanded="{{ $showPurchaseCalendar ? 'true' : 'false' }}">
                                <i data-lucide="calendar-range"></i>
                                <span>
                                    @if($purchaseFrom !== '' || $purchaseTo !== '')
                                        {{ $purchaseFrom ?: 'ابتدای بازه' }} تا {{ $purchaseTo ?: 'امروز' }}
                                    @else
                                        انتخاب بازه شمسی
                                    @endif
                                </span>
                                <i data-lucide="chevron-down"></i>
                            </button>

                            <div class="customer-date-presets">
                                <button type="button" wire:click="setPurchasePreset('last_7_days')">۷ روز اخیر</button>
                                <button type="button" wire:click="setPurchasePreset('last_30_days')">۳۰ روز اخیر</button>
                                <button type="button" wire:click="setPurchasePreset('last_3_months')">۳ ماه اخیر</button>
                                <button type="button" wire:click="setPurchasePreset('this_year')">امسال</button>
                            </div>

                            @error('purchaseFrom')<small class="customer-filter-error">{{ $message }}</small>@enderror
                            @error('purchaseTo')<small class="customer-filter-error">{{ $message }}</small>@enderror

                            @if($showPurchaseCalendar && $purchaseCalendar)
                                <div class="customer-jalali-calendar">
                                    <header class="customer-jalali-calendar-heading">
                                        <button type="button" wire:click="changePurchaseCalendarMonth(-1)" aria-label="ماه قبل">
                                            <i data-lucide="chevron-right"></i>
                                        </button>
                                        <strong>{{ $purchaseCalendarMonths[$purchaseCalendar['month'] - 1] }} {{ $purchaseCalendar['year'] }}</strong>
                                        <button type="button" wire:click="changePurchaseCalendarMonth(1)" aria-label="ماه بعد">
                                            <i data-lucide="chevron-left"></i>
                                        </button>
                                    </header>
                                    <p class="customer-jalali-calendar-hint">
                                        {{ $purchaseRangeStage === 'start' ? 'روز شروع بازه را انتخاب کنید' : 'حالا روز پایان بازه را انتخاب کنید' }}
                                    </p>
                                    <div class="customer-jalali-calendar-week">
                                        @foreach(['ش', 'ی', 'د', 'س', 'چ', 'پ', 'ج'] as $weekday)
                                            <span>{{ $weekday }}</span>
                                        @endforeach
                                    </div>
                                    <div class="customer-jalali-calendar-days">
                                        @for($blank = 0; $blank < $purchaseCalendar['offset']; $blank++)
                                            <span aria-hidden="true"></span>
                                        @endfor
                                        @for($day = 1; $day <= $purchaseCalendar['days']; $day++)
                                            @php
                                                $calendarDate = sprintf('%04d/%02d/%02d', $purchaseCalendar['year'], $purchaseCalendar['month'], $day);
                                                $isRangeStart = $calendarDate === $purchaseFrom;
                                                $isRangeEnd = $calendarDate === $purchaseTo;
                                                $isInRange = $purchaseFrom !== '' && $purchaseTo !== '' && $calendarDate > $purchaseFrom && $calendarDate < $purchaseTo;
                                            @endphp
                                            <button
                                                type="button"
                                                wire:key="purchase-calendar-{{ $purchaseCalendar['year'] }}-{{ $purchaseCalendar['month'] }}-{{ $day }}"
                                                wire:click="selectPurchaseCalendarDay({{ $day }})"
                                                class="{{ $isRangeStart ? 'is-range-start' : '' }} {{ $isRangeEnd ? 'is-range-end' : '' }} {{ $isInRange ? 'is-in-range' : '' }}"
                                                aria-pressed="{{ $isRangeStart || $isRangeEnd ? 'true' : 'false' }}"
                                            >{{ $day }}</button>
                                        @endfor
                                    </div>
                                    @if($purchaseFrom !== '' || $purchaseTo !== '')
                                        <button type="button" class="customer-clear-date-range" wire:click="clearPurchaseRange">پاک کردن بازه انتخابی</button>
                                    @endif
                                </div>
                            @endif
                        </div>
                    @endif

                    @if($canCrm)
                        <label class="customer-filter-field">
                            وضعیت پیگیری
                            <select wire:model.live="followUpFilter">
                                <option value="all">همه وضعیت‌ها</option>
                                <option value="overdue">پیگیری عقب‌افتاده</option>
                                <option value="today">موعد امروز</option>
                                <option value="upcoming">پیگیری آینده</option>
                                <option value="none">بدون پیگیری باز</option>
                            </select>
                        </label>
                    @endif
                </div>
                <footer class="commerce-filter-footer"><button type="button" class="c360-button c360-button-outline" wire:click="resetFilters">پاک کردن فیلترها</button><button type="button" class="c360-button c360-button-primary" @click="$refs.customerFilters.close()">نمایش {{ number_format($totalCustomers) }} مشتری</button></footer>
            </dialog>
        </div>

        @if($customers->count())
            <div class="customer-infinite-scroll" x-data="customerInfiniteScroll($wire)">
                <table class="vp-table vp-mine-table customer-row-list" wire:loading.class="is-updating"
                    wire:target="search,provinceFilter,purchaseFrom,purchaseTo,purchaseFilter,followUpFilter">
                    <thead><tr>
                        <th scope="col">مشتری</th>
                        @if($canSales)<th scope="col">آخرین خرید</th><th scope="col">فاکتورها</th>@endif
                        @if($canCrm)<th scope="col">پیگیری بعدی</th>@endif
                        <th scope="col">مسئول فروش</th><th scope="col">عملیات</th>
                    </tr></thead>
                    <tbody>
                    @foreach($customers as $customer)
                        @php
                            $localDate = fn ($value) => $value ? \Illuminate\Support\Carbon::parse($value,'UTC')->timezone('Asia/Tehran') : null;
                            $jalali = fn ($date) => $date ? \Morilog\Jalali\Jalalian::fromCarbon($date)->format('Y/m/d') : '—';
                            $followUp = $canCrm ? $localDate($customer->next_follow_up_at) : null;
                            $today = now('Asia/Tehran')->startOfDay();
                            $tone = !$followUp ? 'slate' : ($followUp->lt($today) ? 'rose' : ($followUp->isSameDay($today) ? 'teal' : 'blue'));
                        @endphp
                        <tr wire:key="customer-{{ $customer->id }}">
                            <td class="vp-party-main">
                                <div class="vp-title">
                                    <img class="vp-avatar customer-avatar-image" src="{{ app(\Modules\Customers\Support\CustomerAvatar::class)->dataUri($customer) }}" alt="" width="40" height="40" loading="lazy">
                                    <div><a class="vp-person-link" href="{{ route('panel.customers.show',$customer->id) }}">{{ $customer->name }}</a>
                                        <small><bdi>{{ $customer->mobile }}</bdi> @if($customer->party_id) · <bdi>{{ 'P-'.str_pad((string)$customer->party_id,6,'0',STR_PAD_LEFT) }}</bdi>@endif</small>
                                        @if($customer->province || $customer->city)<small>{{ implode(' / ', array_filter([$customer->province,$customer->city])) }}</small>@endif
                                    </div>
                                </div>
                            </td>
                            @if($canSales)
                                <td class="vp-mine-last"><strong>{{ $customer->last_sale_at ? $jalali($localDate($customer->last_sale_at)) : 'بدون سابقه' }}</strong></td>
                                <td class="vp-mine-count">{{ $customer->visible_sale_count }} فاکتور</td>
                            @endif
                            @if($canCrm)
                                <td class="vp-mine-followup">
                                    <span class="vp-badge {{ $tone }}">{{ ['slate'=>'بدون پیگیری باز','rose'=>'عقب‌افتاده','teal'=>'پیگیری امروز','blue'=>$jalali($followUp)][$tone] }}</span>
                                    @if($followUp)<small>{{ $customer->next_follow_up_title }} · {{ $jalali($followUp) }}</small>@endif
                                </td>
                            @endif
                            <td class="vp-mine-seller">{{ $customer->assignedEmployee?->name ?: 'تعیین نشده' }}</td>
                            <td class="vp-party-action">
                                <div class="vp-actions">
                                    @if($canManageCrm)
                                        <button class="vp-btn vp-icon-btn" type="button" wire:click="createFollowUp({{ $customer->id }})" aria-label="ثبت پیگیری برای {{ $customer->name }}" title="ثبت پیگیری"><i data-lucide="calendar-plus" aria-hidden="true"></i></button>
                                    @endif
                                    <details class="vp-menu" x-data @click.outside="$el.open=false" @keydown.escape.stop="$el.open=false; $el.querySelector('summary').focus()">
                                        <summary class="vp-btn" aria-label="عملیات {{ $customer->name }}"><i data-lucide="ellipsis" aria-hidden="true"></i><span>عملیات</span></summary>
                                        <div>
                                            <a href="{{ route('panel.customers.show',$customer->id) }}"><i data-lucide="contact-round" aria-hidden="true"></i> پرونده مشتری</a>
                                            @if($customer->mobile)<a href="tel:{{ $customer->mobile }}"><i data-lucide="phone" aria-hidden="true"></i> تماس</a>@endif
                                            @if($canSales && auth()->user()->can('sales.manage'))
                                                <a href="{{ route('panel.sales.create',['customer'=>$customer->id]) }}"><i data-lucide="receipt-text" aria-hidden="true"></i> صدور فاکتور</a>
                                            @endif
                                            @can('customers.manage')
                                                <button type="button" wire:click="edit({{ $customer->id }})" @click="$el.closest('details').open=false"><i data-lucide="pencil" aria-hidden="true"></i> ویرایش مشتری</button>
                                            @endcan
                                        </div>
                                    </details>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>

                <div class="customer-infinite-footer">
                    @if($hasMore)
                        <div class="customer-skeleton-list" wire:loading.flex wire:target="loadMore" aria-hidden="true">
                            @for($skeleton = 0; $skeleton < 3; $skeleton++)
                                <div class="customer-skeleton-row">
                                    <span class="customer-skeleton-avatar"></span>
                                    <span class="customer-skeleton-copy">
                                        <i></i>
                                        <i></i>
                                    </span>
                                    <span class="customer-skeleton-meta"></span>
                                    <span class="customer-skeleton-meta"></span>
                                </div>
                            @endfor
                        </div>
                    @else
                        <div class="customer-list-end">
                            <i data-lucide="check-circle-2"></i>
                            همهٔ {{ number_format($totalCustomers) }} مشتری نمایش داده شدند.
                        </div>
                    @endif
                    <span
                        x-ref="sentinel"
                        class="customer-infinite-sentinel"
                        wire:key="customer-infinite-sentinel"
                        @if(!$hasMore) hidden @endif
                        aria-hidden="true"
                    ></span>
                </div>
            </div>
        @else
            <div class="c360-empty customer-directory-empty">
                <i data-lucide="search-x"></i>
                <h2>
                    @if($search !== '')
                        نتیجه‌ای پیدا نشد
                    @elseif($activeFilterCount > 0)
                        با فیلترهای انتخاب‌شده مشتری پیدا نشد
                    @else
                        هنوز مشتری ثبت نشده
                    @endif
                </h2>
                <p>
                    @if($search !== '')
                        نام یا شماره دیگری جست‌وجو کنید یا فیلترها را پاک کنید.
                    @elseif($activeFilterCount > 0)
                        ترکیب فیلترها نتیجه‌ای نداشت؛ فیلترها را تغییر دهید یا پاک کنید.
                    @else
                        مشتری فعالی در محدوده دسترسی شما ثبت نشده است.
                    @endif
                </p>
                @if($search !== '' || $activeFilterCount > 0)
                    <button class="c360-button c360-button-outline" type="button" wire:click="clearDirectory">پاک کردن جست‌وجو و فیلترها</button>
                @endif
            </div>
        @endif
    </section>

    @if($showForm)
        <div wire:key="customer-form-modal-{{ $editingId ?? 'new' }}" class="customer-dialog-host" x-data="commerceDialog" x-init="$nextTick(() => open($refs.customerFormDialog))">
            <dialog data-commerce-dialog
                wire:ignore.self
                class="customer-form-dialog"
                x-ref="customerFormDialog"
                aria-labelledby="customer-form-title"
                @close="$wire.closeForm(); restore()"
                @click.self="$el.close()"
            >
                <header class="customer-dialog-header">
                    <div>
                        <h2 id="customer-form-title">{{ $editingId ? 'ویرایش مشتری' : 'مشتری جدید' }}</h2>
                        <p>اطلاعات پایه مشتری را ثبت کنید.</p>
                    </div>
                    <button type="button" class="customer-dialog-close" aria-label="بستن پنجره" @click="$refs.customerFormDialog.close()">
                        <i data-lucide="x"></i>
                    </button>
                </header>

                <form class="customer-dialog-form" wire:submit="save">
                    <div class="customer-form-grid">
                        <label class="customer-form-field">
                            نام مشتری *
                            <input type="text" wire:model="form.name" maxlength="120" required autofocus autocomplete="name" placeholder="نام و نام خانوادگی یا نام مجموعه" aria-invalid="{{ $errors->has('form.name') ? 'true' : 'false' }}" @if($errors->has('form.name')) aria-describedby="customer-name-error" @endif>
                            @error('form.name')<small id="customer-name-error" class="c360-error" role="alert">{{ $message }}</small>@enderror
                        </label>
                        <label class="customer-form-field">
                            شماره موبایل اصلی *
                            <input type="tel" wire:model="form.mobile" dir="ltr" maxlength="11" required placeholder="09120000000" autocomplete="tel" aria-invalid="{{ $errors->has('form.mobile') ? 'true' : 'false' }}" @if($errors->has('form.mobile')) aria-describedby="customer-mobile-error" @endif>
                            @error('form.mobile')<small id="customer-mobile-error" class="c360-error" role="alert">{{ $message }}</small>@enderror
                        </label>
                        <label class="customer-form-field">
                            نوع مشتری
                            <select wire:model="form.customer_type">
                                <option value="person">شخص حقیقی</option>
                                <option value="business">کسب‌وکار / حقوقی</option>
                            </select>
                            @error('form.customer_type')<small class="c360-error">{{ $message }}</small>@enderror
                        </label>
                        <label class="customer-form-field">
                            ایمیل (اختیاری)
                            <input type="email" wire:model="form.email" maxlength="190" dir="ltr" autocomplete="email" placeholder="name@example.com">
                            @error('form.email')<small class="c360-error">{{ $message }}</small>@enderror
                        </label>
                        <label class="customer-form-field">
                            استان
                            <select wire:model="form.province">
                                <option value="">انتخاب استان</option>
                                @foreach($provinces as $province)
                                    <option value="{{ $province }}">{{ $province }}</option>
                                @endforeach
                            </select>
                            @error('form.province')<small class="c360-error">{{ $message }}</small>@enderror
                        </label>
                        <label class="customer-form-field">
                            شهر
                            <input wire:model="form.city" maxlength="100" autocomplete="address-level2">
                            @error('form.city')<small class="c360-error">{{ $message }}</small>@enderror
                        </label>
                        <label class="customer-form-field">
                            نشانی
                            <input wire:model="form.address" maxlength="1000" autocomplete="street-address">
                            @error('form.address')<small class="c360-error">{{ $message }}</small>@enderror
                        </label>
                        <label class="customer-form-field is-wide">
                            یادداشت داخلی
                            <textarea wire:model="form.note" rows="3" maxlength="2000" placeholder="اطلاعاتی که فقط کارکنان مجاز می‌بینند"></textarea>
                            @error('form.note')<small class="c360-error">{{ $message }}</small>@enderror
                        </label>
                    </div>

                    <div class="customer-form-actions">
                        <button class="c360-button c360-button-primary" type="submit" wire:loading.attr="disabled" wire:target="save">
                            <span wire:loading.remove wire:target="save">{{ $editingId ? 'ذخیره تغییرات' : 'ذخیره مشتری' }}</span>
                            <span wire:loading wire:target="save">در حال ذخیره…</span>
                        </button>
                        <button class="c360-button c360-button-outline" type="button" @click="$refs.customerFormDialog.close()">انصراف</button>
                    </div>
                </form>
            </dialog>
        </div>
    @endif

    @if($showFollowUpForm && $followUpCustomer)
        <div wire:key="customer-follow-up-modal-{{ $followUpCustomer->id }}" class="customer-dialog-host" x-data="commerceDialog" x-init="$nextTick(() => open($refs.followUpDialog))">
            <dialog data-commerce-dialog
                wire:ignore.self
                class="customer-form-dialog customer-follow-up-dialog"
                x-ref="followUpDialog"
                aria-labelledby="customer-follow-up-title"
                @close="$wire.closeFollowUp()"
                @click.self="$el.close()"
            >
                <header class="customer-dialog-header">
                    <div>
                        <h2 id="customer-follow-up-title">پیگیری جدید</h2>
                        <p>برای {{ $followUpCustomer->name }}</p>
                    </div>
                    <button type="button" class="customer-dialog-close" aria-label="بستن پنجره" @click="$refs.followUpDialog.close()">
                        <i data-lucide="x"></i>
                    </button>
                </header>

                <form class="customer-dialog-form" wire:submit="saveFollowUp">
                    <div class="customer-form-grid">
                        <label class="customer-form-field is-wide">
                            عنوان پیگیری *
                            <input type="text" wire:model="followUpForm.title" maxlength="160" required placeholder="مثلاً تماس برای اعلام قیمت">
                            @error('followUpForm.title')<small class="c360-error">{{ $message }}</small>@enderror
                        </label>
                        <label class="customer-form-field is-wide">
                            تاریخ سررسید (شمسی) *
                            <input type="text" wire:model="followUpForm.due_date" dir="ltr" inputmode="numeric" placeholder="۱۴۰۵/۰۹/۰۷" required>
                            @error('followUpForm.due_date')<small class="c360-error">{{ $message }}</small>@enderror
                        </label>
                        @include('crm::components.responsibility-fields', ['model' => 'followUpForm'])
                        <label class="customer-form-field is-wide">
                            توضیحات
                            <textarea wire:model="followUpForm.note" rows="3" maxlength="3000" placeholder="جزئیات تماس یا کاری که باید انجام شود"></textarea>
                            @error('followUpForm.note')<small class="c360-error">{{ $message }}</small>@enderror
                        </label>
                    </div>

                    <div class="customer-form-actions">
                        <button class="c360-button c360-button-primary" type="submit" wire:loading.attr="disabled" wire:target="saveFollowUp">
                            <span wire:loading.remove wire:target="saveFollowUp">ثبت پیگیری</span>
                            <span wire:loading wire:target="saveFollowUp">در حال ثبت…</span>
                        </button>
                        <button class="c360-button c360-button-outline" type="button" @click="$refs.followUpDialog.close()">انصراف</button>
                    </div>
                </form>
            </dialog>
        </div>
    @endif
</div>
