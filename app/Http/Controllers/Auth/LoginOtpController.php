<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Modules\Core\Models\LoginOtp;
use Modules\Core\Models\SmsSetting;
use Modules\Core\Services\SmsGatewayManager;
use Modules\Core\Support\IranianMobile;
use Modules\Core\Support\PendingTwoFactor;
use Modules\Core\Support\WorkspaceAccess;
use Throwable;

class LoginOtpController extends Controller
{
    public function requestCode(Request $request, SmsGatewayManager $gateways): RedirectResponse
    {
        $phone = IranianMobile::normalize((string) $request->input('phone'));
        $request->merge(['phone' => $phone]);

        $request->validate([
            'phone' => ['required', 'regex:/^09[0-9]{9}$/'],
        ], [
            'phone.required' => 'شماره موبایل را وارد کنید.',
            'phone.regex' => 'شماره موبایل معتبر وارد کنید.',
        ]);

        $settings = SmsSetting::find(1);
        if (! $gateways->isConfigured($settings)) {
            return back()->withErrors(['phone' => 'ورود پیامکی هنوز در تنظیمات فعال نشده است.'])->withInput();
        }

        $previousChallenge = $request->session()->pull('auth.otp.challenge_id');
        if ($previousChallenge) {
            LoginOtp::whereKey($previousChallenge)->whereNull('consumed_at')->update(['consumed_at' => now()]);
        }

        LoginOtp::where('created_at', '<', now()->subDay())->delete();

        $user = User::query()
            ->where('phone', $phone)
            ->where('is_active', true)
            ->first();

        $code = (string) random_int(100000, 999999);
        $challenge = LoginOtp::create([
            'id' => (string) Str::uuid(),
            'user_id' => $user?->id,
            'phone' => $phone,
            'code_hash' => Hash::make($code),
            'attempts' => 0,
            'expires_at' => now()->addSeconds((int) config('sms.otp.expires_seconds', 120)),
        ]);

        if ($user) {
            try {
                $gateways->sendOtp($settings, $phone, $code);
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        $request->session()->put([
            'auth.otp.challenge_id' => $challenge->id,
            'auth.otp.phone' => $phone,
        ]);

        return back()
            ->with('otp_sent', true)
            ->with('otp_status', 'اگر حساب فعالی با این شماره وجود داشته باشد، کد ورود ارسال می‌شود.');
    }

    public function verify(Request $request): RedirectResponse
    {
        $code = WorkspaceAccess::digits((string) $request->input('code'));
        $request->merge(['code' => $code]);
        $request->validate([
            'code' => ['required', 'digits:6'],
        ], [
            'code.required' => 'کد پیامکی را وارد کنید.',
            'code.digits' => 'کد پیامکی باید شش رقم باشد.',
        ]);

        $challengeId = $request->session()->get('auth.otp.challenge_id');
        if (! $challengeId) {
            return back()->withErrors(['code' => 'درخواست ورود معتبر نیست؛ دوباره کد بگیرید.']);
        }

        $user = DB::transaction(function () use ($challengeId, $code): ?User {
            $challenge = LoginOtp::query()->whereKey($challengeId)->lockForUpdate()->first();
            if (! $challenge || $challenge->consumed_at || $challenge->expires_at->isPast()) {
                if ($challenge && ! $challenge->consumed_at) {
                    $challenge->consumed_at = now();
                    $challenge->save();
                }

                return null;
            }

            $maxAttempts = (int) config('sms.otp.max_attempts', 5);
            if ($challenge->attempts >= $maxAttempts) {
                $challenge->consumed_at = now();
                $challenge->save();

                return null;
            }

            $challenge->attempts++;
            if (! Hash::check($code, $challenge->code_hash)) {
                if ($challenge->attempts >= $maxAttempts) {
                    $challenge->consumed_at = now();
                }
                $challenge->save();

                return null;
            }

            $user = $challenge->user_id
                ? User::query()
                    ->whereKey($challenge->user_id)
                    ->where('phone', $challenge->phone)
                    ->where('is_active', true)
                    ->first()
                : null;

            $challenge->consumed_at = now();
            $challenge->save();

            return $user;
        });

        if (! $user) {
            return back()->withErrors(['code' => 'کد واردشده معتبر نیست یا مهلت آن پایان یافته است.']);
        }

        $request->session()->forget(['auth.otp.challenge_id', 'auth.otp.phone']);
        if ($user->two_factor_secret && $user->two_factor_confirmed_at) {
            PendingTwoFactor::start($request, $user);

            return redirect()->route('two-factor.login');
        }

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->forget(['auth.otp.challenge_id', 'auth.otp.phone']);

        return redirect()->intended('/admin');
    }

    public function cancel(Request $request): RedirectResponse
    {
        $challengeId = $request->session()->pull('auth.otp.challenge_id');
        if ($challengeId) {
            LoginOtp::whereKey($challengeId)->whereNull('consumed_at')->update(['consumed_at' => now()]);
        }

        $request->session()->forget('auth.otp.phone');

        return redirect()->route('login');
    }
}
