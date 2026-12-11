<?php

namespace App\Support;

final class ProductionSecurityProfile
{
    public function apply(): void
    {
        if (! app()->environment('production')) {
            return;
        }

        config([
            'app.debug' => false,
            'session.secure' => true,
            'session.http_only' => true,
            'session.encrypt' => true,
            'session.same_site' => 'lax',
            'session.domain' => null,
            'session.serialization' => 'json',
        ]);
    }

    public function canonicalUrl(): ?string
    {
        $url = (string) config('app.url');
        $parts = filter_var($url, FILTER_VALIDATE_URL) ? parse_url($url) : false;
        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
            || ! in_array($parts['path'] ?? '', ['', '/'], true)) {
            return null;
        }

        return rtrim((string) config('app.url'), '/');
    }

    public static function validProxy(string $proxy): bool
    {
        $parts = explode('/', $proxy);
        if (count($parts) > 2 || ! filter_var($parts[0], FILTER_VALIDATE_IP)) {
            return false;
        }

        return count($parts) === 1 || (ctype_digit($parts[1]) && (int) $parts[1] > 0
            && (int) $parts[1] <= (str_contains($parts[0], ':') ? 128 : 32));
    }
}
