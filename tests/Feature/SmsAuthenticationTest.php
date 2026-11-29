<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Modules\Core\Models\LoginOtp;
use Modules\Core\Models\SmsSetting;
use Modules\Core\Services\SmsGatewayManager;
use Tests\TestCase;

class SmsAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    private function smsSettings(bool $enabled = true): SmsSetting
    {
        return SmsSetting::create([
            'id' => 1,
            'provider' => 'melipayamak',
            'is_enabled' => $enabled,
            'pattern_code' => '98765',
            'credentials' => [
                'melipayamak' => [
                    'username' => 'test-user',
                    'password' => 'test-api-secret',
                ],
            ],
        ]);
    }

    public function test_otp_is_sent_through_the_configured_pattern_and_logs_in_once(): void
    {
        $this->smsSettings();
        $user = User::factory()->create([
            'email' => '09121234567@vira.local',
            'phone' => '09121234567',
            'password' => 'Password-for-test-123!',
        ]);
        $code = null;

        Http::fake([
            'https://rest.payamak-panel.com/api/SendSMS/BaseServiceNumber' => function (HttpRequest $request) use (&$code) {
                $data = $request->data();
                $code = (string) ($data['text'] ?? '');

                return Http::response(['Value' => '1234567890123456'], 200);
            },
        ]);

        $this->from('/login')->post('/login/otp/request', ['phone' => '۰۹۱۲۱۲۳۴۵۶۷'])
            ->assertRedirect('/login')
            ->assertSessionHas('otp_sent');

        $this->assertNotNull($code);
        $this->assertSame(6, strlen($code));
        $challenge = LoginOtp::firstOrFail();
        $this->assertSame($user->id, $challenge->user_id);
        $this->assertTrue(Hash::check($code, $challenge->code_hash));
        $this->assertNotSame($code, $challenge->code_hash);

        Http::assertSent(function (HttpRequest $request) use ($code): bool {
            return $request->url() === 'https://rest.payamak-panel.com/api/SendSMS/BaseServiceNumber'
                && $request['username'] === 'test-user'
                && $request['bodyId'] === '98765'
                && $request['to'] === '09121234567'
                && $request['text'] === $code;
        });

        $this->post('/login/otp/verify', ['code' => $code])
            ->assertRedirect('/admin');

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($challenge->fresh()->consumed_at);

        $this->post('/logout');
        $this->post('/login/otp/verify', ['code' => $code])
            ->assertSessionHasErrors('code');
    }

    public function test_melipayamak_numeric_error_codes_are_not_treated_as_successful_receipts(): void
    {
        $settings = $this->smsSettings();

        Http::fake([
            'https://rest.payamak-panel.com/api/SendSMS/BaseServiceNumber' => Http::response(['Value' => 2], 200),
        ]);

        try {
            app(SmsGatewayManager::class)->sendOtp($settings, '09121234567', '123456');
            $this->fail('A positive provider error code must not be accepted as a message receipt.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('The SMS provider rejected the pattern message.', $exception->getMessage());
        }
    }

    public function test_melipayamak_short_numeric_values_are_not_treated_as_message_receipts(): void
    {
        $settings = $this->smsSettings();

        Http::fake([
            'https://rest.payamak-panel.com/api/SendSMS/BaseServiceNumber' => Http::response(['Value' => 123456], 200),
        ]);

        try {
            app(SmsGatewayManager::class)->sendOtp($settings, '09121234567', '123456');
            $this->fail('A short numeric value must not be accepted as a message receipt.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('The SMS provider rejected the pattern message.', $exception->getMessage());
        }
    }

    public function test_unknown_phone_gets_the_same_response_without_sending_a_message(): void
    {
        $this->smsSettings();
        Http::fake();

        $this->from('/login')->post('/login/otp/request', ['phone' => '09129999999'])
            ->assertRedirect('/login')
            ->assertSessionHas('otp_sent');

        $this->assertDatabaseHas('login_otps', [
            'phone' => '09129999999',
            'user_id' => null,
        ]);
        Http::assertNothingSent();
    }

    public function test_gateway_failure_keeps_the_same_generic_response_for_a_known_number(): void
    {
        $this->smsSettings();
        User::factory()->create([
            'email' => '09121234567@vira.local',
            'phone' => '09121234567',
        ]);

        Http::fake([
            'https://rest.payamak-panel.com/api/SendSMS/BaseServiceNumber' => Http::response(['Value' => -110], 200),
        ]);

        $this->from('/login')->post('/login/otp/request', ['phone' => '09121234567'])
            ->assertRedirect('/login')
            ->assertSessionHas('otp_sent')
            ->assertSessionHas('otp_status', 'اگر حساب فعالی با این شماره وجود داشته باشد، کد ورود ارسال می‌شود.')
            ->assertSessionHasNoErrors('phone');

        $this->assertDatabaseHas('login_otps', [
            'phone' => '09121234567',
        ]);
    }

    public function test_sms_login_is_unavailable_until_a_gateway_is_enabled(): void
    {
        $this->smsSettings(false);

        $this->from('/login')->post('/login/otp/request', ['phone' => '09121234567'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('phone');

        $this->assertDatabaseCount('login_otps', 0);
    }

    public function test_wrong_otp_is_consumed_after_five_attempts(): void
    {
        $this->smsSettings();
        $challenge = LoginOtp::create([
            'id' => (string) Str::uuid(),
            'phone' => '09121234567',
            'user_id' => null,
            'code_hash' => Hash::make('123456'),
            'attempts' => 0,
            'expires_at' => now()->addMinutes(2),
        ]);

        $this->withSession(['auth.otp.challenge_id' => $challenge->id]);
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->post('/login/otp/verify', ['code' => '000000'])
                ->assertSessionHasErrors('code');
        }

        $this->assertSame(5, $challenge->fresh()->attempts);
        $this->assertNotNull($challenge->fresh()->consumed_at);
        $this->assertGuest();
    }

    public function test_expired_or_incorrect_otp_cannot_authenticate(): void
    {
        $this->smsSettings();
        $challenge = LoginOtp::create([
            'id' => (string) Str::uuid(),
            'phone' => '09121234567',
            'user_id' => null,
            'code_hash' => Hash::make('123456'),
            'attempts' => 0,
            'expires_at' => now()->subMinute(),
        ]);

        $this->withSession(['auth.otp.challenge_id' => $challenge->id])
            ->post('/login/otp/verify', ['code' => '123456'])
            ->assertSessionHasErrors('code');

        $this->assertGuest();
        $this->assertNotNull($challenge->fresh()->consumed_at);
    }
}
