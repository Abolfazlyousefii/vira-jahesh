<?php

namespace Modules\Core\Contracts;

interface SmsGateway
{
    /**
     * Send a single-recipient approved pattern message.
     *
     * @param  array<int|string, string>  $variables
     * @param  array<string, mixed>  $credentials
     */
    public function sendPattern(string $recipient, array $variables, array $credentials, string $patternCode): void;
}
