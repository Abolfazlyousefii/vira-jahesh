<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Modules\Core\Livewire\SmsSettingsPage;
use Modules\Core\Models\SmsSetting;
use Tests\TestCase;

class SmsSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_save_encrypted_melipayamak_pattern_credentials(): void
    {
        $this->seed();
        $owner = User::factory()->create();
        $owner->assignRole('owner');

        Livewire::actingAs($owner)->test(SmsSettingsPage::class)
            ->set('provider', 'melipayamak')
            ->set('isEnabled', true)
            ->set('credentialsForm.username', 'vira-api-user')
            ->set('credentialsForm.password', 'sensitive-test-secret')
            ->set('patternCode', '123456')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('credentialsForm.password', '');

        $settings = SmsSetting::findOrFail(1);
        $this->assertTrue($settings->is_enabled);
        $this->assertSame('123456', $settings->pattern_code);
        $this->assertSame('123456', $settings->credentials['melipayamak']['pattern_code']);
        $this->assertSame('vira-api-user', $settings->credentials['melipayamak']['username']);
        $this->assertSame('sensitive-test-secret', $settings->credentials['melipayamak']['password']);

        $stored = DB::table('sms_settings')->where('id', 1)->value('credentials');
        $this->assertStringNotContainsString('sensitive-test-secret', $stored);
    }

    public function test_non_manager_cannot_open_sms_settings(): void
    {
        $this->seed();
        $operator = User::factory()->create();
        $operator->assignRole('operator');

        $this->actingAs($operator)->get('/panel/settings/sms')->assertForbidden();
    }

    public function test_settings_are_reachable_from_the_panel_navigation(): void
    {
        $this->seed();
        $owner = User::factory()->create();
        $owner->assignRole('owner');

        $this->actingAs($owner)->get('/panel')
            ->assertOk()
            ->assertSee('تنظیمات پیامکی')
            ->assertSee('/panel/settings/sms');
    }
}
