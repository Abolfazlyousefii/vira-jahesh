<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;

// Authentication adapter only. Original shop controllers and views remain unchanged.
final class ViraBridgeGate
{
    public static function identity(string $lease): ?array
    {
        try {
            $secret = trim(file_get_contents(dirname(base_path()).'/original-shop-bridge/secret'));
            $response = Http::timeout(3)->withHeaders(['X-Vira-Bridge' => $secret, 'X-Vira-Lease' => $lease])
                ->get('http://127.0.0.1:8017/internal/original-shop-session');

            return $response->successful() ? $response->json() : null;
        } catch (\Throwable $error) {
            return null;
        }
    }

    public function handle($request, Closure $next)
    {
        if ($request->is('install', 'install/*')) {
            abort(403);
        }
        if ($request->routeIs('admin.*')) {
            $identity = self::identity((string) $request->session()->get('vira_lease', ''));
            if (! $identity || ! Auth::check() || Auth::user()->username !== 'vira-staff-'.$identity['id']) {
                Auth::logout();

                return redirect()->away('http://127.0.0.1:8017/admin');
            }
            $level = $identity['owner'] ? 'creator' : 'admin';
            $request->session()->put('vira_erp_access', $identity['erp'] ?? false);
            if (Auth::user()->level !== $level) {
                Auth::user()->update(['level' => $level]);
            }
        }

        return $next($request);
    }
}
