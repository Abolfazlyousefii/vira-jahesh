<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PanelMobileShellTest extends TestCase
{
    use RefreshDatabase;

    public function test_mobile_shell_has_accessible_search_navigation_and_permission_filtered_actions(): void
    {
        $this->seed();
        $viewer = User::factory()->create();
        $viewer->givePermissionTo(['panel.access', 'customers.view']);
        $this->actingAs($viewer)->get('/panel/customers')->assertOk()
            ->assertSee('data-panel-mobile-brand', false)
            ->assertSee('aria-label="باز کردن جست‌وجو"', false)
            ->assertSee('id="vira-mobile-navigation"', false)
            ->assertDontSee('class="create-button"', false)
            ->assertDontSee('href="'.route('panel.reports').'"', false);
        config(['vira.modules.Customers.enabled' => false]);
        $this->get('/panel/customers')->assertNotFound();
    }
}
