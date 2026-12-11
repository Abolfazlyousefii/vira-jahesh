<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Core\Support\CredentialStamp;
use Tests\TestCase;

class OriginalShopEntryTest extends TestCase
{
    use RefreshDatabase;

    public function test_original_entry_is_gated_and_replaces_the_rewritten_settings(): void
    {
        config(['vira.original_shop.enabled' => true]);
        $this->get('/site-admin/settings')->assertRedirect('/login');
        $this->seed();
        $viewer = User::factory()->create();
        $viewer->assignRole('website_operator');
        $this->actingAs($viewer)->get('/site-admin/settings')->assertForbidden();
        $owner = User::factory()->create();
        $owner->assignRole('owner');
        $response = $this->actingAs($owner)->get('/site-admin/settings');
        $response->assertRedirect();
        $this->assertStringStartsWith('http://127.0.0.1:8029/_vira/enter?ticket=', $response->headers->get('Location'));
        $url = parse_url($response->headers->get('Location'));
        parse_str($url['query'], $query);
        $ticket = storage_path('app/private/original-shop-bridge/tickets/'.$query['ticket'].'.json');
        $this->assertFileExists($ticket);
        unlink($ticket);
        config(['vira.modules.WebsiteAdmin.enabled' => false]);
        $this->get('/site-admin/settings')->assertNotFound();
    }

    public function test_internal_session_verification_rejects_unauthenticated_calls(): void
    {
        $this->get('/internal/original-shop-session')->assertNotFound();
        config(['vira.original_shop.enabled' => true]);
        $this->get('/internal/original-shop-session')->assertForbidden();
    }

    public function test_original_session_requires_live_vira_session_and_current_permissions(): void
    {
        $this->seed();
        $owner = User::factory()->create();
        $owner->assignRole('owner');
        $directory = storage_path('framework/testing/bridge-'.bin2hex(random_bytes(8)));
        mkdir($directory.'/leases', 0700, true);
        $secret = bin2hex(random_bytes(32));
        $lease = bin2hex(random_bytes(32));
        file_put_contents($directory.'/secret', $secret);
        file_put_contents($directory.'/leases/'.$lease.'.json', json_encode(['credential_stamp' => CredentialStamp::for($owner), 'user_id' => $owner->id, 'session_id' => 'isolated-test-session', 'created_at' => time()]));
        try {
            config(['vira.original_shop.enabled' => true, 'vira.original_shop.bridge_path' => $directory, 'session.driver' => 'database']);
            DB::table('sessions')->insert(['id' => 'isolated-test-session', 'user_id' => $owner->id, 'payload' => '', 'last_activity' => time()]);
            $this->withHeaders(['X-Vira-Bridge' => $secret, 'X-Vira-Lease' => $lease])->get('/internal/original-shop-session')->assertOk()->assertJson(['id' => $owner->id, 'owner' => true]);
            $owner->update(['password' => 'Rotated-bridge-test-password-123!']);
            // Even a concurrent stale request restoring the old session cannot revive its grant.
            DB::table('sessions')->insert(['id' => 'isolated-test-session', 'user_id' => $owner->id, 'payload' => '', 'last_activity' => time()]);
            $this->get('/internal/original-shop-session')->assertForbidden();
            file_put_contents($directory.'/leases/'.$lease.'.json', json_encode(['credential_stamp' => CredentialStamp::for($owner), 'user_id' => $owner->id, 'session_id' => 'isolated-test-session', 'created_at' => time()]));
            $this->get('/internal/original-shop-session')->assertOk();
            config(['vira.modules.Storefront.enabled' => false]);
            $this->get('/internal/original-shop-session')->assertForbidden();
            config(['vira.modules.Storefront.enabled' => true]);
            DB::table('sessions')->where('id', 'isolated-test-session')->delete();
            $this->get('/internal/original-shop-session')->assertForbidden();
        } finally {
            unlink($directory.'/secret');
            unlink($directory.'/leases/'.$lease.'.json');
            rmdir($directory.'/leases');
            rmdir($directory);
        }
    }
}
