@props(['title' => 'میز کار ویرا'])
@inject('moduleAccess', 'App\Support\ModuleAccess')
@php
    $user = auth()->user();
    $homeRoute = 'panel.dashboard';
    // Each child is filtered independently; navigation and search share these destinations.
    $enabled = fn (array $item): bool => $moduleAccess->available($item['module']) && $user->can($item['permission']);
    $link = fn ($module, $permission, $route, $title, $icon) => compact('module', 'permission', 'route', 'title', 'icon');
    $partyDirectory = app(\Modules\Core\Actions\PartyDirectory::class);
    $responsibility = app(\Modules\Core\Support\SalesResponsibilityAccess::class);
    $canSeeSalesManagement = $user->hasRole('owner') || (($employee = $responsibility->employee()) && $responsibility->isSalesManager($employee));
    $canSeeSupplierParties = $partyDirectory->canView('supplier');
    $section = fn (string $label, array $tabs, array $aliases = []) => $tabs[0] + [
        'tabLabel' => $label, 'tabs' => $tabs, 'matches' => [...array_column($tabs, 'route'), ...$aliases],
    ];
    $invoiceDetailRoute = request()->routeIs('panel.sales.show')
        && (! $canSeeSalesManagement || in_array(request()->query('from'), ['mine', 'in-progress'], true));
    $customerSection = $section('نمای مشتریان', [
        $link('Customers', 'customers.view', 'panel.customers', 'مشتریان من', 'users'),
        ...(app(\Modules\Sales\Actions\TransferDocumentDirectory::class)->canBrowse() ? [
            $link('Customers', 'customers.view', 'panel.customers.transfers', 'انتقالات مشتریان', 'arrow-left-right'),
        ] : []),
    ], ['panel.customers.show']);
    $myInvoicesSection = $section('فاکتورها و پیش‌فاکتورها', [
        $link('Sales', 'sales.view', 'panel.sales.mine', 'فاکتورهای من', 'receipt-text') + ['tabTitle' => 'همهٔ فاکتورها'],
        ...(\Modules\Sales\Support\FulfillmentAccess::available() ? [
            $link('Sales', 'sales.view', 'panel.sales.in-progress', 'فاکتورهای در جریان من', 'activity') + ['tabTitle' => 'در جریان'],
        ] : []),
        $link('Sales', 'sales.view', 'panel.sales.proformas', 'پیش‌فاکتورها', 'file-text'),
    ], ['panel.sales.create', ...($invoiceDetailRoute ? ['panel.sales.show'] : [])]);
    $salesSection = $section('نمای مدیریت فروش', [
        $link('Sales', 'sales.view', 'panel.sales', 'فروش و فاکتورها', 'receipt-text') + ['tabTitle' => 'آرشیو فاکتورها'],
        $link('Sales', 'sales.view', 'panel.reports', 'گزارش‌های فروش', 'chart-no-axes-combined'),
    ], $invoiceDetailRoute ? [] : ['panel.sales.show']);
    $warehouseQueues = [];
    foreach (\Modules\Sales\Support\FulfillmentAccess::warehouseNavigation() as $desk => $details) {
        $warehouseQueues[] = $link('Sales', 'panel.access', 'panel.fulfillment.'.$desk, $details['title'], $details['icon']);
    }
    $groups = [
        ['key' => 'commerce', 'title' => 'بازرگانی و فروش', 'icon' => 'users', 'items' => [
            $customerSection,
            $myInvoicesSection,
            $link('Crm', 'crm.view', 'panel.crm', \Modules\Crm\Livewire\FollowUpsPage::TITLE, 'contact-round'),
            ...($canSeeSalesManagement && ($partyDirectory->canView('customer') || $canSeeSupplierParties) ? [
                $link('Core', 'panel.access', 'panel.parties', 'اشخاص و طرف‌حساب‌ها', 'users'),
            ] : []),
            ...($canSeeSalesManagement ? [$salesSection] : []),
        ]],
        ['key' => 'finance', 'title' => 'مالی', 'icon' => 'wallet-cards', 'items' => [
            $link('Accounting', 'accounting.view', 'panel.accounting', 'دفتر حسابداری', 'calculator') + ['matches' => ['panel.accounting', 'panel.accounting.statements*']],
            $link('Accounting', 'accounting.view', 'panel.accounting.journals', 'اسناد حسابداری', 'files') + ['matches' => ['panel.accounting.journals', 'panel.accounting.create', 'panel.accounting.journal']],
            $link('Accounting', 'accounting.view', 'panel.accounting.parties', 'گردش حساب اشخاص', 'book-open-text') + ['matches' => ['panel.accounting.parties*', 'panel.accounting.collections*', ...(request()->route('side') === 'sale' ? ['panel.accounting.returns'] : [])]],
            ...($user->can('accounting.view') ? [
                $link('Accounting', 'accounting-treasury.view', 'panel.accounting.treasury', 'خزانه‌داری', 'wallet') + ['matches' => ['panel.accounting.treasury*']],
                $link('Accounting', 'accounting-cheques.view', 'panel.accounting.cheques', 'چک‌های حسابداری', 'book-open-text'),
                ...($moduleAccess->available('Inventory') && $user->can('inventory.view') ? [$link('Accounting','accounting-purchases.view','panel.accounting.purchases','خرید و تأمین‌کنندگان','shopping-bag') + ['matches' => ['panel.accounting.purchases*', ...(request()->route('side') === 'purchase' ? ['panel.accounting.returns'] : [])]]] : []),
                ...(\Modules\Accounting\Support\ValuationAccess::visible() ? [$link('Accounting', 'accounting-valuation.view', 'panel.accounting.valuation', 'ارزش‌گذاری موجودی', 'boxes')] : []),
                $link('Accounting', 'accounting-expenses.view', 'panel.accounting.expenses', 'هزینه‌ها و تنخواه', 'receipt-text'),
                $link('Accounting', 'accounting-settings.manage', 'panel.accounting.rules', 'قواعد صدور سند', 'sliders-horizontal'),
            ] : []),
            ...(\Modules\Sales\Support\FulfillmentAccess::canView('finance') ? [
                $link('Sales', 'fulfillment-finance.view', 'panel.fulfillment.finance', 'بررسی مالی فاکتورها', 'wallet-cards'),
            ] : []),
        ]],
        ['key' => 'inventory', 'title' => 'انبار و لجستیک', 'icon' => 'boxes', 'items' => [
            $link('Catalog', 'catalog.view', 'panel.catalog', 'کالاهای انبار', 'package'),
            $link('Inventory', 'inventory.view', 'panel.inventory', 'حواله‌های انبار', 'files'),
            ...(!$canSeeSalesManagement && $canSeeSupplierParties ? [
                $link('Inventory', 'inventory.view', 'panel.parties', 'اشخاص و طرف‌حساب‌ها', 'users'),
            ] : []),
            ...$warehouseQueues,
            ...(config('vira.reservation_overview.enabled') ? [
                $link('Inventory', 'inventory.view', 'panel.inventory.reservations', 'رزرو موجودی', 'clock'),
            ] : []),
            ...(\Modules\Inventory\Support\StocktakeAccess::canEnter() ? [
                $link('Inventory', 'panel.access', 'panel.inventory.stocktakes', 'انبارگردانی', 'clipboard-check'),
            ] : []),
        ]],
        ['key' => 'pos', 'title' => 'فروش حضوری', 'icon' => 'scan-line', 'items' => [
            $link('Pos', 'pos.view', 'panel.pos', 'صندوق فروش حضوری', 'scan-line'),
        ]],
        ['key' => 'people', 'title' => 'عملیات و پرسنل', 'icon' => 'user-round-cog', 'items' => $user->hasRole('owner') ? [
            $link('Core', 'users.manage', 'panel.staff', 'چارت سازمانی', 'user-round-cog'),
        ] : []],
        ['key' => 'settings', 'title' => 'تنظیمات مجموعه', 'icon' => 'settings', 'items' => [
            $link('Core', 'settings.manage', 'panel.settings', 'اطلاعات مجموعه', 'settings'),
            ...($moduleAccess->available('Catalog') && $user->can('catalog.view') && $user->can('catalog.manage') && \Modules\Catalog\Support\CatalogFeatures::available() ? [
                $link('Catalog', 'settings.manage', 'panel.goods-settings', 'اطلاعات پایه کالا', 'sliders-horizontal'),
            ] : []),
            $link('Core', 'settings.manage', 'panel.settings.sms', 'تنظیمات پیامکی', 'message-square'),
            ...($user->can('inventory.view') && $user->can('inventory.manage') ? [
                $link('Inventory', 'settings.manage', 'panel.warehouse-settings', 'تنظیمات انبار و لجستیک', 'warehouse'),
            ] : []),
            $link('Core', 'modules.manage', 'panel.modules', 'ماژول‌های مجموعه', 'blocks'),
        ]],
    ];
    foreach ($groups as &$group) {
        $group['items'] = array_values(array_filter($group['items'], $enabled));
        $group['active'] = collect($group['items'])->contains(fn ($item) => request()->routeIs(...($item['matches'] ?? [$item['route'].'*'])));
    }
    unset($group);
    $groups = array_values(array_filter($groups, fn ($group) => count($group['items'])));
    $searchItems = [['title' => 'میز کار', 'route' => $homeRoute, 'icon' => 'layout-dashboard']];
    $pageTabs = [];
    $pageTabLabel = '';
    foreach ($groups as $group) {
        foreach ($group['items'] as $item) {
            $tabs = array_values(array_filter($item['tabs'] ?? [$item], $enabled));
            $searchItems = [...$searchItems, ...$tabs];
            if (count($tabs) > 1 && request()->routeIs(...array_column($tabs, 'route'))) {
                $pageTabs = $tabs;
                $pageTabLabel = $item['tabLabel'];
            }
        }
    }
    $quickActions = array_values(array_filter([
        ['module' => 'Sales', 'permission' => 'sales.manage', 'route' => 'panel.sales.create', 'title' => 'صدور فاکتور', 'icon' => 'receipt-text'],
        ['module' => 'Customers', 'permission' => 'customers.manage', 'route' => 'panel.customers', 'title' => 'ثبت مشتری', 'icon' => 'user-plus'],
        ['module' => 'Catalog', 'permission' => 'catalog.manage', 'route' => 'panel.catalog.create', 'title' => 'تعریف کالای جدید', 'icon' => 'package-plus'],
        ['module' => 'Crm', 'permission' => 'crm.manage', 'route' => 'panel.crm', 'title' => 'ثبت پیگیری', 'icon' => 'calendar-plus'],
    ], $enabled));
    $navigationAccent = collect($groups)->firstWhere('active', true)['key'] ?? 'home';
    // One semantic accent per workspace area; the application shell remains navy/teal.
    $area = match (true) {
        request()->routeIs('panel.customers*', 'panel.parties*') => 'customers',
        request()->routeIs('panel.crm*') => 'crm',
        request()->routeIs('panel.catalog*') => 'catalog',
        request()->routeIs('panel.inventory*', 'panel.fulfillment.picking', 'panel.fulfillment.dispatch') => 'inventory',
        request()->routeIs('panel.sales*', 'panel.pos*', 'panel.reports*', 'panel.fulfillment.finance') => 'sales',
        default => 'core',
    };
@endphp
<x-layouts.base :title="$title">
    <div class="v4-app app-shell" data-vira-shell="management" data-navigation-accent="{{ $navigationAccent }}" :class="{'sidebar-open': menu, 'mobile-search-open': mobileSearch}" x-data="panelNavigation" @keydown.escape.window="if (menu) closeMenu(); else if (mobileSearch) closeSearch(); quickOpen = false; searchOpen = false" @resize.window="smallScreen = innerWidth <= 920; if (!smallScreen) { menu = false; mobileSearch = false; }">
        <button x-show="menu" x-cloak type="button" tabindex="-1" class="sidebar-overlay" @click="closeMenu()" aria-label="بستن منوی اصلی"></button>
        <main class="workspace" data-vira-section="{{ $area }}">
            <header class="topbar" :inert="smallScreen && menu">
                <button type="button" class="mobile-menu" x-ref="mobileToggle" @click="openMenu()" aria-label="باز کردن منوی اصلی" aria-controls="vira-mobile-navigation" :aria-expanded="menu"><i data-lucide="menu"></i></button>
                <a class="panel-mobile-brand" data-panel-mobile-brand href="{{ route($homeRoute) }}" aria-label="میز کار ویرا"><img src="/images/vira-symbol.svg" width="26" height="26" alt=""><span lang="en" dir="ltr">VIRA</span></a>
                <button type="button" class="panel-mobile-search-toggle" x-ref="mobileSearchToggle" @click="openSearch()" aria-label="باز کردن جست‌وجو" aria-controls="vira-header-search" :aria-expanded="mobileSearch"><i data-lucide="search"></i></button>
                <div class="global-search" id="vira-header-search" @click.outside="if (!$event.target.closest('.panel-mobile-search-toggle')) { if (mobileSearch && smallScreen) closeSearch(); else searchOpen=false; }" @keydown.window.ctrl.k.prevent="openSearch()" @keydown.window.meta.k.prevent="openSearch()">
                    <label class="search-box" for="vira-nav-search">
                        <i data-lucide="search"></i>
                        <input id="vira-nav-search" x-ref="searchInput" x-model="searchTerm" @focus="searchOpen=true" @input="searchOpen=true" type="search" placeholder="جست‌وجوی بخش‌ها..." autocomplete="off" aria-label="جست‌وجوی بخش‌ها">
                        <kbd class="shortcut">Ctrl K</kbd>
                    </label>
                    <button type="button" class="panel-mobile-search-close" @click="closeSearch()" aria-label="بستن جست‌وجو"><i data-lucide="x"></i></button>
                    <div class="search-results v4-search-results" x-show="searchOpen" x-cloak>
                        <div class="popover-title">رفتن به بخش</div>
                        @foreach($searchItems as $item)
                            <a class="search-result" x-show="@js($item['title']).includes(searchTerm.trim())" href="{{ route($item['route']) }}"><i data-lucide="{{ $item['icon'] }}"></i>{{ $item['title'] }}</a>
                        @endforeach
                        <p class="v4-search-empty" x-show="searchTerm.trim() !== '' && !@js(array_column($searchItems, 'title')).some(label => label.includes(searchTerm.trim()))">بخشی با این عنوان پیدا نشد.</p>
                    </div>
                </div>
                <div class="top-actions">
                    @if(count($quickActions))
                        <div class="v4-quick" @click.outside="quickOpen=false">
                            <button class="create-button" type="button" @click="quickOpen = !quickOpen; mobileSearch=false; searchOpen=false" :aria-expanded="quickOpen" aria-label="ایجاد جدید"><i data-lucide="plus"></i><span>ایجاد جدید</span></button>
                            <div class="v4-quick-menu" x-show="quickOpen" x-cloak>
                                @foreach($quickActions as $action)
                                    <a href="{{ route($action['route']) }}"><i data-lucide="{{ $action['icon'] }}"></i>{{ $action['title'] }}</a>
                                @endforeach
                            </div>
                        </div>
                    @endif
                    <div class="v-account-menu" x-data="{ accountOpen: false }" @click.outside="accountOpen=false" @keydown.escape.stop="accountOpen=false; $refs.accountToggle.focus()">
                        <button type="button" class="user-chip" x-ref="accountToggle" @click="accountOpen=!accountOpen" :aria-expanded="accountOpen" aria-controls="vira-account-menu" aria-label="پروفایل من">{{ mb_substr($user->name, 0, 1) }}</button>
                        <div class="v-account-popover" id="vira-account-menu" x-show="accountOpen" x-cloak>
                            <strong>{{ $user->name }}</strong><small>{{ $user->hasRole('owner') ? 'مدیر مجموعه' : 'همکار مجموعه' }}</small>
                            <a href="{{ route('account.profile') }}"><i data-lucide="user-round"></i>پروفایل و تغییر نام</a>
                            <a href="{{ route('account.profile') }}#account-password"><i data-lucide="shield-check"></i>تغییر رمز ورود</a>
                            <form method="post" action="{{ route('logout') }}">@csrf<button type="submit"><i data-lucide="log-out"></i>خروج از حساب</button></form>
                        </div>
                    </div>
                </div>
            </header>
            <div class="dashboard-main v4-panel-main" :inert="menu">
                @unless(request()->routeIs($homeRoute) || request()->routeIs('panel.customers.show'))
                    <div class="v4-panel-breadcrumb">ویرا / {{ $title }}</div>
                @endunless
                <div class="v4-panel-body">
                    @if($pageTabs)
                        <nav class="commerce-page-nav" aria-label="{{ $pageTabLabel }}" data-commerce-pages>
                            @foreach($pageTabs as $tab)
                                <a href="{{ route($tab['route']) }}" @if(request()->routeIs($tab['route'])) aria-current="page" @endif>
                                    {{ $tab['tabTitle'] ?? $tab['title'] }}
                                </a>
                            @endforeach
                        </nav>
                    @endif
                    {{ $slot }}
                </div>
            </div>
        </main>
        <aside class="sidebar" id="vira-mobile-navigation" x-ref="navigation" @keydown.tab="trapMenu($event)" :inert="smallScreen && !menu" aria-label="منوی اصلی" :role="menu ? 'dialog' : 'complementary'" :aria-modal="menu ? 'true' : null">
            <div class="brand-row">
                <a class="brand-mark" href="{{ route($homeRoute) }}" aria-label="خانه ویرا"><img src="/images/vira-symbol.svg" alt="" width="40" height="40"></a>
                <a href="{{ route($homeRoute) }}" class="brand-copy"><div class="brand-name" lang="en" dir="ltr">VIRA</div><div class="brand-sub">مدیریت یکپارچه کسب‌وکار</div></a>
                <button type="button" class="mobile-menu" x-ref="mobileClose" @click="closeMenu()" aria-label="بستن منو"><i data-lucide="x"></i></button>
            </div>
            <nav class="nav-scroll" aria-label="بخش‌های ویرا">
                <div class="nav-label">فضای کاری</div>
                <div class="nav-list">
                    <a class="nav-link {{ request()->routeIs('panel.dashboard') ? 'active' : '' }}" href="{{ route($homeRoute) }}" @if(request()->routeIs('panel.dashboard')) aria-current="page" @endif><i data-lucide="layout-dashboard"></i><span>میز کار</span></a>
                    @foreach($groups as $index => $group)
                        <div class="nav-group" data-navigation-group="{{ $group['key'] }}" x-data="{ open: @js($group['active']) }">
                            <button type="button" class="nav-link nav-group-trigger {{ $group['active'] ? 'active' : '' }}" @click="open = !open" :aria-expanded="open" aria-controls="vira-nav-group-{{ $index }}">
                                <span class="nav-section-icon" aria-hidden="true"><i data-lucide="{{ $group['icon'] }}"></i></span><span>{{ $group['title'] }}</span><i class="nav-group-chevron" data-lucide="chevron-down"></i>
                            </button>
                            <div id="vira-nav-group-{{ $index }}" class="nav-sublist" x-show="open" x-cloak>
                                @foreach($group['items'] as $item)
                                    @php
                                        $activeItem = request()->routeIs(...($item['matches'] ?? [$item['route']])) || ($item['route'] === 'panel.parties' && request()->routeIs('panel.parties.*')) || ($item['route'] === 'panel.inventory' && request()->routeIs('panel.inventory.*') && ! request()->routeIs('panel.inventory.stocktakes*', 'panel.inventory.reservations')) || ($item['route'] === 'panel.inventory.stocktakes' && request()->routeIs('panel.inventory.stocktakes.*')) || ($item['route'] === 'panel.warehouse-settings' && request()->routeIs('panel.warehouse-settings.*'));
                                        if (request()->routeIs('panel.accounting') && request()->query('tab') === 'journals') {
                                            $activeItem = $item['route'] === 'panel.accounting.journals';
                                        }
                                    @endphp
                                    <a href="{{ route($item['route']) }}" data-vira-area="{{ $item['module'] }}" class="nav-sub-link {{ $activeItem ? 'active' : '' }}" @if($activeItem) aria-current="{{ isset($item['tabs']) && !request()->routeIs($item['route']) ? 'location' : 'page' }}" @endif>{{ $item['title'] }}</a>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            </nav>
        </aside>
    </div>
</x-layouts.base>
