<?php

namespace Modules\Core\Support;

use App\Models\User;

final class CredentialStamp
{
    public static function for(User $user): string
    {
        return hash_hmac('sha256', json_encode([$user->getAuthPassword(), $user->getRememberToken()], JSON_THROW_ON_ERROR), config('app.key'));
    }
}
