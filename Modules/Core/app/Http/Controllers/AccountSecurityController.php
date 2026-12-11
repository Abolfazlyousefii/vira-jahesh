<?php

namespace Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\WorkspaceDestinationResolver;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\ConfirmTwoFactorAuthentication;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Actions\GenerateNewRecoveryCodes;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;
use Modules\Core\Support\WorkspaceAccess;

final class AccountSecurityController extends Controller
{
    public function show(Request $request)
    {
        $this->authorizeAccount($request);

        return $this->screen($request->user());
    }

    public function update(Request $request, string $operation)
    {
        $this->authorizeAccount($request);
        if (is_string($request->input('code'))) {
            $request->merge(['code' => WorkspaceAccess::digits($request->input('code'))]);
        }
        try {
            $request->validate(['current_password' => ['required', 'string', 'max:1024', 'current_password:web']], [], ['current_password' => 'رمز فعلی']);

            return Cache::lock('mfa-user:'.hash('sha256', (string) $request->user()->id), 15)->block(2, function () use ($request, $operation) {
                return DB::transaction(function () use ($request, $operation) {
                    $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
                    abort_unless($user->is_active, 403);
                    // Recheck the password under the row lock as well as form validation.
                    abort_unless(Hash::check($request->string('current_password'), $user->password), 403);
                    $confirmed = $user->two_factor_confirmed_at !== null;
                    if ($operation === 'enable') {
                        abort_if($confirmed, 409);
                        app(EnableTwoFactorAuthentication::class)($user);

                        return $this->screen($user, setup: true);
                    }
                    if ($operation === 'confirm') {
                        abort_if($confirmed || ! $user->two_factor_secret, 409);
                        $this->validateCode($request);
                        try {
                            app(ConfirmTwoFactorAuthentication::class)($user, $request->input('code'));
                        } catch (ValidationException) {
                            throw ValidationException::withMessages(['code' => 'کد رمزساز صحیح نیست؛ کد تازه برنامه را وارد کنید.']);
                        }

                        return $this->screen($user, recovery: $user->recoveryCodes());
                    }
                    if ($confirmed) {
                        $this->validateCode($request);
                        if (! app(TwoFactorAuthenticationProvider::class)->verify(Fortify::currentEncrypter()->decrypt($user->two_factor_secret), $request->input('code'))) {
                            throw ValidationException::withMessages(['code' => 'کد رمزساز صحیح نیست یا قبلاً استفاده شده؛ کد تازه را وارد کنید.']);
                        }
                    }
                    if ($operation === 'disable') {
                        app(DisableTwoFactorAuthentication::class)($user);

                        return redirect()->route('account.security')->with('account_status', 'ورود دومرحله‌ای غیرفعال شد.');
                    }
                    abort_unless($operation === 'recovery' && $confirmed, 409);
                    app(GenerateNewRecoveryCodes::class)($user);

                    return $this->screen($user, recovery: $user->recoveryCodes());
                });
            });
        } catch (ValidationException $exception) {
            throw $exception->redirectTo(route('account.security'));
        } catch (LockTimeoutException) {
            return redirect()->route('account.security')->withErrors(['code' => 'درخواست قبلی در حال بررسی است؛ دوباره تلاش کنید.']);
        }
    }

    private function authorizeAccount(Request $request): void
    {
        $areas = app(WorkspaceDestinationResolver::class)->for($request->user());
        abort_unless($areas['erp'] || $areas['website'], 403);
    }

    private function validateCode(Request $request): void
    {
        $request->validate(['code' => ['required', 'digits:6']], [], ['code' => 'کد شش‌رقمی رمزساز']);
    }

    private function screen(User $user, bool $setup = false, array $recovery = [])
    {
        return response()->view('account.security', ['user' => $user, 'setup' => $setup, 'recovery' => $recovery])
            ->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }
}
