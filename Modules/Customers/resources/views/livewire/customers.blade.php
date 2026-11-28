<div class="c360 c360-directory">
    <header class="c360-heading customer-directory-heading">
        <div>
            <h1>مشتریان</h1>
            <p>مشتریان مجموعه</p>
        </div>
        @can('customers.manage')
            <button id="customer-create-trigger" type="button" class="c360-button c360-button-primary" wire:click="create">
                <i data-lucide="user-plus"></i>
                مشتری جدید
            </button>
        @endcan
    </header>

    <x-workspace.feedback :notice="$notice" />

    <section class="c360-panel customer-directory-panel" aria-label="فهرست مشتریان">
        <div class="customer-list-toolbar">
            <label class="c360-search customer-directory-search">
                <i data-lucide="search"></i>
                <input type="search" wire:model.live.debounce.350ms="search" placeholder="جست‌وجو با نام یا شماره تماس..." maxlength="120" aria-label="جست‌وجوی مشتریان">
            </label>

            <button
                type="button"
                class="customer-directory-filter-toggle {{ $showFilters ? 'is-open' : '' }}"
                wire:click="toggleFilters"
                aria-expanded="{{ $showFilters ? 'true' : 'false' }}"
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
            <span class="c360-loading" wire:loading wire:target="search,customerTypeFilter,cityFilter,purchaseFilter,followUpFilter">در حال اعمال جست‌وجو و فیلتر…</span>
        </div>

        @if($showFilters)
            <section id="customer-archive-filters" class="customer-filter-panel" aria-label="فیلترهای مشتریان">
                <header class="customer-filter-panel-heading">
                    <div>
                        <h2>فیلترهای مشتریان</h2>
                        <p>مشتریان را بر اساس نوع، شهر، خرید و پیگیری تفکیک کنید.</p>
                    </div>
                    <div class="customer-filter-panel-actions">
                        <button type="button" class="customer-filter-reset" wire:click="resetFilters">
                            <i data-lucide="rotate-ccw"></i>
                            پاک کردن فیلترها
                        </button>
                        <button type="button" class="customer-filter-close" wire:click="toggleFilters" aria-label="بستن فیلترها">
                            <i data-lucide="x"></i>
                        </button>
                    </div>
                </header>

                <div class="customer-filter-grid">
                    <label class="customer-filter-field">
                        نوع مشتری
                        <select wire:model.live="customerTypeFilter">
                            <option value="all">همه انواع مشتری</option>
                            <option value="person">شخص حقیقی</option>
                            <option value="business">مشتری حقوقی</option>
                        </select>
                    </label>

                    <label class="customer-filter-field">
                        شهر
                        <select wire:model.live="cityFilter">
                            <option value="">همه شهرها</option>
                            @foreach($cities as $city)
                                <option value="{{ $city }}">{{ $city }}</option>
                            @endforeach
                        </select>
                    </label>

                    @if($canSales)
                        <label class="customer-filter-field">
                            سابقه خرید
                            <select wire:model.live="purchaseFilter">
                                <option value="all">همه مشتریان</option>
                                <option value="with_sales">دارای سابقه خرید</option>
                                <option value="without_sales">بدون سابقه خرید</option>
                            </select>
                        </label>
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
        @endif

        @if($customers->count())
            <div class="customer-row-list">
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
                                <small>
                                    <span>{{ $customer->customer_type === 'business' ? 'حقوقی' : 'حقیقی' }}</span>
                                    <span aria-hidden="true">·</span>
                                    <bdi>{{ $customer->mobile }}</bdi>
                                </small>
                            </span>

                            <span class="customer-row-city">
                                <small>شهر</small>
                                <strong>{{ $customer->city ?: 'ثبت نشده' }}</strong>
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

            @if($hasMore)
                <footer class="customer-load-more">
                    <div class="customer-load-more-copy">
                        <strong>نمایش {{ number_format($customers->count()) }} از {{ number_format($totalCustomers) }} مشتری</strong>
                        <small>برای مشاهده ادامه آرشیو، ۲۰ مشتری بعدی را بارگذاری کنید.</small>
                    </div>
                    <button type="button" wire:click="loadMore" wire:loading.attr="disabled" wire:target="loadMore">
                        <span wire:loading.remove wire:target="loadMore">
                            <i data-lucide="plus"></i>
                            نمایش ۲۰ مشتری بعدی
                        </span>
                        <span wire:loading wire:target="loadMore">در حال بارگذاری…</span>
                    </button>
                </footer>
            @elseif($customers->count())
                <div class="customer-list-end">
                    <i data-lucide="check-circle-2"></i>
                    همهٔ {{ number_format($totalCustomers) }} مشتری این فهرست نمایش داده شدند.
                </div>
            @endif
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
