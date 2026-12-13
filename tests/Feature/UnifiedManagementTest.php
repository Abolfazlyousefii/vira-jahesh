<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class UnifiedManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_erp_is_the_only_entry_for_guests_and_operators(): void
    {
        foreach (['/', '/admin', '/workspace'] as $entry) {
            $this->get($entry)->assertRedirect('/login');
        }

        $this->seed();
        $owner = User::factory()->create();
        $owner->assignRole('owner');
        $this->actingAs($owner);

        foreach (['/', '/admin', '/workspace'] as $entry) {
            $this->get($entry)->assertRedirect('/panel');
        }

        $this->get('/panel')->assertOk()
            ->assertSee('data-vira-shell="management"', false)
            ->assertDontSee('مدیریت سایت')
            ->assertDontSee('تغییر محیط');
        $this->get('/panel/modules')->assertOk()->assertDontSee('سایت فروشگاهی')->assertDontSee('مدیریت سایت');
    }

    public function test_retired_urls_are_gone_even_for_owner(): void
    {
        $urls = ['/shop', '/shop/1', '/shop-preview', '/vira', '/site-admin',
            '/site-admin/settings', '/site-admin/homepage', '/panel/storefront', '/internal/original-shop-session'];

        foreach ($urls as $url) {
            $this->get($url)->assertNotFound();
        }

        $this->seed();
        $owner = User::factory()->create();
        $owner->assignRole('owner');
        $this->actingAs($owner);

        foreach ($urls as $url) {
            $this->get($url)->assertNotFound();
        }
    }

    public function test_legacy_website_accounts_do_not_gain_erp_access(): void
    {
        $this->seed();
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate('website_operator', 'web'));
        $user->givePermissionTo('catalog.view');

        $this->actingAs($user);
        foreach (['/', '/admin', '/workspace', '/panel', '/panel/catalog', '/account', '/account/security'] as $entry) {
            $this->get($entry)->assertForbidden();
        }
    }

    public function test_disabling_core_blocks_erp_entries(): void
    {
        $this->seed();
        $owner = User::factory()->create();
        $owner->assignRole('owner');
        config(['vira.modules.Core.enabled' => false]);

        $this->actingAs($owner);
        foreach (['/', '/admin', '/workspace', '/panel'] as $entry) {
            $this->get($entry)->assertNotFound();
        }
    }
}
