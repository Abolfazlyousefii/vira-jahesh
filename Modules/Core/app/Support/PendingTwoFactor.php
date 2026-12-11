<?php

namespace Modules\Core\Support;

use App\Models\User;
use Illuminate\Http\Request;

final class PendingTwoFactor
{
    public static function start(Request $request, User $user): void
    {
        $request->session()->regenerate();
        $request->session()->put([
            'login.id' => $user->id,
            // No trusted-device shortcut is offered for MFA accounts yet.
            'login.remember' => false,
            'login.started_at' => now()->timestamp,
            'login.credential_stamp' => CredentialStamp::for($user),
        ]);
    }
}
