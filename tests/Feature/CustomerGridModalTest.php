<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Crm\Actions\CustomerFollowUps;
use Modules\Crm\Models\FollowUp;
use Modules\Customers\Livewire\CustomerProfileModal;
use Modules\Customers\Livewire\CustomersPage;
use Modules\Customers\Models\Customer;
use Tests\TestCase;

class CustomerGridModalTest extends TestCase
{
    use RefreshDatabase;

    public function test_calendar_uses_tehran_day_boundaries_filters_and_customer_scope(): void
    {
        $this->seed();
        $owner = User::factory()->create();
        $owner->assignRole('owner');
        $this->actingAs($owner);
        $customer = Customer::create(['name' => 'تقویم الف', 'mobile' => '09121112231']);
        $other = Customer::create(['name' => 'تقویم ب', 'mobile' => '09121112232']);
        foreach ([[$customer->id, '2026-11-27 20:29:59', 'open', 'قبل'], [$customer->id, '2026-11-27 20:30:00', 'open', 'شروع روز'], [$customer->id, '2026-11-28 20:29:59', 'done', 'پایان روز'], [$customer->id, '2026-11-28 20:30:00', 'open', 'بعد'], [$other->id, '2026-11-28 10:00:00', 'open', 'مشتری دیگر']] as [$id, $due, $status, $title]) {
            FollowUp::create(['customer_id' => $id, 'user_id' => $owner->id, 'due_at' => $due, 'status' => $status, 'title' => $title]);
        }
        $action = app(CustomerFollowUps::class);
        $calendar = $action->calendar($customer->id, 1405, 9, 7, 'all');
        $this->assertSame(30, $calendar['days']);
        $this->assertEquals(2, $calendar['counts']['day_7']);
        $this->assertSame(['شروع روز', 'پایان روز'], $calendar['items']->pluck('title')->all());
        $this->assertSame(['شروع روز'], $action->calendar($customer->id, 1405, 9, 7, 'open')['items']->pluck('title')->all());
        $this->assertSame(29, $action->calendar($customer->id, 1405, 12, 31, 'all')['day']);
        Livewire::test(CustomerProfileModal::class, ['customerId' => $customer->id])
            ->set('calendarYear', 1405)->set('calendarMonth', 12)->set('calendarDay', 29)
            ->call('changeMonth', 1)->assertSet('calendarYear', 1406)->assertSet('calendarMonth', 1)->assertSet('calendarDay', 1);
    }

    public function test_directory_opens_only_existing_customers_in_a_modal(): void
    {
        $this->seed();
        $owner = User::factory()->create();
        $owner->assignRole('owner');
        $customer = Customer::create(['name' => 'مشتری گرید', 'mobile' => '09121112233']);
        Livewire::actingAs($owner)->test(CustomersPage::class)->assertSee('customer-card-grid')
            ->call('openProfile', $customer->id)->assertSet('profileCustomerId', $customer->id)
            ->call('closeProfile')->assertSet('profileCustomerId', null);
        Livewire::actingAs($owner)->test(CustomersPage::class)->call('openProfile', 999999)->assertNotFound();
    }

    public function test_optional_tabs_and_calendar_are_permission_and_module_guarded(): void
    {
        $this->seed();
        $viewer = User::factory()->create();
        $viewer->givePermissionTo(['panel.access', 'customers.view']);
        $customer = Customer::create(['name' => 'مشتری محدود', 'mobile' => '09121112234']);
        Livewire::actingAs($viewer)->test(CustomerProfileModal::class, ['customerId' => $customer->id])
            ->assertSee('مشتری محدود')->assertDontSee('تقویم پیگیری')->call('setTab', 'followups')->assertForbidden();
        $viewer->givePermissionTo('crm.view');
        config(['vira.modules.Crm.enabled' => false]);
        Livewire::actingAs($viewer)->test(CustomerProfileModal::class, ['customerId' => $customer->id])
            ->assertDontSee('تقویم پیگیری')->call('changeMonth', 1)->assertNotFound();
    }
}
