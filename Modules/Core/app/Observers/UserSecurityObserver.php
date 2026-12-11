<?php

namespace Modules\Core\Observers;

use App\Models\User;
use Illuminate\Support\Str;
use Modules\Core\Actions\RevokeUserSessions;

final class UserSecurityObserver
{
    public function updating(User $user): void
    {
        if ($user->isDirty('password') || ($user->isDirty('is_active') && ! $user->is_active) || $this->mfaChanging($user)) {
            $user->remember_token = Str::random(60);
        }
    }

    public function updated(User $user): void
    {
        if ($user->wasChanged('password') || ($user->wasChanged('is_active') && ! $user->is_active) || $this->mfaChanging($user, true)) {
            app(RevokeUserSessions::class)->handle($user, ! $user->is_active ? 'account_disabled' : ($user->wasChanged('password') ? 'password_changed' : 'mfa_changed'));
        }
    }

    private function mfaChanging(User $user, bool $saved = false): bool
    {
        $fields = ['two_factor_secret', 'two_factor_confirmed_at', 'two_factor_recovery_codes'];

        return ($user->getRawOriginal('two_factor_confirmed_at') !== null || $user->two_factor_confirmed_at !== null)
            && ($saved ? $user->wasChanged($fields) : $user->isDirty($fields));
    }
}
