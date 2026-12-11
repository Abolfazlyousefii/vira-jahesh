<x-layouts.panel title="پروفایل من">
    <div class="v-workspace v-unified-workspace v-account-workspace">
        <div class="s-heading"><div><h1>پروفایل من</h1><p class="s-muted">اطلاعات شخصی و رمز ورود حساب خودتان را مدیریت کنید.</p></div></div>
        @if(session('account_status'))<div class="v-notice" role="status">{{ session('account_status') }}</div>@endif
        <section class="s-panel"><h2>اطلاعات حساب</h2><p class="s-muted">شناسه ورود: <bdi>{{ $user->phone ?: $user->email }}</bdi></p>
            <form method="post" action="{{ route('account.name') }}">@csrf @method('PUT')
                <label class="v-field" for="account-name">نام نمایشی<input id="account-name" name="name" value="{{ old('name', $user->name) }}" maxlength="120" autocomplete="name" required></label>
                @error('name')<p class="v-field-error" role="alert">{{ $message }}</p>@enderror
                <button class="s-btn s-mainbtn" type="submit">ذخیره نام</button>
            </form>
        </section>
        <section class="s-panel"><h2>تغییر رمز ورود</h2>
            @if($errors->updatePassword->any())<div class="v-error-summary" role="alert"><ul>@foreach($errors->updatePassword->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>@endif
            <form method="post" action="{{ route('account.password') }}">@csrf @method('PUT')
                <label class="v-field" for="account-current-password">رمز فعلی<input id="account-current-password" type="password" name="current_password" autocomplete="current-password" required></label>
                <label class="v-field" for="account-password">رمز جدید<input id="account-password" type="password" name="password" autocomplete="new-password" required></label>
                <label class="v-field" for="account-password-confirmation">تکرار رمز جدید<input id="account-password-confirmation" type="password" name="password_confirmation" autocomplete="new-password" required></label>
                <button class="s-btn s-mainbtn" type="submit">تغییر رمز ورود</button>
            </form>
        </section>
        <section class="s-panel"><h2>امنیت حساب</h2><p class="s-muted">ورود دومرحله‌ای با رمزساز و کدهای بازیابی: {{ $user->two_factor_confirmed_at ? 'فعال' : 'غیرفعال' }}</p><a class="s-btn" href="{{ route('account.security') }}">مدیریت ورود دومرحله‌ای</a></section>
    </div>
</x-layouts.panel>
