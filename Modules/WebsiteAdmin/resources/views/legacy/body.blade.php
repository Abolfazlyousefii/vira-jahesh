@php
    $destinations = app(\App\Support\WorkspaceDestinationResolver::class)->for(auth()->user());
    $storefrontAvailable = app(\App\Support\ModuleAccess::class)->available('Storefront');
    $canManage = $storefrontAvailable && (auth()->user()->can('website.manage') || auth()->user()->can('storefront.manage'));
@endphp
<body class="vertical-layout vertical-menu-modern 2-columns navbar-floating footer-static legacy-site-admin" data-vira-shell="website" x-data="{ menu: false, mobile: window.innerWidth <= 900 }" @resize.window="mobile=window.innerWidth <= 900; if (!mobile) menu=false" @keydown.escape.window="if (menu) { menu=false; $refs.menuToggle.focus() }">
    <header class="header-navbar navbar navbar-expand-lg navbar-light floating-nav site-toolbar" :inert="menu">
        <button type="button" class="site-menu-toggle" x-ref="menuToggle" @click="menu=true; $nextTick(() => $refs.menuClose.focus())" :aria-expanded="menu" aria-label="منوی مدیریت سایت">☰</button>
        <strong>مدیریت فروشگاه</strong>
        <nav aria-label="دسترسی‌های مدیریت سایت">
            @if($storefrontAvailable)<a href="{{ route('storefront.home') }}" target="_blank" rel="noopener">مشاهده سایت ↗</a>@endif
            @if($destinations['erp'])<a href="{{ route('panel.dashboard') }}">نرم‌افزار داخلی</a>@endif
            @if($destinations['erp'] && $destinations['website'])<a href="{{ route('workspace.select') }}">تغییر محیط</a>@endif
            <form method="post" action="{{ route('logout') }}">@csrf<button type="submit">خروج</button></form>
        </nav>
    </header>
    <aside class="main-menu menu-fixed menu-light menu-accordion menu-shadow site-sidebar" :class="{ 'site-sidebar-open': menu }" :inert="mobile && !menu" aria-label="منوی سایت">
        <button type="button" class="site-menu-toggle" x-ref="menuClose" @click="menu=false; $refs.menuToggle.focus()" aria-label="بستن منوی سایت">×</button>
        <a class="site-brand" href="{{ route('website.dashboard') }}">ویرا <small>مدیریت وب‌سایت</small></a>
        <nav aria-label="بخش‌های مدیریت سایت">
            @if($canManage)
                <a href="{{ route('website.settings') }}" @if(request()->routeIs('website.settings')) aria-current="page" @endif>تنظیمات عمومی فروشگاه</a>
            @endif
        </nav>
        <div class="site-sidebar-user">{{ auth()->user()->name }}</div>
    </aside>
    <button type="button" class="site-menu-overlay" tabindex="-1" x-show="menu" x-cloak @click="menu=false; $refs.menuToggle.focus()" aria-label="بستن منوی سایت"></button>
    <main class="app-content content site-content" :inert="menu">
        <div class="content-wrapper">
            <div class="content-header"><span>مدیریت سایت / {{ $title }}</span><h1>{{ $title }}</h1></div>
            <div class="content-body">{{ $slot }}</div>
        </div>
    </main>
    @livewireScripts
</body>
