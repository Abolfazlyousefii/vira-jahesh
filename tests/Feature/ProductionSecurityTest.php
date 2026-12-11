<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\ProductionSecurityProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ProductionSecurityTest extends TestCase
{
    use RefreshDatabase;

    private function production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        config(['app.url' => 'https://vira.example.com', 'security.trusted_proxies' => [], 'session.driver' => 'database']);
        app(ProductionSecurityProfile::class)->apply();
    }

    public function test_production_profile_enforces_safe_session_and_debug_without_replacing_keys(): void
    {
        $this->production();
        $key = config('app.key');
        config(['app.debug' => true, 'session.secure' => false, 'session.encrypt' => false, 'session.http_only' => false, 'session.domain' => '.example.com']);
        app(ProductionSecurityProfile::class)->apply();
        $this->assertFalse(config('app.debug'));
        $this->assertTrue(config('session.secure'));
        $this->assertTrue(config('session.encrypt'));
        $this->assertTrue(config('session.http_only'));
        $this->assertNull(config('session.domain'));
        $this->assertSame($key, config('app.key'));
    }

    public function test_local_http_login_keeps_working_without_hsts_or_forced_secure_cookies(): void
    {
        config(['session.secure' => false]);
        app(ProductionSecurityProfile::class)->apply();
        $this->get('http://localhost/login')->assertOk()->assertHeaderMissing('Strict-Transport-Security');
        $this->assertFalse(config('session.secure'));
    }

    public function test_http_redirect_uses_configured_host_and_writes_over_http_are_rejected(): void
    {
        $this->production();
        $this->get('http://vira.example.com/login?next=1')->assertRedirect('https://vira.example.com/login?next=1')->assertStatus(308);
        $this->post('http://vira.example.com/login', ['email' => 'test@example.test', 'password' => 'unused'])->assertForbidden();
        $this->get('https://attacker.example/login')->assertStatus(400);
    }

    public function test_secure_login_has_hsts_and_compatible_csp_and_production_errors_hide_details(): void
    {
        $this->production();
        config(['app.debug' => false]);
        $response = $this->get('https://vira.example.com/login')->assertOk()
            ->assertHeader('Strict-Transport-Security', 'max-age=86400')
            ->assertHeader('Content-Security-Policy', "object-src 'none'; base-uri 'self'; frame-ancestors 'self'");
        $cookie = $response->getCookie(config('session.cookie'));
        $this->assertTrue($cookie->isSecure());
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('lax', $cookie->getSameSite());
        $this->assertNull($cookie->getDomain());
        $this->get('https://vira.example.com/panel/sales')->assertRedirect('https://vira.example.com/login');
    }

    public function test_untrusted_forwarded_proto_cannot_bypass_https_requirement(): void
    {
        $this->production();
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])->withHeaders(['X-Forwarded-Proto' => 'https'])
            ->post('http://vira.example.com/login')->assertForbidden();
    }

    public function test_only_configured_proxy_can_report_tls_and_forwarded_host_is_ignored(): void
    {
        $this->production();
        config(['security.trusted_proxies' => ['10.0.0.10']]);
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.10'])->withHeaders(['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'attacker.example'])
            ->get('http://vira.example.com/login')->assertOk()->assertHeader('Strict-Transport-Security', 'max-age=86400');
    }

    public function test_private_paths_are_blocked_and_original_local_shop_is_not_a_production_bridge(): void
    {
        $this->production();
        config(['vira.original_shop.enabled' => true]);
        foreach (['/.env', '/.git/config', '/database/database.sqlite', '/storage/app/private/test', '/internal/original-shop-session'] as $path) {
            $this->get('https://vira.example.com'.$path)->assertNotFound();
        }
    }

    public function test_production_rejects_invalid_canonical_url_without_reflecting_it(): void
    {
        $this->production();
        config(['app.url' => 'http://user:secret@example.com']);
        $this->get('https://vira.example.com/login')->assertStatus(503)->assertDontSee('secret');
    }

    public function test_preflight_fails_locally_and_never_prints_key_material(): void
    {
        $this->artisan('vira:security-check')->expectsOutputToContain('ENVIRONMENT')->doesntExpectOutputToContain(config('app.key'))->assertFailed();
    }

    public function test_preflight_accepts_safe_config_and_rejects_wildcard_proxy(): void
    {
        $this->production();
        config(['vira.original_shop.enabled' => false]);
        $old = public_path();
        $directory = storage_path('framework/testing/deploy-'.bin2hex(random_bytes(6)));
        mkdir($directory.'/build', 0700, true);
        file_put_contents($directory.'/build/manifest.json', '{}');
        $this->app->usePublicPath($directory);
        try {
            $this->artisan('vira:security-check')->assertSuccessful();
            config(['security.trusted_proxies' => ['*']]);
            $this->artisan('vira:security-check')->expectsOutputToContain('[FAIL] PROXIES')->assertFailed();
        } finally {
            $this->app->usePublicPath($old);
            unlink($directory.'/build/manifest.json');
            rmdir($directory.'/build');
            rmdir($directory);
        }
    }

    public function test_production_exceptions_hide_technical_details_and_keep_security_headers(): void
    {
        $this->production();
        Route::middleware('web')->get('/panel/security-exception-probe', fn () => throw new \RuntimeException('private-security-marker'));
        $this->get('https://vira.example.com/panel/security-exception-probe')->assertStatus(500)
            ->assertDontSee('private-security-marker')->assertHeader('Strict-Transport-Security', 'max-age=86400')
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_production_profile_preserves_permissions_and_disabled_module_checks(): void
    {
        $this->seed();
        $this->production();
        $user = User::factory()->create();
        $user->givePermissionTo('panel.access');
        $this->actingAs($user)->get('https://vira.example.com/panel/sales')->assertForbidden();
        $user->assignRole('owner');
        $this->get('https://vira.example.com/panel/sales')->assertOk();
        config(['vira.modules.Sales.enabled' => false]);
        $this->get('https://vira.example.com/panel/sales')->assertNotFound();
    }
}
