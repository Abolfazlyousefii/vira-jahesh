<x-layouts.base title="انتخاب محیط کاری ویرا">
    <main class="workspace-select vira-login vira-workspace-choice">
        <section class="workspace-select-card" aria-labelledby="workspace-heading">
            <a class="vira-login-brand" href="{{ url('/') }}" aria-label="ویرا، بازگشت به فروشگاه">
                <img src="{{ asset('images/vira-symbol.svg') }}" width="42" height="42" alt="">
                <span lang="en" dir="ltr">VIRA</span>
            </a>
            <div class="workspace-select-intro">
                <h1 id="workspace-heading">انتخاب محیط کاری</h1>
                <p>محیط موردنظرتان را انتخاب کنید.</p>
            </div>
            <div class="workspace-select-options">
                @if($canWebsite)
                    <a class="workspace-select-option workspace-select-option--website" href="{{ route('website.dashboard') }}">
                        <span class="workspace-select-option-icon"><i data-lucide="globe"></i></span>
                        <span class="workspace-select-option-copy">
                            <strong>مدیریت سایت</strong>
                            <small>تنظیمات فروشگاه اینترنتی</small>
                        </span>
                        <i class="workspace-select-arrow" data-lucide="arrow-left"></i>
                    </a>
                @endif
                @if($canErp)
                    <a class="workspace-select-option workspace-select-option--erp" href="{{ route('panel.dashboard') }}">
                        <span class="workspace-select-option-icon"><i data-lucide="layout-dashboard"></i></span>
                        <span class="workspace-select-option-copy">
                            <strong>نرم‌افزار داخلی</strong>
                            <small>کالا، انبار، فروش و مشتریان</small>
                        </span>
                        <i class="workspace-select-arrow" data-lucide="arrow-left"></i>
                    </a>
                @endif
            </div>
            <form class="workspace-select-logout" method="post" action="{{ route('logout') }}">@csrf<button type="submit">خروج از حساب</button></form>
        </section>
    </main>
</x-layouts.base>
