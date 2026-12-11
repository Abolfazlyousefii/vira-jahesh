<x-layouts.base title="تأیید دومرحله‌ای ویرا">
    <main class="workspace-select vira-login vira-security">
        <section class="workspace-select-card admin-login-card" aria-labelledby="mfa-heading">
            <a class="vira-login-brand" href="{{ route('login') }}" aria-label="بازگشت به ورود"><img src="{{ asset('images/vira-symbol.svg') }}" width="42" height="42" alt=""><span lang="en" dir="ltr">VIRA</span></a>
            <div class="workspace-select-intro"><h1 id="mfa-heading">تأیید ورود</h1><p>برای تکمیل ورود، کد برنامهٔ رمزساز خود را وارد کنید.</p></div>
            @if($errors->any())<div class="v-error-summary" role="alert">@foreach($errors->all() as $message)<p>{{ $message }}</p>@endforeach</div>@endif
            <form method="post" action="{{ route('two-factor.login.store') }}">@csrf
                <div class="s-field"><label for="mfa-code">کد شش‌رقمی رمزساز</label><input id="mfa-code" class="s-input" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" dir="ltr" required autofocus></div>
                <button class="s-btn s-mainbtn vira-login-submit" type="submit">تأیید و ورود</button>
            </form>
            <details class="s-field"><summary>به رمزساز دسترسی ندارم</summary><p class="s-muted">یکی از کدهای بازیابی ذخیره‌شده را وارد کنید. هر کد فقط یک بار قابل استفاده است.</p>
                <form method="post" action="{{ route('two-factor.login.store') }}">@csrf
                    <label for="mfa-recovery">کد بازیابی</label><input id="mfa-recovery" class="s-input" name="recovery_code" type="text" autocomplete="off" dir="ltr" maxlength="64" required>
                    <button class="s-btn vira-login-submit" type="submit">ورود با کد بازیابی</button>
                </form>
            </details>
            <form method="post" action="{{ route('login.two-factor.cancel') }}">@csrf<button class="s-btn" type="submit">انصراف و بازگشت به ورود</button></form>
        </section>
    </main>
</x-layouts.base>
