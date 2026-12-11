<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Customers\Livewire\CustomersPage;
use Tests\TestCase;

class CommercePresentationPhaseFourTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): User
    {
        $this->seed();
        $owner = User::factory()->create();
        $owner->assignRole('owner');
        $this->actingAs($owner);

        return $owner;
    }

    public function test_five_commerce_pages_share_scoped_heading_loading_and_keyboard_contract(): void
    {
        $this->owner();
        foreach (['/panel/customers', '/panel/customers/transfers', '/panel/crm', '/panel/sales', '/panel/reports'] as $path) {
            $this->get($path)->assertOk()->assertSee('commerce-surface', false)
                ->assertSee('data-commerce-heading', false)->assertSee('data-commerce-loading', false);
        }
        $this->get('/panel/customers')->assertSee('<dialog', false)->assertSee('aria-labelledby="customer-filter-title"', false)
            ->assertSee('data-commerce-dialog', false)->assertDontSee('class="customer-filter-mobile-backdrop"', false);
        $this->get('/panel/reports')->assertSee('دریافت‌ها و تسویه')->assertSee('تیم و فروشندگان')
            ->assertSee('data-commerce-unavailable', false);
    }

    public function test_shared_shell_never_exposes_unavailable_modules_or_management_actions(): void
    {
        $this->owner();
        $viewer = User::factory()->create();
        $viewer->givePermissionTo(['panel.access', 'customers.view', 'sales.view', 'crm.view']);
        $this->actingAs($viewer);
        $this->get('/panel/customers')->assertOk()->assertDontSee('id="customer-create-trigger"', false);
        $this->get('/panel/crm')->assertOk()->assertDontSee('wire:click="create"', false);
        $this->get('/panel/sales')->assertOk()->assertDontSee('صدور فاکتور جدید');
        $this->get('/panel/sales/create')->assertForbidden();
        config(['vira.modules.Crm.enabled' => false]);
        $this->get('/panel/crm')->assertNotFound();
        $this->get('/panel/customers')->assertOk()->assertDontSee('wire:model.live="followUpFilter"', false);
        config(['vira.modules.Sales.enabled' => false]);
        $this->get('/panel/reports')->assertNotFound();
        $this->get('/panel/sales')->assertNotFound();
        $this->get('/panel/customers')->assertOk()->assertDontSee('wire:model.live="purchaseFilter"', false);
    }

    public function test_customer_validation_preserves_input_and_marks_the_field_inside_the_dialog(): void
    {
        $this->owner();
        Livewire::test(CustomersPage::class)->call('create')->set('form.name', 'بررسی فرم')->set('form.mobile', '12')
            ->call('save')->assertHasErrors('form.mobile')->assertSet('form.name', 'بررسی فرم')->assertSet('showForm', true)
            ->assertSee('aria-invalid="true"', false)->assertSee('id="customer-mobile-error"', false);
        $this->assertDatabaseCount('customers', 0);
    }
}
