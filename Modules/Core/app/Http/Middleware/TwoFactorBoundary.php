<?php

namespace Modules\Core\Http\Middleware;

use App\Models\User;
use App\Support\ModuleAccess;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Core\Support\CredentialStamp;
use Modules\Core\Support\WorkspaceAccess;

final class TwoFactorBoundary
{
    public function handle(Request $request, Closure $next)
    {
        // Enrollment is exclusively through the guarded Core account actions.
        if ($request->is('user/two-factor-*', 'user/confirmed-two-factor-authentication')) {
            abort(404);
        }
        if (! $request->is('two-factor-challenge')) {
            return $next($request);
        }
        abort_unless(app(ModuleAccess::class)->available('Core'), 403);
        if (is_string($request->input('code'))) {
            $request->merge(['code' => WorkspaceAccess::digits($request->input('code'))]);
        }
        $id = $request->session()->get('login.id');
        $work = function () use ($request, $next, $id) {
            return DB::transaction(function () use ($request, $next, $id) {
                $user = $id ? User::query()->lockForUpdate()->find($id) : null;
                $started = (int) $request->session()->get('login.started_at', 0);
                if (! $user?->is_active || ! $user->two_factor_confirmed_at || ! $user->two_factor_secret || $started > now()->timestamp || $started < now()->timestamp - 300 ||
                    ! hash_equals(CredentialStamp::for($user), (string) $request->session()->get('login.credential_stamp', ''))) {
                    $request->session()->forget('login');

                    return redirect()->route('login')->withErrors(['email' => 'مهلت تأیید ورود پایان یافت یا وضعیت حساب تغییر کرد؛ دوباره وارد شوید.']);
                }

                return $next($request);
            });
        };
        if ($request->isMethod('GET')) {
            return $work();
        }
        try {
            return Cache::lock('mfa-user:'.hash('sha256', (string) $id), 15)->block(2, $work);
        } catch (LockTimeoutException) {
            return response('درخواست قبلی در حال بررسی است؛ کمی صبر کنید و دوباره تلاش کنید.', 423);
        }
    }
}
