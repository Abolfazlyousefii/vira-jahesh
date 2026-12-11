<?php

namespace Tests\Feature;

use App\Actions\Fortify\ResetUserPassword;
use App\Http\Middleware\SecurityHeaders;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Modules\Core\Livewire\StaffPage;
use Modules\Core\Models\LoginOtp;
use Modules\Core\Support\CredentialStamp;
use Tests\TestCase;

class SecuritySessionHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_inactive_actor_must_not_retain_original_shop_access(): void
    {
        $this->seed();
        $actor = User::factory()->create(['is_active' => false]);
        $actor->assignRole('owner');
        $directory = storage_path('framework/testing/audit-'.bin2hex(random_bytes(8)));
        mkdir($directory.'/leases', 0700, true);
        $secret = bin2hex(random_bytes(32));
        $lease = bin2hex(random_bytes(32));
        file_put_contents($directory.'/secret', $secret);
        file_put_contents($directory.'/leases/'.$lease.'.json', json_encode(['credential_stamp' => CredentialStamp::for($actor), 'user_id' => $actor->id, 'session_id' => 'audit-isolated-session', 'created_at' => time()]));
        try {
            config(['vira.original_shop.enabled' => true, 'vira.original_shop.bridge_path' => $directory, 'session.driver' => 'database']);
            DB::table('sessions')->insert(['id' => 'audit-isolated-session', 'user_id' => $actor->id, 'payload' => '', 'last_activity' => time()]);
            $this->withHeaders(['X-Vira-Bridge' => $secret, 'X-Vira-Lease' => $lease])->get('/internal/original-shop-session')->assertForbidden();
        } finally {
            unlink($directory.'/secret');
            unlink($directory.'/leases/'.$lease.'.json');
            rmdir($directory.'/leases');
            rmdir($directory);
        }
    }

    public function test_password_change_must_reject_an_existing_authenticated_session(): void
    {
        $this->seed();
        $actor = User::factory()->create(['password' => 'Audit-old-password-123!']);
        $actor->assignRole('owner');
        config(['session.driver' => 'database']);
        $sessionId = str_repeat('b', 40);
        $guardKey = auth()->guard('web')->getName();
        DB::table('sessions')->insert(['id' => $sessionId, 'user_id' => $actor->id, 'payload' => base64_encode(json_encode([$guardKey => $actor->id, '_token' => str_repeat('c', 40)])), 'last_activity' => time()]);
        $actor->update(['password' => 'Audit-new-password-456!']);
        auth()->forgetGuards();
        $this->withCookie(config('session.cookie'), $sessionId)->get('/account')->assertRedirect('/login');
    }

    public function test_livewire_response_must_explicitly_prevent_storage(): void
    {
        $request = Request::create('/livewire/update', 'POST');
        $response = (new SecurityHeaders)->handle($request, fn () => response()->json(['components' => []]));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public function test_reset_revokes_only_target_sessions_and_pending_otps(): void
    {
        $this->seed();
        config(['session.driver' => 'database']);
        $target = User::factory()->create();
        $other = User::factory()->create();
        foreach ([$target, $other] as $user) {
            DB::table('sessions')->insert(['id' => 'session-'.$user->id, 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
            LoginOtp::create(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'phone' => '09120000000', 'code_hash' => bcrypt('654321'), 'attempts' => 0, 'expires_at' => now()->addMinutes(2)]);
        }
        app(ResetUserPassword::class)->reset($target, ['password' => 'New-safe-password-456!', 'password_confirmation' => 'New-safe-password-456!']);
        $this->assertDatabaseMissing('sessions', ['user_id' => $target->id]);
        $this->assertDatabaseHas('sessions', ['user_id' => $other->id]);
        $this->assertNotNull(LoginOtp::where('user_id', $target->id)->first()->consumed_at);
        $this->assertNull(LoginOtp::where('user_id', $other->id)->first()->consumed_at);
    }

    public function test_disabled_then_reenabled_account_does_not_restore_old_sessions(): void
    {
        config(['session.driver' => 'database']);
        $actor = User::factory()->create();
        DB::table('sessions')->insert(['id' => 'retired-session', 'user_id' => $actor->id, 'payload' => '', 'last_activity' => time()]);
        $actor->forceFill(['is_active' => false])->save();
        $actor->forceFill(['is_active' => true])->save();
        $this->assertDatabaseMissing('sessions', ['id' => 'retired-session']);
    }

    public function test_private_responses_are_not_stored_but_public_catalog_caching_is_preserved(): void
    {
        foreach (['/login', '/login/otp/verify', '/logout', '/account/password', '/admin', '/workspace', '/panel/sales', '/site-admin', '/internal/original-shop-session', '/livewire-abc/update'] as $path) {
            $request = Request::create($path);
            $response = (new SecurityHeaders)->handle($request, fn () => response('test'));
            $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'), $path);
        }
        $response = (new SecurityHeaders)->handle(Request::create('/shop'), fn () => response('public')->header('Cache-Control', 'public, max-age=60'));
        $this->assertTrue($response->headers->hasCacheControlDirective('public'));
        $this->assertFalse($response->headers->hasCacheControlDirective('no-store'));
    }

    public function test_own_password_change_renews_current_session_and_retires_other_devices(): void
    {
        $this->seed();
        config(['session.driver' => 'database']);
        $actor = User::factory()->create(['password' => 'Audit-old-password-123!']);
        $actor->assignRole('owner');
        $old = str_repeat('d', 40);
        $guard = auth()->guard('web');
        $payload = base64_encode(json_encode([$guard->getName() => $actor->id, 'password_hash_web' => $guard->hashPasswordForCookie($actor->password), '_token' => str_repeat('e', 40)]));
        foreach ([$old, str_repeat('f', 40)] as $id) {
            DB::table('sessions')->insert(['id' => $id, 'user_id' => $actor->id, 'payload' => $payload, 'last_activity' => time()]);
        }
        auth()->forgetGuards();
        $this->withCookie(config('session.cookie'), $old)->put('/account/password', ['current_password' => 'Audit-old-password-123!', 'password' => 'Audit-new-password-456!', 'password_confirmation' => 'Audit-new-password-456!'])->assertRedirect('/account');
        $renewed = session()->getId();
        $this->assertNotSame($old, $renewed);
        $this->assertDatabaseMissing('sessions', ['id' => $old]);
        $this->assertDatabaseMissing('sessions', ['id' => str_repeat('f', 40)]);
        auth()->forgetGuards();
        $this->withCookie(config('session.cookie'), $renewed)->get('/account')->assertOk();
    }

    public function test_staff_password_reset_retires_target_devices_without_logging_out_owner(): void
    {
        $this->seed();
        config(['session.driver' => 'database']);
        $owner = User::factory()->create();
        $owner->assignRole('owner');
        $target = User::factory()->create();
        $target->assignRole('operator');
        foreach ([$owner, $target] as $user) {
            DB::table('sessions')->insert(['id' => 'staff-session-'.$user->id, 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        }
        Livewire::actingAs($owner)->test(StaffPage::class)->call('edit', $target->id)
            ->set('password', 'Staff-new-password-123!')->set('password_confirmation', 'Staff-new-password-123!')->call('save')->assertHasNoErrors();
        $this->assertDatabaseMissing('sessions', ['id' => 'staff-session-'.$target->id]);
        $this->assertDatabaseHas('sessions', ['id' => 'staff-session-'.$owner->id]);
    }

    public function test_error_responses_keep_private_cache_policy_and_disabled_modules_remain_closed(): void
    {
        $this->get('/panel/sales')->assertRedirect('/login')->assertHeader('Cache-Control', 'no-store, private');
        $this->seed();
        $viewer = User::factory()->create();
        $viewer->givePermissionTo('panel.access');
        $this->actingAs($viewer)->get('/panel/sales')->assertForbidden()->assertHeader('Cache-Control', 'no-store, private');
        $viewer->assignRole('owner');
        config(['vira.modules.Sales.enabled' => false]);
        $this->get('/panel/sales')->assertNotFound()->assertHeader('Cache-Control', 'no-store, private');
    }
}
