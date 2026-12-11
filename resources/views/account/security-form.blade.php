<form method="post" action="{{ route('account.security.update', $operation) }}">@csrf
    <div class="s-field"><label for="{{ $operation }}-password">رمز فعلی حساب</label><input class="s-input" id="{{ $operation }}-password" name="current_password" type="password" autocomplete="current-password" dir="ltr" required></div>
    <div class="s-field"><label for="{{ $operation }}-code">کد شش‌رقمی رمزساز</label><input class="s-input" id="{{ $operation }}-code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" dir="ltr" maxlength="6" required></div>
    <button class="s-btn" type="submit">{{ $button }}</button>
</form>
