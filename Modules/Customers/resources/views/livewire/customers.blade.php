<div class="c360 c360-directory">
    <header class="c360-heading customer-directory-heading">
        <div>
            <h1>مشتریان</h1>
            <p>مشتریان مجموعه</p>
        </div>
        <div class="vt-heading-actions">
        @if(app(\Modules\Sales\Actions\TransferDocumentDirectory::class)->canBrowse())
            <a class="c360-button c360-button-outline" href="{{ route('panel.customers.transfers') }}"><i data-lucide="arrow-left-right"></i> انتقالات</a>
        @endif
        @can('customers.manage')
            <button id="customer-create-trigger" type="button" class="c360-button c360-button-primary" wire:click="create">
                <i data-lucide="user-plus"></i>
                مشتری جدید
            </button>
        @endcan
        </div>
    </header>

    <x-workspace.feedback :notice="$notice" />

    <section class="c360-panel customer-directory-panel" aria-label="فهرست مشتریان">
        <div
            class="customer-directory-tools"
            x-data="{ filtersOpen: false }"
            @keydown.escape.window="filtersOpen = false"
            @click.outside="filtersOpen = false"
        >
            <div class="customer-list-toolbar">
                <label class="c360-search customer-directory-search">
                    <i data-lucide="search"></i>
                    <input type="search" wire:model.live.debounce.350ms="search" placeholder="جست‌وجو با نام یا شماره تماس..." maxlength="120" aria-label="جست‌وجوی مشتریان">
                </label>

                <button
                    type="button"
                    class="customer-directory-filter-toggle"
                    :class="{ 'is-open': filtersOpen }"
                    @click="filtersOpen = !filtersOpen"
                    :aria-expanded="filtersOpen.toString()"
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
                <span class="customer-filter-updating" wire:loading wire:target="search,provinceFilter,purchaseFrom,purchaseTo,purchaseFilter,followUpFilter">
                    <i data-lucide="loader-circle"></i>
                    به‌روزرسانی
                </span>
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

            <div
                class="customer-filter-mobile-backdrop"
                x-show="filtersOpen"
                x-cloak
                x-transition.opacity.duration.180ms
                @click="filtersOpen = false"
                aria-hidden="true"
            ></div>

            <section
                id="customer-archive-filters"
                class="customer-filter-popover"
                aria-label="فیلترهای مشتریان"
                x-show="filtersOpen"
                x-cloak
                x-transition:enter="customer-filter-enter"
                x-transition:enter-start="customer-filter-enter-from"
                x-transition:enter-end="customer-filter-enter-to"
                x-transition:leave="customer-filter-leave"
                x-transition:leave-start="customer-filter-leave-from"
                x-transition:leave-end="customer-filter-leave-to"
            >
                <header class="customer-filter-popover-heading">
                    <div>
                        <strong>فیلتر مشتریان</strong>
                        <span>نتایج با انتخاب هر فیلتر به‌روز می‌شوند.</span>
                    </div>
                    <button type="button" class="customer-filter-reset" wire:click="resetFilters">
                        <i data-lucide="rotate-ccw"></i>
                        پاک کردن فیلترها
                    </button>
                </header>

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
            </section>
        </div>

        @if($customers->count())
            <div class="customer-infinite-scroll" x-data="customerInfiniteScroll($wire)">
                <div
                    class="customer-row-list"
                    wire:loading.class="is-updating"
                    wire:target="search,provinceFilter,purchaseFrom,purchaseTo,purchaseFilter,followUpFilter"
                >
                @foreach($customers as $customer)
                    @php
                        $nextFollowUp = $canCrm && $customer->next_follow_up_at
                            ? \Illuminate\Support\Carbon::parse($customer->next_follow_up_at)->timezone('Asia/Tehran')
                            : null;
                    @endphp
                    <article class="customer-row" wire:key="customer-{{ $customer->id }}">
                        <a
                            class="customer-row-main"
                            href="{{ route('panel.customers.show', $customer->id) }}"
                            aria-label="باز کردن پرونده {{ $customer->name }}"
                        >
                            <img
                                class="customer-avatar-image"
                                src="{{ app(\Modules\Customers\Support\CustomerAvatar::class)->dataUri($customer) }}"
                                alt=""
                                width="44"
                                height="44"
                                loading="lazy"
                            >

                            <span class="customer-row-identity">
                                <strong>{{ $customer->name }}</strong>
                                <small><bdi>{{ $customer->mobile }}</bdi></small>
                            </span>

                            <span class="customer-row-city">
                                <small>استان / شهر</small>
                                <strong>{{ $customer->province ?: 'استان ثبت نشده' }}</strong>
                                @if($customer->city)
                                    <span class="customer-row-city-name">{{ $customer->city }}</span>
                                @endif
                            </span>

                            <span class="customer-row-history">
                                @if($canSales)
                                    <span class="customer-row-fact">
                                        <small>آخرین خرید</small>
                                        <strong>
                                            {{ $customer->last_sale_at
                                                ? \Morilog\Jalali\Jalalian::fromCarbon(\Illuminate\Support\Carbon::parse($customer->last_sale_at)->timezone('Asia/Tehran'))->format('Y/m/d')
                                                : 'بدون سابقه خرید' }}
                                        </strong>
                                    </span>
                                @endif

                                @if($canCrm)
                                    <span class="customer-row-fact">
                                        <small>وضعیت پیگیری</small>
                                        @if(!$nextFollowUp)
                                            <strong class="customer-status-badge is-muted">بدون پیگیری باز</strong>
                                        @elseif($nextFollowUp->lt(now('Asia/Tehran')->startOfDay()))
                                            <strong class="customer-status-badge is-overdue">عقب‌افتاده</strong>
                                        @elseif($nextFollowUp->isSameDay(now('Asia/Tehran')))
                                            <strong class="customer-status-badge is-today">امروز</strong>
                                        @else
                                            <strong class="customer-status-badge is-upcoming">
                                                {{ \Morilog\Jalali\Jalalian::fromCarbon($nextFollowUp)->format('Y/m/d') }}
                                            </strong>
                                        @endif
                                    </span>
                                @endif
                            </span>
                        </a>

                        <div class="customer-row-actions" role="group" aria-label="عملیات {{ $customer->name }}">
                            <a class="customer-row-action is-call" href="tel:{{ $customer->mobile }}" aria-label="تماس با {{ $customer->name }}" title="تماس">
                                <i data-lucide="phone"></i>
                            </a>
                            @if($canManageCrm)
                                <button class="customer-row-action is-follow-up" type="button" wire:click="createFollowUp({{ $customer->id }})" aria-label="ثبت پیگیری برای {{ $customer->name }}" title="پیگیری جدید">
                                    <i data-lucide="calendar-plus"></i>
                                </button>
                            @endif
                            @can('customers.manage')
                                <button class="customer-row-action" type="button" wire:click="edit({{ $customer->id }})" aria-label="ویرایش {{ $customer->name }}" title="ویرایش">
                                    <i data-lucide="pencil"></i>
                                </button>
                            @endcan
                        </div>
                    </article>
                @endforeach
                </div>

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
                        برای شروع، اولین مشتری مجموعه را ثبت کنید.
                    @endif
                </p>
                @if($search !== '' || $activeFilterCount > 0)
                    <button class="c360-button c360-button-outline" type="button" wire:click="clearDirectory">پاک کردن جست‌وجو و فیلترها</button>
                @endif
            </div>
        @endif
    </section>

    @if($showForm)
        <div wire:key="customer-form-modal-{{ $editingId ?? 'new' }}" class="customer-dialog-host" x-data x-init="$nextTick(() => $refs.customerFormDialog.showModal())">
            <dialog
                class="customer-form-dialog"
                x-ref="customerFormDialog"
                aria-labelledby="customer-form-title"
                @close="$wire.closeForm()"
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
                            <input type="text" wire:model="form.name" maxlength="120" required autocomplete="name" placeholder="نام و نام خانوادگی یا نام مجموعه">
                            @error('form.name')<small class="c360-error">{{ $message }}</small>@enderror
                        </label>
                        <label class="customer-form-field">
                            شماره موبایل اصلی *
                            <input type="tel" wire:model="form.mobile" dir="ltr" maxlength="11" required placeholder="09120000000" autocomplete="tel">
                            @error('form.mobile')<small class="c360-error">{{ $message }}</small>@enderror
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
        <div wire:key="customer-follow-up-modal-{{ $followUpCustomer->id }}" class="customer-dialog-host" x-data x-init="$nextTick(() => $refs.followUpDialog.showModal())">
            <dialog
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
