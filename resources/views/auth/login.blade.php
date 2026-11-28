<x-layouts.base title="ورود مدیریت ویرا">
    @php
        $smsLoginEnabled = \Modules\Core\Models\SmsSetting::query()->whereKey(1)->where('is_enabled', true)->exists();
        $otpMode = session()->has('auth.otp.challenge_id') || $errors->has('phone') || $errors->has('code') || old('phone');
    @endphp
    <main class="workspace-select vira-login">
        <section class="workspace-select-card admin-login-card" aria-labelledby="login-heading">
            <a class="vira-login-brand" href="{{ url('/') }}" aria-label="ویرا، بازگشت به فروشگاه">
                <img src="{{ asset('images/vira-symbol.svg') }}" width="42" height="42" alt="">
                <span lang="en" dir="ltr">VIRA</span>
            </a>
            <div class="workspace-select-intro">
                <h1 id="login-heading">ورود به ویرا</h1>
                <p>برای دسترسی به محیط مدیریت وارد شوید.</p>
            </div>

            <div x-data="{ mode: @js($otpMode ? 'otp' : 'password') }">
                <div class="vira-login-methods" role="tablist" aria-label="روش ورود">
                    <button type="button" role="tab" :aria-selected="mode === 'password'" :class="{ 'is-active': mode === 'password' }" @click="mode = 'password'">ورود با رمز عبور</button>
                    @if($smsLoginEnabled)
                        <button type="button" role="tab" :aria-selected="mode === 'otp'" :class="{ 'is-active': mode === 'otp' }" @click="mode = 'otp'">ورود با کد پیامکی</button>
                    @endif
                </div>

                <form method="post" action="{{ route('login') }}" x-show="mode === 'password'">
                    @csrf
                    <div class="s-field">
                        <label for="email">شماره موبایل یا ایمیل</label>
                        <input class="s-input" id="email" type="text" name="email" value="{{ old('email') }}" autocomplete="username" autocapitalize="none" spellcheck="false" required autofocus dir="ltr">
                        @error('email')<p class="s-error" role="alert">{{ $message }}</p>@enderror
                    </div>
                    <div class="s-field">
                        <label for="password">رمز عبور</label>
                        <input class="s-input" id="password" type="password" name="password" autocomplete="current-password" required dir="ltr">
                        @error('password')<p class="s-error" role="alert">{{ $message }}</p>@enderror
                    </div>
                    <label class="s-flex s-muted vira-login-remember"><input type="checkbox" name="remember">مرا به خاطر بسپار</label>
                    <button type="submit" class="s-btn s-mainbtn vira-login-submit">ورود</button>
                </form>

                @if($smsLoginEnabled)
                    <section x-show="mode === 'otp'" x-cloak>
                        @if(session()->has('auth.otp.challenge_id'))
                            <p class="vira-login-otp-status" role="status">{{ session('otp_status', 'کد ورود برای شماره ثبت‌شده ارسال شده است.') }}</p>
                            <p class="vira-login-otp-phone">شماره همراه: <bdi>{{ session('auth.otp.phone') }}</bdi></p>
                            <p class="vira-login-otp-phone">در صورت نرسیدن پیامک، پس از ۶۰ ثانیه درخواست ارسال مجدد کنید.</p>
                            <form method="post" action="{{ route('login.otp.verify') }}">
                                @csrf
                                <div class="s-field">
                                    <label for="otp-code">کد یک‌بارمصرف شش‌رقمی</label>
                                    <input class="s-input" id="otp-code" type="text" name="code" value="{{ old('code') }}" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9۰-۹٠-٩]{6}" required dir="ltr" autofocus>
                                    @error('code')<p class="s-error" role="alert">{{ $message }}</p>@enderror
                                </div>
                                <button type="submit" class="s-btn s-mainbtn vira-login-submit">تأیید کد و ورود</button>
                            </form>
                            <form method="post" action="{{ route('login.otp.request') }}" class="vira-login-resend">
                                @csrf
                                <input type="hidden" name="phone" value="{{ session('auth.otp.phone') }}">
                                <button type="submit">ارسال دوباره کد</button>
                            </form>
                            <form method="post" action="{{ route('login.otp.cancel') }}" class="vira-login-resend">
                                @csrf
                                <button type="submit">تغییر شماره موبایل</button>
                            </form>
                        @else
                            <form method="post" action="{{ route('login.otp.request') }}">
                                @csrf
                                <div class="s-field">
                                    <label for="otp-phone">شماره موبایل پرسنل</label>
                                    <input class="s-input" id="otp-phone" type="tel" name="phone" value="{{ old('phone') }}" inputmode="tel" autocomplete="tel" maxlength="20" required dir="ltr" autofocus>
                                    @error('phone')<p class="s-error" role="alert">{{ $message }}</p>@enderror
                                </div>
                                <button type="submit" class="s-btn s-mainbtn vira-login-submit">ارسال کد ورود</button>
                            </form>
                        @endif
                    </section>
                @endif
            </div>

            <a class="s-link vira-login-back" href="{{ url('/') }}">بازگشت به فروشگاه <span aria-hidden="true">↗</span></a>
        </section>
    </main>
</x-layouts.base>
