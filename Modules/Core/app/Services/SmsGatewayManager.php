<?php

namespace Modules\Core\Services;

use LogicException;
use Modules\Core\Contracts\SmsGateway;
use Modules\Core\Models\SmsSetting;
use RuntimeException;

class SmsGatewayManager
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public function providers(): array
    {
        return config('sms.providers', []);
    }

    public function isConfigured(?SmsSetting $settings): bool
    {
        if (! $settings || ! $settings->is_enabled || blank($settings->pattern_code)) {
            return false;
        }

        $provider = $this->providers()[$settings->provider] ?? null;
        if (! is_array($provider) || ! isset($provider['driver'])) {
            return false;
        }

        $credentials = data_get($settings->credentials ?? [], $settings->provider, []);
        foreach ($provider['required_credentials'] ?? [] as $key) {
            if (blank($credentials[$key] ?? null)) {
                return false;
            }
        }

        return true;
    }

    public function sendOtp(SmsSetting $settings, string $recipient, string $code): void
    {
        if (! $this->isConfigured($settings)) {
            throw new RuntimeException('SMS gateway is not configured.');
        }

        $provider = $this->providers()[$settings->provider];
        $driver = app($provider['driver']);

        if (! $driver instanceof SmsGateway) {
            throw new LogicException('Configured SMS driver does not implement the gateway contract.');
        }

        $credentials = data_get($settings->credentials ?? [], $settings->provider, []);
        $driver->sendPattern($recipient, ['code' => $code], $credentials, $settings->pattern_code);
    }
}
