<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UnifiedManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_is_the_shared_authenticated_entry(): void
    {
        $this->get('/admin')->assertRedirect('/login');
        $this->seed();
        $user = User::factory()->create();
        $user->assignRole('owner');
        $this->actingAs($user)->get('/admin')->assertOk()
            ->assertSee('نرم‌افزار داخلی')->assertSee('مدیریت سایت')
            ->assertDontSee('YOUR WORKSPACE');
        $this->get('/site-admin')->assertRedirect('/site-admin/settings');
        $this->get('/site-admin/settings')->assertOk()->assertDontSee('صفحه معرفی نرم‌افزار');
    }

    public function test_owner_chooses_separate_website_and_software_dashboards(): void
    {
        $this->seed();
        $user = User::factory()->create();
        $user->assignRole('owner');
        $this->actingAs($user)->get('/workspace')->assertOk()->assertSee('مدیریت سایت')->assertSee('نرم‌افزار داخلی');
        $this->get('/panel')->assertOk()->assertSee('data-vira-shell="management"', false);
        $this->get('/site-admin')->assertRedirect('/site-admin/settings');
        $this->get('/site-admin/settings')->assertOk()->assertSee('data-vira-shell="website"', false)->assertDontSee('data-vira-shell="management"', false);
        $this->get('/site-admin/homepage')->assertOk()->assertSee('data-vira-shell="website"', false);
    }

    public function test_website_staff_have_no_erp_navigation_or_access(): void
    {
        $this->seed();
        $user = User::factory()->create();
        $user->assignRole('website_operator');
        $user->givePermissionTo('catalog.view');
        $this->actingAs($user)->get('/workspace')->assertRedirect('/site-admin');
        $this->get('/site-admin')->assertOk()->assertSee('data-vira-shell="website"', false)
            ->assertDontSee('href="'.route('panel.dashboard').'"', false)
            ->assertDontSee('href="'.route('panel.catalog').'"', false)
            ->assertDontSee('href="'.route('website.settings').'"', false);
        $this->get('/panel')->assertForbidden();
        $this->get('/site-admin/settings')->assertForbidden();
    }

    public function test_disabled_website_module_blocks_direct_routes(): void
    {
        $this->seed();
        $user = User::factory()->create();
        $user->assignRole('owner');
        config(['vira.modules.WebsiteAdmin.enabled' => false]);
        $this->actingAs($user)->get('/panel')->assertOk()->assertDontSee('href="'.route('website.dashboard').'"', false);
        $this->get('/site-admin')->assertNotFound();
        $this->get('/site-admin/settings')->assertNotFound();
    }
}
