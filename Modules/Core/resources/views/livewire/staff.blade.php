<div class="org-chart-page">
    <header class="org-chart-heading">
        <div>
            <span class="org-eyebrow">مدیریت ساختار مجموعه</span>
            <h1>چارت سازمانی</h1>
            <p>واحدها، جایگاه‌ها و ارتباط مدیران و کارکنان را از یک صفحه مدیریت کنید.</p>
        </div>
        <div class="org-heading-actions">
            <button type="button" class="org-button org-button-secondary" wire:click="createUnit">
                <i data-lucide="plus"></i>
                افزودن واحد
            </button>
            <button type="button" class="org-button org-button-primary" wire:click="createEmployee">
                <i data-lucide="user-plus"></i>
                افزودن پرسنل
            </button>
        </div>
    </header>

    <x-workspace.feedback :notice="$notice" />

    <div class="org-chart-toolbar">
        <label class="org-search">
            <i data-lucide="search"></i>
            <input type="search" wire:model.live.debounce.300ms="search" maxlength="120" placeholder="جست‌وجوی نام، سمت یا شماره تماس..." aria-label="جست‌وجوی چارت سازمانی">
        </label>
        <span>برای مشاهده پرونده و ویرایش هر شخص، روی کارت او کلیک کنید.</span>
    </div>

    <section class="org-chart-panel" aria-label="چارت سازمانی مجموعه">
        <div class="org-chart-canvas">
            <div class="org-root-wrap">
                @if($rootEmployee)
                    <button type="button" class="org-root-card" wire:click="openEmployee({{ $rootEmployee->id }})">
                        <span class="org-root-avatar">{{ mb_substr($rootEmployee->name, 0, 1) }}</span>
                        <span class="org-root-copy">
                            <strong>{{ $rootEmployee->name }}</strong>
                            <small>{{ $rootEmployee->position_title ?: 'مدیر مجموعه' }}</small>
                        </span>
                        <span class="org-root-tag">مدیریت مجموعه</span>
                    </button>
                @else
                    <div class="org-root-card org-root-placeholder">
                        <span class="org-root-avatar"><i data-lucide="shield-check"></i></span>
                        <span class="org-root-copy">
                            <strong>مدیریت مجموعه</strong>
                            <small>ریشه ساختار سازمانی</small>
                        </span>
                    </div>
                @endif
            </div>

            <div class="org-units-grid">
                @forelse($unitTree as $node)
                    @include('core::livewire.partials.organization-unit', ['node' => $node])
                @empty
                    <div class="org-chart-empty">
                        <span class="org-empty-icon"><i data-lucide="users"></i></span>
                        <strong>هنوز واحدی در چارت تعریف نشده است.</strong>
                        <p>برای شروع، اولین واحد سازمانی مجموعه را اضافه کنید.</p>
                        <button type="button" class="org-button org-button-secondary" wire:click="createUnit">
                            <i data-lucide="plus"></i>
                            افزودن اولین واحد
                        </button>
                    </div>
                @endforelse
            </div>
        </div>
    </section>

    @if($selectedEmployee)
        <div class="org-drawer-backdrop" wire:click="closeEmployee"></div>
        <aside class="org-drawer" aria-label="پرونده پرسنلی {{ $selectedEmployee->name }}">
            <header class="org-drawer-header">
                <strong>پرونده پرسنلی</strong>
                <button type="button" class="org-close-button" wire:click="closeEmployee" aria-label="بستن پرونده">
                    <i data-lucide="x"></i>
                </button>
            </header>

            <div class="org-drawer-body">
                <div class="org-profile">
                    <span class="org-profile-avatar">{{ mb_substr($selectedEmployee->name, 0, 1) }}</span>
                    <div>
                        <h2>{{ $selectedEmployee->name }}</h2>
                        <p>{{ $selectedEmployee->position_title ?: 'بدون سمت ثبت‌شده' }}</p>
                        <span class="org-status {{ $selectedEmployee->is_active ? 'is-active' : 'is-inactive' }}">
                            {{ $selectedEmployee->is_active ? 'پرسنل فعال' : 'پرسنل غیرفعال' }}
                        </span>
                    </div>
                </div>

                <nav class="org-drawer-tabs" aria-label="بخش‌های پرونده پرسنلی">
                    <button type="button" class="{{ $selectedTab === 'profile' ? 'is-active' : '' }}" wire:click="setEmployeeTab('profile')">اطلاعات</button>
                    <button type="button" class="{{ $selectedTab === 'organization' ? 'is-active' : '' }}" wire:click="setEmployeeTab('organization')">جایگاه سازمانی</button>
                    <button type="button" class="{{ $selectedTab === 'access' ? 'is-active' : '' }}" wire:click="setEmployeeTab('access')">حساب و دسترسی</button>
                </nav>

                @if($selectedTab === 'profile')
                    <div class="org-detail-grid">
                        <div class="org-detail">
                            <small>شماره تماس</small>
                            <strong>{{ $selectedEmployee->phone ?: 'ثبت نشده' }}</strong>
                        </div>
                        <div class="org-detail">
                            <small>وضعیت همکاری</small>
                            <strong>{{ $selectedEmployee->is_active ? 'فعال' : 'غیرفعال' }}</strong>
                        </div>
                        <div class="org-detail">
                            <small>واحد سازمانی</small>
                            <strong>{{ $selectedEmployee->organizationUnit?->name ?: 'بدون واحد' }}</strong>
                        </div>
                        <div class="org-detail">
                            <small>حساب کاربری</small>
                            <strong>{{ $selectedEmployee->user ? 'متصل' : 'ایجاد نشده' }}</strong>
                        </div>
                    </div>
                    <div class="org-drawer-actions">
                        <button type="button" class="org-button org-button-primary" wire:click="editEmployee({{ $selectedEmployee->id }})">
                            <i data-lucide="pencil"></i>
                            ویرایش اطلاعات پرسنل
                        </button>
                        <button type="button" class="org-button org-button-secondary" wire:click="deactivateEmployee({{ $selectedEmployee->id }})">
                            {{ $selectedEmployee->is_active ? 'غیرفعال کردن پرسنل' : 'فعال‌سازی پرسنل' }}
                        </button>
                    </div>
                @elseif($selectedTab === 'organization')
                    <div class="org-detail-grid">
                        <div class="org-detail">
                            <small>واحد سازمانی</small>
                            <strong>{{ $selectedEmployee->organizationUnit?->name ?: 'بدون واحد' }}</strong>
                        </div>
                        <div class="org-detail">
                            <small>سمت</small>
                            <strong>{{ $selectedEmployee->position_title ?: 'تعریف نشده' }}</strong>
                        </div>
                        <div class="org-detail">
                            <small>مدیر مستقیم</small>
                            <strong>{{ $selectedEmployee->manager?->name ?: 'مدیر مستقیم ثبت نشده' }}</strong>
                        </div>
                        <div class="org-detail">
                            <small>وضعیت واحد</small>
                            <strong>{{ $selectedEmployee->organizationUnit ? ($selectedEmployee->organizationUnit->is_active ? 'فعال' : 'غیرفعال') : '—' }}</strong>
                        </div>
                    </div>
                    <button type="button" class="org-button org-button-primary org-full-button" wire:click="editEmployee({{ $selectedEmployee->id }})">
                        <i data-lucide="pencil"></i>
                        ویرایش جایگاه سازمانی
                    </button>
                @else
                    @if($selectedEmployee->user)
                        <div class="org-account-card">
                            <div>
                                <small>حساب ورود به نرم‌افزار</small>
                                <strong><bdi>{{ $selectedEmployee->user->email }}</bdi></strong>
                            </div>
                            <span class="org-status {{ $selectedEmployee->user->is_active ? 'is-active' : 'is-inactive' }}">
                                {{ $selectedEmployee->user->is_active ? 'حساب فعال' : 'حساب غیرفعال' }}
                            </span>
                        </div>
                        @if($selectedEmployee->user->hasRole('owner'))
                            <p class="org-account-note">حساب مدیر اصلی محافظت شده است و دسترسی‌های پایه از این پرونده قابل تغییر نیست.</p>
                        @elseif(\Modules\Core\Support\StaffAccess::editable($selectedEmployee->user) && $selectedEmployee->user->id !== auth()->id())
                            <button type="button" class="org-button org-button-primary org-full-button" wire:click="edit({{ $selectedEmployee->user->id }})">
                                <i data-lucide="shield-check"></i>
                                ویرایش حساب و دسترسی‌ها
                            </button>
                        @else
                            <p class="org-account-note">این حساب دارای نقش یا دسترسی سفارشی است و برای جلوگیری از تغییر ناخواسته، از ویرایشگر ساده قابل تغییر نیست.</p>
                        @endif
                    @else
                        <div class="org-no-account">
                            <span><i data-lucide="user-round"></i></span>
                            <strong>برای این پرسنل حساب کاربری ساخته نشده است.</strong>
                            <p>در صورت نیاز می‌توانید حساب ورود بسازید و دسترسی بخش‌های نرم‌افزار را مشخص کنید.</p>
                            <button type="button" class="org-button org-button-primary" wire:click="createAccountForEmployee({{ $selectedEmployee->id }})">
                                <i data-lucide="user-plus"></i>
                                ایجاد حساب کاربری
                            </button>
                        </div>
                    @endif
                @endif
            </div>
        </aside>
    @endif

    @if($showEmployeeForm)
        <div class="org-modal-backdrop" wire:click.self="closeEmployeeForm">
            <form class="org-modal" wire:submit="saveEmployee">
                <header class="org-modal-header">
                    <div>
                        <strong>{{ $editingEmployeeId ? 'ویرایش اطلاعات پرسنل' : 'افزودن پرسنل جدید' }}</strong>
                        <small>اطلاعات فرد و جایگاه او در ساختار مجموعه</small>
                    </div>
                    <button type="button" class="org-close-button" wire:click="closeEmployeeForm" aria-label="بستن فرم"><i data-lucide="x"></i></button>
                </header>
                <div class="org-modal-body">
                    <label class="org-field">
                        نام و نام خانوادگی *
                        <input wire:model="employeeForm.name" maxlength="120" required autocomplete="off" placeholder="مثلاً علی رضایی">
                        @error('employeeForm.name')<small>{{ $message }}</small>@enderror
                    </label>
                    <label class="org-field">
                        شماره تماس
                        <input wire:model="employeeForm.phone" maxlength="30" inputmode="tel" placeholder="شماره تماس پرسنل">
                        @error('employeeForm.phone')<small>{{ $message }}</small>@enderror
                    </label>
                    <label class="org-field">
                        واحد سازمانی
                        <select wire:model="employeeForm.organization_unit_id">
                            <option value="">بدون واحد سازمانی</option>
                            @foreach($units as $unit)
                                @if($unit->is_active)
                                    <option value="{{ $unit->id }}">{{ $unit->name }}</option>
                                @endif
                            @endforeach
                        </select>
                        @error('employeeForm.organization_unit_id')<small>{{ $message }}</small>@enderror
                    </label>
                    <label class="org-field">
                        سمت سازمانی
                        <input wire:model="employeeForm.position_title" maxlength="120" placeholder="مثلاً مدیر فروش، سرپرست یا فروشنده">
                        @error('employeeForm.position_title')<small>{{ $message }}</small>@enderror
                    </label>
                    <label class="org-field org-field-full">
                        مدیر مستقیم
                        <select wire:model="employeeForm.manager_id">
                            <option value="">بدون مدیر مستقیم</option>
                            @foreach($employees as $person)
                                @if($person->is_active && $person->id !== $editingEmployeeId)
                                    <option value="{{ $person->id }}">{{ $person->name }}{{ $person->position_title ? ' · '.$person->position_title : '' }}</option>
                                @endif
                            @endforeach
                        </select>
                        @error('employeeForm.manager_id')<small>{{ $message }}</small>@enderror
                    </label>
                    <label class="org-checkbox org-field-full">
                        <input type="checkbox" wire:model="employeeForm.is_active">
                        این پرسنل در حال حاضر فعال است
                    </label>
                </div>
                <footer class="org-modal-footer">
                    <button type="button" class="org-button org-button-secondary" wire:click="closeEmployeeForm">انصراف</button>
                    <button type="submit" class="org-button org-button-primary" wire:loading.attr="disabled" wire:target="saveEmployee">
                        <span wire:loading.remove wire:target="saveEmployee">ذخیره اطلاعات</span>
                        <span wire:loading wire:target="saveEmployee">در حال ذخیره…</span>
                    </button>
                </footer>
            </form>
        </div>
    @endif

    @if($showUnitForm)
        <div class="org-modal-backdrop" wire:click.self="closeUnitForm">
            <form class="org-modal" wire:submit="saveUnit">
                <header class="org-modal-header">
                    <div>
                        <strong>{{ $editingUnitId ? 'ویرایش واحد سازمانی' : 'افزودن واحد سازمانی' }}</strong>
                        <small>واحدها و زیرواحدهای مجموعه را تعریف کنید.</small>
                    </div>
                    <button type="button" class="org-close-button" wire:click="closeUnitForm" aria-label="بستن فرم"><i data-lucide="x"></i></button>
                </header>
                <div class="org-modal-body">
                    <label class="org-field org-field-full">
                        نام واحد *
                        <input wire:model="unitForm.name" maxlength="120" required placeholder="مثلاً بازرگانی">
                        @error('unitForm.name')<small>{{ $message }}</small>@enderror
                    </label>
                    <label class="org-field">
                        واحد بالادستی
                        <select wire:model="unitForm.parent_id">
                            <option value="">واحد اصلی مجموعه</option>
                            @foreach($units as $unit)
                                @if($unit->id !== $editingUnitId && $unit->is_active)
                                    <option value="{{ $unit->id }}">{{ $unit->name }}</option>
                                @endif
                            @endforeach
                        </select>
                        @error('unitForm.parent_id')<small>{{ $message }}</small>@enderror
                    </label>
                    <label class="org-field">
                        مدیر واحد
                        <select wire:model="unitForm.manager_employee_id">
                            <option value="">تعیین نشده</option>
                            @foreach($employees as $person)
                                @if($person->is_active)
                                    <option value="{{ $person->id }}">{{ $person->name }}{{ $person->position_title ? ' · '.$person->position_title : '' }}</option>
                                @endif
                            @endforeach
                        </select>
                        @error('unitForm.manager_employee_id')<small>{{ $message }}</small>@enderror
                    </label>
                    <label class="org-checkbox org-field-full">
                        <input type="checkbox" wire:model="unitForm.is_active">
                        این واحد فعال باشد
                    </label>
                </div>
                <footer class="org-modal-footer">
                    <button type="button" class="org-button org-button-secondary" wire:click="closeUnitForm">انصراف</button>
                    <button type="submit" class="org-button org-button-primary" wire:loading.attr="disabled" wire:target="saveUnit">
                        <span wire:loading.remove wire:target="saveUnit">ذخیره واحد</span>
                        <span wire:loading wire:target="saveUnit">در حال ذخیره…</span>
                    </button>
                </footer>
            </form>
        </div>
    @endif

    @if($showForm)
        <div class="org-modal-backdrop" wire:click.self="$set('showForm', false)">
            <form class="org-modal org-account-modal" wire:submit="save" wire:key="staff-account-form-{{ $editingId ?? $linkingEmployeeId ?? 'new' }}">
                <header class="org-modal-header">
                    <div>
                        <strong>
                            @if($linkingEmployeeId)
                                ایجاد حساب برای پرسنل
                            @elseif($editingId)
                                ویرایش حساب و دسترسی‌ها
                            @else
                                ایجاد حساب کاربری
                            @endif
                        </strong>
                        <small>حساب ورود و مجوزهای نرم‌افزار مستقل از سمت سازمانی هستند.</small>
                    </div>
                    <button type="button" class="org-close-button" wire:click="$set('showForm', false)" aria-label="بستن فرم"><i data-lucide="x"></i></button>
                </header>
                <div class="org-modal-body">
                    <label class="org-field">
                        نام نمایشی حساب *
                        <input wire:model="form.name" maxlength="120" required autocomplete="off">
                        @error('form.name')<small>{{ $message }}</small>@enderror
                    </label>
                    <label class="org-field">
                        ایمیل ورود *
                        <input type="email" wire:model="form.email" maxlength="255" dir="ltr" required autocomplete="off">
                        @error('form.email')<small>{{ $message }}</small>@enderror
                    </label>
                    <label class="org-field">
                        {{ $editingId ? 'رمز جدید (اختیاری)' : 'رمز ورود *' }}
                        <input type="password" wire:model="password" maxlength="128" dir="ltr" autocomplete="new-password" @required(!$editingId)>
                        @error('password')<small>{{ $message }}</small>@enderror
                    </label>
                    <label class="org-field">
                        تکرار رمز
                        <input type="password" wire:model="password_confirmation" maxlength="128" dir="ltr" autocomplete="new-password">
                    </label>
                    <label class="org-checkbox org-field-full">
                        <input type="checkbox" wire:model="form.is_active">
                        حساب کاربری فعال باشد
                    </label>
                    <div class="org-permission-intro org-field-full">
                        <strong>دسترسی به بخش‌های نرم‌افزار</strong>
                        <div class="org-permission-presets">
                            <button type="button" wire:click="applyPreset('cashier')">صندوقدار</button>
                            <button type="button" wire:click="applyPreset('warehouse')">انباردار</button>
                            <button type="button" wire:click="applyPreset('viewer')">فقط مشاهده</button>
                            <button type="button" wire:click="applyPreset('empty')">بدون دسترسی</button>
                        </div>
                        @error('form.access')<small>{{ $message }}</small>@enderror
                    </div>
                    @foreach($sections as $section => $label)
                        <label class="org-field">
                            {{ $label }}
                            <select wire:model="form.access.{{ $section }}">
                                <option value="none">دسترسی ندارد</option>
                                @unless($section === 'settings')
                                    <option value="view">فقط مشاهده</option>
                                @endunless
                                <option value="manage">مشاهده و مدیریت</option>
                            </select>
                            @error('form.access.'.$section)<small>{{ $message }}</small>@enderror
                        </label>
                    @endforeach
                </div>
                <footer class="org-modal-footer">
                    <button type="button" class="org-button org-button-secondary" wire:click="$set('showForm', false)">انصراف</button>
                    <button type="submit" class="org-button org-button-primary" wire:loading.attr="disabled" wire:target="save">
                        <span wire:loading.remove wire:target="save">ذخیره حساب و دسترسی‌ها</span>
                        <span wire:loading wire:target="save">در حال ذخیره…</span>
                    </button>
                </footer>
            </form>
        </div>
    @endif
</div>