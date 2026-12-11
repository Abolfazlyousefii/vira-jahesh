<?php

namespace Modules\Core\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Core\Models\LoginOtp;

final class RevokeUserSessions
{
    public function handle(User $user, string $reason): void
    {
        // The shop bridge uses these same database sessions as its live authority.
        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))
                ->where('user_id', $user->id)->delete();
        }

        LoginOtp::where('user_id', $user->id)->whereNull('consumed_at')->update(['consumed_at' => now()]);

        if (in_array($reason, ['password_changed', 'mfa_changed'], true) && auth()->id() === $user->id && request()->hasSession()) {
            request()->session()->regenerate();
        }

        activity('security')->performedOn($user)->withProperties(['reason' => $reason])->log('sessions.revoked');
    }
}
