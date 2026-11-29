<?php

namespace Modules\Core\Services\Sms\Drivers;

use Illuminate\Support\Facades\Http;
use Modules\Core\Contracts\SmsGateway;
use RuntimeException;

class MeliPayamakDriver implements SmsGateway
{
    private const ENDPOINT = 'https://rest.payamak-panel.com/api/SendSMS/BaseServiceNumber';

    public function sendPattern(string $recipient, array $variables, array $credentials, string $patternCode): void
    {
        if (count($variables) !== 1) {
            throw new RuntimeException('MeliPayamak base-number patterns require exactly one variable.');
        }

        $response = Http::asForm()
            ->connectTimeout(5)
            ->timeout(12)
            ->post(self::ENDPOINT, [
                'username' => $credentials['username'],
                'password' => $credentials['password'],
                'text' => (string) reset($variables),
                'to' => $recipient,
                'bodyId' => $patternCode,
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('The SMS provider returned an unsuccessful HTTP response.');
        }

        $payload = $response->json();
        $value = is_array($payload)
            ? ($payload['Value'] ?? $payload['value'] ?? null)
            : $payload;

        if ($value === null) {
            $body = trim($response->body());
            $value = is_numeric($body) ? $body : null;
        }

        // MeliPayamak returns a long numeric receipt ID on success. Its API
        // also uses short positive integers for errors (for example 2, 7, 10).
        // Accepting any positive number would silently report failed sends as
        // successful OTP deliveries.
        $receipt = is_scalar($value) ? trim((string) $value) : '';

        if (preg_match('/^[0-9]{16,}$/D', $receipt) !== 1) {
            throw new RuntimeException('The SMS provider rejected the pattern message.');
        }
    }
}
