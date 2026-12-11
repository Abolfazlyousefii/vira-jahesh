<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Fortify;
use Modules\Core\Models\LoginOtp;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class TwoFactorSecurityTest extends TestCase
{
    use RefreshDatabase;

    private function owner(bool $enabled = false): User
    {
        $this->seed();
        $user = User::factory()->create(['phone' => '09123456789', 'password' => 'test-only-password']);
        $user->assignRole('owner');
        if ($enabled) {
            app(EnableTwoFactorAuthentication::class)($user);
            $user->forceFill(['two_factor_confirmed_at' => now()])->save();
        }

        return $user;
    }

    private function code(User $user): string
    {
        return (new Google2FA)->getCurrentOtp(Fortify::currentEncrypter()->decrypt($user->fresh()->two_factor_secret));
    }

    public function test_enrollment_requires_management_core_and_current_password(): void
    {
        $user = $this->owner();
        $this->get('/account/security')->assertRedirect('/login');
        $this->actingAs($user)->post('/account/security/enable', ['current_password' => 'wrong'])->assertRedirect('/account/security')->assertSessionHasErrors('current_password');
        $this->assertNull($user->fresh()->two_factor_secret);
        config(['vira.modules.Core.enabled' => false]);
        $this->post('/account/security/enable', ['current_password' => 'test-only-password'])->assertNotFound();
    }

    public function test_setup_is_encrypted_hidden_and_not_active_until_confirmed(): void
    {
        $user = $this->owner();
        $this->actingAs($user)->post('/account/security/enable', ['current_password' => 'test-only-password'])->assertOk()->assertSee('تأیید اتصال');
        $user->refresh();
        $this->assertNull($user->two_factor_confirmed_at);
        $this->assertArrayNotHasKey('two_factor_secret', $user->toArray());
        $this->assertNotSame(Fortify::currentEncrypter()->decrypt($user->two_factor_secret), $user->two_factor_secret);
        $this->post('/account/security/confirm', ['current_password' => 'test-only-password', 'code' => $this->code($user)])
            ->assertOk()->assertSee('کدهای بازیابی');
        $this->assertNotNull($user->fresh()->two_factor_confirmed_at);
        $secret = Fortify::currentEncrypter()->decrypt($user->fresh()->two_factor_secret);
        $this->get('/account/security')->assertOk()->assertDontSee($secret);
    }

    public function test_password_login_stays_guest_until_second_factor_is_valid(): void
    {
        $user = $this->owner(true);
        $this->post('/login', ['email' => $user->phone, 'password' => 'test-only-password'])->assertRedirect('/two-factor-challenge');
        $this->assertGuest();
        $this->get('/panel')->assertRedirect('/login');
        $this->post('/two-factor-challenge', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->post('/two-factor-challenge', ['code' => $this->code($user)])->assertRedirect('/panel');
        $this->assertAuthenticatedAs($user);
    }

    public function test_sms_login_cannot_bypass_enabled_second_factor(): void
    {
        $user = $this->owner(true);
        $otp = LoginOtp::create(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'phone' => $user->phone, 'code_hash' => Hash::make('123456'), 'expires_at' => now()->addMinutes(2), 'attempts' => 0]);
        $this->withSession(['auth.otp.challenge_id' => $otp->id, 'auth.otp.phone' => $user->phone])
            ->post('/login/otp/verify', ['code' => '123456'])->assertRedirect('/two-factor-challenge');
        $this->assertGuest();
        $this->assertNotNull($otp->fresh()->consumed_at);
    }

    public function test_disabled_user_or_changed_credentials_cancel_pending_login(): void
    {
        $user = $this->owner(true);
        $this->post('/login', ['email' => $user->email, 'password' => 'test-only-password']);
        $user->forceFill(['password' => 'replacement-test-password'])->save();
        $this->post('/two-factor-challenge', ['code' => $this->code($user)])->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_recovery_code_is_single_use(): void
    {
        $user = $this->owner(true);
        $recovery = $user->recoveryCodes()[0];
        $this->post('/login', ['email' => $user->email, 'password' => 'test-only-password']);
        $this->post('/two-factor-challenge', ['recovery_code' => $recovery])->assertRedirect('/workspace');
        $this->assertAuthenticatedAs($user);
        $this->post('/logout');
        Auth::forgetGuards();
        $this->post('/login', ['email' => $user->email, 'password' => 'test-only-password']);
        $this->post('/two-factor-challenge', ['recovery_code' => $recovery])->assertSessionHasErrors('recovery_code');
        $this->assertGuest();
    }

    public function test_disable_requires_both_password_and_fresh_second_factor_and_native_routes_are_closed(): void
    {
        $user = $this->owner(true);
        $this->actingAs($user)->post('/account/security/disable', ['current_password' => 'test-only-password', 'code' => '000000'])->assertRedirect('/account/security')->assertSessionHasErrors('code');
        $this->assertNotNull($user->fresh()->two_factor_confirmed_at);
        $this->delete('/user/two-factor-authentication')->assertNotFound();
        $this->get('/user/two-factor-recovery-codes')->assertNotFound();
        $this->post('/account/security/disable', ['current_password' => 'test-only-password', 'code' => $this->code($user)])->assertRedirect('/account/security');
        $this->assertNull($user->fresh()->two_factor_secret);
    }

    public function test_pending_challenge_expires_and_is_rate_limited(): void
    {
        $user = $this->owner(true);
        $this->post('/login', ['email' => $user->email, 'password' => 'test-only-password']);
        for ($i = 0; $i < 5; $i++) {
            $this->post('/two-factor-challenge', ['code' => '000000']);
        }
        $this->post('/two-factor-challenge', ['code' => '000000'])->assertStatus(429);
        $this->travel(6)->minutes();
        $this->post('/two-factor-challenge', ['code' => $this->code($user)])->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_non_management_user_is_denied_and_website_only_user_can_enroll(): void
    {
        $this->seed();
        $user = User::factory()->create(['password' => 'test-only-password']);
        $this->actingAs($user)->get('/account/security')->assertForbidden();
        $this->post('/account/security/enable', ['current_password' => 'test-only-password'])->assertForbidden();
        $user->givePermissionTo('website.access');
        $this->get('/account/security')->assertOk()->assertHeader('Referrer-Policy', 'no-referrer');
        $this->post('/account/security/enable', ['current_password' => 'test-only-password'])->assertOk();
        $this->get('/panel')->assertForbidden();
    }

    public function test_disabling_the_account_invalidates_pending_challenge(): void
    {
        $user = $this->owner(true);
        $this->post('/login', ['email' => $user->email, 'password' => 'test-only-password']);
        $user->forceFill(['is_active' => false])->save();
        $this->post('/two-factor-challenge', ['recovery_code' => $user->recoveryCodes()[0]])->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_regenerating_codes_revokes_sessions_and_remember_tokens_without_showing_codes_on_get(): void
    {
        $user = $this->owner(true);
        $old = $user->recoveryCodes();
        $remember = $user->remember_token;
        config(['session.driver' => 'database']);
        DB::table('sessions')->insert(['id' => 'old-mfa-session', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        $this->actingAs($user)->post('/account/security/recovery', ['current_password' => 'test-only-password', 'code' => $this->code($user)])
            ->assertOk()->assertSee('کدهای بازیابی');
        $user->refresh();
        $this->assertNotSame($remember, $user->remember_token);
        $this->assertEmpty(array_intersect($old, $user->recoveryCodes()));
        $this->assertDatabaseMissing('sessions', ['id' => 'old-mfa-session']);
        $this->get('/account/security')->assertDontSee($user->recoveryCodes()[0]);
    }

    public function test_used_authenticator_code_cannot_be_replayed_and_errors_do_not_flash_codes(): void
    {
        $user = $this->owner(true);
        $code = $this->code($user);
        $this->post('/login', ['email' => $user->email, 'password' => 'test-only-password']);
        $this->post('/two-factor-challenge', ['code' => $code])->assertRedirect('/workspace');
        $this->post('/logout');
        Auth::forgetGuards();
        $this->post('/login', ['email' => $user->email, 'password' => 'test-only-password']);
        $this->post('/two-factor-challenge', ['code' => $code])->assertSessionHasErrors('code');
        $this->assertGuest();
        $this->assertNull(session('_old_input.code'));
        $this->post('/two-factor-challenge', ['code' => ['invalid']])->assertSessionHasErrors('code');
        $this->assertNull(session('_old_input.code'));
    }
}
