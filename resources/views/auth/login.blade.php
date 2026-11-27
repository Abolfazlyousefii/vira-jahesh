<x-layouts.base title="ورود مدیریت ویرا">
    <main class="workspace-select vira-login">
        <section class="workspace-select-card admin-login-card" aria-labelledby="login-heading">
            <a class="vira-login-brand" href="{{ url('/') }}" aria-label="ویرا، بازگشت به فروشگاه">
                <img src="{{ asset('images/vira-symbol.svg') }}" width="42" height="42" alt="">
                <span lang="en" dir="ltr">VIRA</span>
            </a>
            <div class="workspace-select-intro"><h1 id="login-heading">ورود به ویرا</h1><p>برای دسترسی به محیط مدیریت وارد شوید.</p></div>
<form method="post" action="{{ route('login') }}">@csrf
<div class="s-field"><label for="email">ایمیل یا شمارهٔ کاربری</label><input class="s-input" id="email" type="text" name="email" value="{{ old('email') }}" autocomplete="username" autocapitalize="none" spellcheck="false" required autofocus dir="ltr">@error('email')<p class="s-error" role="alert">{{ $message }}</p>@enderror</div>
<div class="s-field"><label for="password">رمز عبور</label><input class="s-input" id="password" type="password" name="password" autocomplete="current-password" required dir="ltr">@error('password')<p class="s-error" role="alert">{{ $message }}</p>@enderror</div>
<label class="s-flex s-muted vira-login-remember"><input type="checkbox" name="remember">مرا به خاطر بسپار</label>
<button type="submit" class="s-btn s-mainbtn vira-login-submit">ورود</button>
</form>
            <a class="s-link vira-login-back" href="{{ url('/') }}">بازگشت به فروشگاه <span aria-hidden="true">↗</span></a>
        </section>
    </main>
</x-layouts.base>
