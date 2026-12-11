<x-layouts.base title="امنیت حساب ویرا">
    <main class="workspace-select vira-login vira-security">
        <section class="workspace-select-card admin-login-card" aria-labelledby="security-heading">
            <a class="vira-login-brand" href="{{ route('account.profile') }}" aria-label="بازگشت به پروفایل"><img src="{{ asset('images/vira-symbol.svg') }}" width="42" height="42" alt=""><span lang="en" dir="ltr">VIRA</span></a>
            <div class="workspace-select-intro"><h1 id="security-heading">امنیت حساب</h1><p>ورود دومرحله‌ای · {{ $user->two_factor_confirmed_at ? 'فعال' : 'غیرفعال' }}</p></div>
            @if(session('account_status'))<p class="v-notice" role="status">{{ session('account_status') }}</p>@endif
            @if($errors->any())<div class="v-error-summary" role="alert">@foreach($errors->all() as $message)<p>{{ $message }}</p>@endforeach</div>@endif
            @if($recovery)
                <h2>کدهای بازیابی</h2><p>این کدها را اکنون در محل امنی خارج از این نرم‌افزار ذخیره کنید. هر کد یک بار مصرف است؛ کدهای قبلی با دریافت مجموعه جدید بی‌اعتبار می‌شوند.</p>
                <ul dir="ltr" aria-label="کدهای بازیابی">@foreach($recovery as $recoveryCode)<li><code>{{ $recoveryCode }}</code></li>@endforeach</ul>
                <p class="s-muted">رمزساز فعال است. این صفحه را با دیگران به اشتراک نگذارید؛ کدها در مراجعه عادی بعدی نمایش داده نمی‌شوند.</p>
            @elseif($setup)
                <h2>تأیید اتصال</h2><p>این کد را با برنامهٔ رمزساز اسکن کنید یا کلید زیر را در برنامه وارد کنید. فعال‌سازی پس از تأیید کد کامل می‌شود.</p>
                <div class="v-mfa-qr" aria-label="کد اتصال رمزساز">{!! $user->twoFactorQrCodeSvg() !!}</div>
                <p class="s-muted">کلید راه‌اندازی</p><p dir="ltr"><code>{{ \Laravel\Fortify\Fortify::currentEncrypter()->decrypt($user->two_factor_secret) }}</code></p>
                <form method="post" action="{{ route('account.security.update', 'confirm') }}">@csrf
                    <div class="s-field"><label for="setup-password">رمز فعلی حساب</label><input class="s-input" id="setup-password" type="password" name="current_password" autocomplete="current-password" required dir="ltr"></div>
                    <div class="s-field"><label for="setup-code">کد شش‌رقمی رمزساز</label><input class="s-input" id="setup-code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" dir="ltr" required></div>
                    <button class="s-btn s-mainbtn" type="submit">تأیید و فعال‌سازی</button>
                </form>
            @elseif(! $user->two_factor_confirmed_at)
                <p>پس از ورود با رمز عبور یا پیامک، یک کد دیگر از برنامهٔ رمزساز شما دریافت می‌شود. در پایان، کدهای بازیابی را ذخیره کنید.</p>
                <form method="post" action="{{ route('account.security.update', 'enable') }}">@csrf
                    <div class="s-field"><label for="enable-password">رمز فعلی حساب</label><input class="s-input" id="enable-password" type="password" name="current_password" autocomplete="current-password" required dir="ltr"></div>
                    <button class="s-btn s-mainbtn" type="submit">{{ $user->two_factor_secret ? 'ادامهٔ راه‌اندازی' : 'راه‌اندازی رمزساز' }}</button>
                </form>
            @else
                <p class="v-notice">رمزساز حساب شما فعال است. تغییرات امنیتی، نشست‌های دیگر و ورودهای ذخیره‌شدهٔ قدیمی را باطل می‌کنند.</p>
                <details><summary>کدهای بازیابی جدید</summary><p class="s-muted">کدهای فعلی بی‌اعتبار می‌شوند. کد تازهٔ رمزساز را وارد کنید.</p>@include('account.security-form', ['operation' => 'recovery', 'button' => 'ساخت کدهای جدید'])</details>
                <details><summary>غیرفعال‌کردن ورود دومرحله‌ای</summary><p class="s-muted">با این کار حفاظت عامل دوم حذف می‌شود.</p>@include('account.security-form', ['operation' => 'disable', 'button' => 'غیرفعال‌کردن رمزساز'])</details>
            @endif
            <p><a href="{{ route('account.profile') }}">بازگشت به پروفایل من</a></p>
        </section>
    </main>
</x-layouts.base>
