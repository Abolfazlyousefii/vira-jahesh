<?php

namespace App\Http\Middleware;

use App\Support\ProductionSecurityProfile;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;

final class TrustInstallationProxies extends TrustProxies
{
    protected $headers = Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO | Request::HEADER_X_FORWARDED_PORT;

    protected function setTrustedProxyIpAddresses(Request $request)
    {
        $proxies = array_filter((array) config('security.trusted_proxies', []), fn ($proxy) => is_string($proxy) && ProductionSecurityProfile::validProxy($proxy));
        $request->setTrustedProxies(array_values($proxies), $this->headers);
    }
}
