<?php

namespace Modules\Core\Actions;

use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;
use Modules\Core\Support\PendingTwoFactor;

class ChallengeTwoFactorLogin extends RedirectIfTwoFactorAuthenticatable
{
    protected function twoFactorChallengeResponse($request, $user)
    {
        $response = parent::twoFactorChallengeResponse($request, $user);
        PendingTwoFactor::start($request, $user);

        return $response;
    }
}
