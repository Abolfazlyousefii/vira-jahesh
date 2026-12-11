<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\UpdateUserPassword;
use App\Actions\Fortify\UpdateUserProfileInformation;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Fortify\Fortify;
use Modules\Core\Actions\ChallengeTwoFactorLogin;
use Modules\Core\Support\IranianMobile;
use Modules\Core\Support\WorkspaceAccess;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Fortify::loginView(fn () => view('auth.login'));
        Fortify::twoFactorChallengeView(fn () => view('auth.two-factor-challenge'));
        Fortify::authenticateUsing(function (Request $request): ?User {
            $identifier = $this->loginIdentifier($request);
            $query = User::query()->where('is_active', true);

            if (IranianMobile::isValid($identifier)) {
                $user = $query->where(function ($query) use ($identifier): void {
                    $query->where('phone', $identifier)
                        ->orWhere('email', $identifier.'@vira.local');
                })->first();
            } else {
                $user = $query->where('email', $identifier)->first();
            }

            return $user && Hash::check((string) $request->input('password'), $user->password) ? $user : null;
        });
        Fortify::createUsersUsing(CreateNewUser::class);
        Fortify::updateUserProfileInformationUsing(UpdateUserProfileInformation::class);
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::redirectUserForTwoFactorAuthenticationUsing(ChallengeTwoFactorLogin::class);

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate($this->loginIdentifier($request).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        RateLimiter::for('otp-request', function (Request $request) {
            $phone = IranianMobile::normalize((string) $request->input('phone'));

            return [
                Limit::perMinute(1)->by('otp-minute:'.$phone.'|'.$request->ip()),
                Limit::perDay((int) config('sms.otp.daily_request_limit', 5))->by('otp-day:'.$phone),
                Limit::perMinute(10)->by('otp-ip-minute:'.$request->ip()),
                Limit::perDay(100)->by('otp-ip-day:'.$request->ip()),
            ];
        });

        RateLimiter::for('otp-verify', function (Request $request) {
            $challenge = (string) $request->session()->get('auth.otp.challenge_id', 'none');

            return Limit::perMinute(10)->by($challenge.'|'.$request->ip());
        });

        RateLimiter::for('passkeys', function (Request $request) {
            $credentialId = $request->input('credential.id');

            return Limit::perMinute(10)->by(
                ($credentialId ?: $request->session()->getId()).'|'.$request->ip()
            );
        });
    }

    private function loginIdentifier(Request $request): string
    {
        $identifier = WorkspaceAccess::digits((string) $request->input(Fortify::username()));
        $phone = IranianMobile::normalize($identifier);

        return IranianMobile::isValid($phone) ? $phone : Str::lower($identifier);
    }
}
