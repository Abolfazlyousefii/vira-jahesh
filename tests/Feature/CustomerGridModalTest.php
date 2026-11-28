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
use Modules\Customers\Support\CustomerAvatar;
use Morilog\Jalali\Jalalian;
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

        foreach ([
            [$customer->id, '2026-11-27 20:29:59', 'open', 'قبل'],
            [$customer->id, '2026-11-27 20:30:00', 'open', 'شروع روز'],
            [$customer->id, '2026-11-28 20:29:59', 'done', 'پایان روز'],
            [$customer->id, '2026-11-28 20:30:00', 'open', 'بعد'],
            [$other->id, '2026-11-28 10:00:00', 'open', 'مشتری دیگر'],
        ] as [$id, $due, $status, $title]) {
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
            ->set('calendarYear', 1405)
            ->set('calendarMonth', 12)
            ->set('calendarDay', 29)
            ->call('changeMonth', 1)
            ->assertSet('calendarYear', 1406)
            ->assertSet('calendarMonth', 1)
            ->assertSet('calendarDay', 1);
    }

    public function test_directory_links_to_the_full_profile_and_shows_compact_customer_rows(): void
    {
        $this->seed();
        $owner = User::factory()->create();
        $owner->assignRole('owner');
        $customer = Customer::create(['name' => 'مشتری ردیفی', 'mobile' => '09121112233']);

        Livewire::actingAs($owner)->test(CustomersPage::class)
            ->assertSee('customer-row', false)
            ->assertSee('/panel/customers/'.$customer->id, false)
            ->assertSee('tel:09121112233', false)
            ->assertSee('customer-avatar-image', false)
            ->assertSee('مشتریان مجموعه')
            ->assertDontSee('ویرا /')
            ->assertDontSee('مشاهده پرونده')
            ->assertDontSee('customer-profile-dialog');

        $this->actingAs($owner)
            ->get('/panel/customers/'.$customer->id)
            ->assertOk()
            ->assertSee('customer-avatar-image', false);
    }

    public function test_customer_create_and_edit_use_the_same_modal_and_preserve_validation(): void
    {
        $this->seed();
        $owner = User::factory()->create();
        $owner->assignRole('owner');

        $page = Livewire::actingAs($owner)->test(CustomersPage::class)
            ->call('create')
            ->assertSet('showForm', true)
            ->assertSee('customer-form-dialog', false)
            ->set('form.name', '')
            ->set('form.mobile', '09121112234')
            ->call('save')
            ->assertHasErrors(['form.name'])
            ->assertSet('showForm', true);

        $page->set('form.name', 'مشتری تازه')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('showForm', false);

        $customer = Customer::where('mobile', '09121112234')->firstOrFail();

        $page->call('edit', $customer->id)
            ->assertSet('showForm', true)
            ->assertSet('form.name', 'مشتری تازه')
            ->set('form.name', 'مشتری ویرایش‌شده')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('showForm', false);

        $this->assertDatabaseHas('customers', [
            'id' => $customer->id,
            'name' => 'مشتری ویرایش‌شده',
            'mobile' => '09121112234',
        ]);
    }

    public function test_customer_row_can_create_a_follow_up_that_appears_in_the_crm_module(): void
    {
        $this->seed();
        $owner = User::factory()->create();
        $owner->assignRole('owner');
        $customer = Customer::create(['name' => 'مشتری پیگیری', 'mobile' => '09121112235']);
        $dueDate = Jalalian::fromCarbon(now('Asia/Tehran'))->format('Y/m/d');

        Livewire::actingAs($owner)->test(CustomersPage::class)
            ->call('createFollowUp', $customer->id)
            ->assertSet('showFollowUpForm', true)
            ->assertSet('followUpCustomerId', $customer->id)
            ->set('followUpForm.title', 'تماس برای اعلام قیمت')
            ->set('followUpForm.due_date', $dueDate)
            ->set('followUpForm.note', 'پیگیری ثبت‌شده از آرشیو مشتریان')
            ->call('saveFollowUp')
            ->assertHasNoErrors()
            ->assertSet('showFollowUpForm', false);

        $this->assertDatabaseHas('follow_ups', [
            'customer_id' => $customer->id,
            'title' => 'تماس برای اعلام قیمت',
            'note' => 'پیگیری ثبت‌شده از آرشیو مشتریان',
            'status' => 'open',
        ]);

        $this->assertSame(
            'تماس برای اعلام قیمت',
            app(CustomerFollowUps::class)->paginate($customer->id, 'open')->first()->title
        );
    }

    public function test_quick_follow_up_requires_crm_manage_permission(): void
    {
        $this->seed();
        $viewer = User::factory()->create();
        $viewer->givePermissionTo(['panel.access', 'customers.view', 'crm.view']);
        $customer = Customer::create(['name' => 'مشتری محدود', 'mobile' => '09121112236']);

        Livewire::actingAs($viewer)->test(CustomersPage::class)
            ->call('createFollowUp', $customer->id)
            ->assertForbidden();
    }

    public function test_customer_avatars_are_deterministic_and_do_not_embed_customer_names(): void
    {
        $customer = Customer::create(['name' => 'نام محرمانه مشتری', 'mobile' => '09121112237']);
        $another = Customer::create(['name' => 'مشتری دوم', 'mobile' => '09121112238']);
        $avatars = app(CustomerAvatar::class);

        $first = $avatars->dataUri($customer);
        $same = $avatars->dataUri($customer->fresh());
        $different = $avatars->dataUri($another);

        $this->assertSame($first, $same);
        $this->assertNotSame($first, $different);
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $first);

        $svg = base64_decode(substr($first, strpos($first, ',') + 1), true);
        $this->assertIsString($svg);
        $this->assertStringContainsString('<svg', $svg);
        $this->assertStringNotContainsString($customer->name, $svg);
    }

    public function test_optional_tabs_and_calendar_are_permission_and_module_guarded(): void
    {
        $this->seed();
        $viewer = User::factory()->create();
        $viewer->givePermissionTo(['panel.access', 'customers.view']);
        $customer = Customer::create(['name' => 'مشتری محدود', 'mobile' => '09121112239']);

        Livewire::actingAs($viewer)->test(CustomerProfileModal::class, ['customerId' => $customer->id])
            ->assertSee('مشتری محدود')
            ->assertDontSee('تقویم پیگیری')
            ->call('setTab', 'followups')
            ->assertForbidden();

        $viewer->givePermissionTo('crm.view');
        config(['vira.modules.Crm.enabled' => false]);

        Livewire::actingAs($viewer)->test(CustomerProfileModal::class, ['customerId' => $customer->id])
            ->assertDontSee('تقویم پیگیری')
            ->call('changeMonth', 1)
            ->assertNotFound();
    }
}
