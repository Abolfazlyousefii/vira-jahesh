<?php

namespace Tests\Feature;

use App\Livewire\FoundationDashboard;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Modules\Core\Models\Employee;
use Modules\Crm\Livewire\FollowUpsPage;
use Modules\Crm\Models\FollowUp;
use Modules\Customers\Models\Customer;
use Morilog\Jalali\Jalalian;
use Tests\TestCase;

class CrmFollowUpsExperienceTest extends TestCase
{
    use RefreshDatabase;

    private int $mobileSequence = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function crmUser(): User
    {
        $user = User::factory()->create();
        $user->givePermissionTo(['panel.access', 'crm.view', 'crm.manage']);

        return $user;
    }

    private function customer(string $name, ?int $employeeId = null): Customer
    {
        $customer = Customer::create(['name' => $name, 'mobile' => '0912'.str_pad((string) (++$this->mobileSequence), 7, '0', STR_PAD_LEFT)]);
        if ($employeeId !== null) {
            $customer->forceFill(['assigned_employee_id' => $employeeId])->save();
        }

        return $customer;
    }

    private function followUp(User $user, Customer $customer, string $title, Carbon $dueAt): FollowUp
    {
        return FollowUp::create(['customer_id' => $customer->id, 'user_id' => $user->id, 'title' => $title, 'due_at' => $dueAt, 'status' => 'open']);
    }

    public function test_manager_can_switch_between_own_and_team_but_cannot_expand_to_all_follow_ups(): void
    {
        $managerUser = $this->crmUser();
        $manager = Employee::create(['user_id' => $managerUser->id, 'name' => 'مدیر فروش', 'position_title' => 'مدیر فروش', 'is_active' => true]);
        $sellerUser = $this->crmUser();
        $seller = Employee::create(['user_id' => $sellerUser->id, 'manager_id' => $manager->id, 'name' => 'فروشنده تیم', 'position_title' => 'فروشنده', 'is_active' => true]);
        $otherUser = $this->crmUser();
        $other = Employee::create(['user_id' => $otherUser->id, 'name' => 'فروشنده دیگر', 'position_title' => 'فروشنده', 'is_active' => true]);

        $today = Carbon::now('Asia/Tehran')->startOfDay()->utc();
        $this->followUp($managerUser, $this->customer('مشتری مدیر', $manager->id), 'پیگیری مدیر', $today);
        $this->followUp($sellerUser, $this->customer('مشتری تیم', $seller->id), 'پیگیری فروشنده تیم', $today);
        $this->followUp($otherUser, $this->customer('مشتری دیگر', $other->id), 'پیگیری فروشنده دیگر', $today);

        $page = Livewire::actingAs($managerUser)->test(FollowUpsPage::class)
            ->assertSet('scope', 'mine')->assertSee('پیگیری مدیر')->assertDontSee('پیگیری فروشنده تیم');
        $page->call('setScope', 'team')->assertSee('پیگیری مدیر')->assertSee('پیگیری فروشنده تیم')->assertDontSee('پیگیری فروشنده دیگر');
        $page->call('setScope', 'all')->assertForbidden();
    }

    public function test_seller_is_limited_to_own_follow_ups_and_cannot_force_team_scope(): void
    {
        $manager = Employee::create(['name' => 'مدیر فروش', 'position_title' => 'مدیر فروش', 'is_active' => true]);
        $sellerUser = $this->crmUser();
        $seller = Employee::create(['user_id' => $sellerUser->id, 'manager_id' => $manager->id, 'name' => 'فروشنده', 'position_title' => 'فروشنده', 'is_active' => true]);
        $otherUser = $this->crmUser();
        $today = Carbon::now('Asia/Tehran')->startOfDay()->utc();
        $this->followUp($sellerUser, $this->customer('مشتری خودم', $seller->id), 'پیگیری خودم', $today);
        $this->followUp($otherUser, $this->customer('مشتری دیگر'), 'پیگیری دیگران', $today);

        Livewire::actingAs($sellerUser)->test(FollowUpsPage::class)
            ->assertSee('پیگیری خودم')->assertDontSee('پیگیری دیگران')->set('scope', 'team')->assertForbidden();
    }

    public function test_date_cards_and_calendar_filter_follow_ups(): void
    {
        $user = $this->crmUser();
        $customer = $this->customer('مشتری تقویم');
        $today = Carbon::now('Asia/Tehran')->startOfDay()->utc();
        $this->followUp($user, $customer, 'پیگیری عقب‌افتاده', $today->copy()->subDay());
        $this->followUp($user, $customer, 'پیگیری امروز', $today);
        $this->followUp($user, $customer, 'پیگیری آینده', $today->copy()->addDays(2));

        $page = Livewire::actingAs($user)->test(FollowUpsPage::class)
            ->assertSee('عقب‌افتاده')->assertSee('پیگیری امروز')->assertSee('روزهای آینده');
        $page->call('selectBucket', 'today')->assertSee('پیگیری امروز')->assertDontSee('پیگیری عقب‌افتاده')->assertDontSee('پیگیری آینده');

        $jalaliToday = Jalalian::fromCarbon(Carbon::now('Asia/Tehran'))->format('Y/m/d');
        $page->call('clearDateSelection')->call('selectDate', $jalaliToday)->assertSee('پیگیری امروز')->assertDontSee('پیگیری آینده');
    }

    public function test_followup_form_is_presented_in_a_modal_instead_of_an_inline_panel(): void
    {
        $user = $this->crmUser();

        $page = Livewire::actingAs($user)->test(FollowUpsPage::class)
            ->assertDontSee('ثبت پیگیری جدید')
            ->call('create')
            ->assertSet('showForm', true)
            ->assertSee('ثبت پیگیری جدید')
            ->assertSee('جست‌وجوی نام، شماره موبایل یا شناسه مشتری')
            ->assertDontSee('v-form-panel');
    }

    public function test_customer_picker_searches_by_name_mobile_and_customer_identifier(): void
    {
        $user = $this->crmUser();
        $customer = $this->customer('شرکت نمونه');
        $this->customer('فروشگاه خارج از نتایج');

        $page = Livewire::actingAs($user)->test(FollowUpsPage::class)
            ->call('create')
            ->set('customerSearch', 'شرکت')
            ->assertSee('شرکت نمونه')
            ->assertDontSee('فروشگاه خارج از نتایج')
            ->set('customerSearch', $customer->mobile)
            ->assertSee('شرکت نمونه')
            ->set('customerSearch', (string) $customer->id)
            ->assertSee('شرکت نمونه')
            ->call('selectCustomer', $customer->id)
            ->assertSet('form.customer_id', (string) $customer->id)
            ->assertSee($customer->mobile);
    }

    public function test_customer_picker_respects_salesperson_customer_visibility(): void
    {
        $sellerUser = $this->crmUser();
        $seller = Employee::create([
            'user_id' => $sellerUser->id,
            'name' => 'فروشنده',
            'position_title' => 'فروشنده',
            'is_active' => true,
        ]);
        $otherSeller = Employee::create([
            'name' => 'فروشنده دیگر',
            'position_title' => 'فروشنده',
            'is_active' => true,
        ]);
        $this->customer('مشتری مجاز', $seller->id);
        $this->customer('مشتری غیرمجاز', $otherSeller->id);

        Livewire::actingAs($sellerUser)->test(FollowUpsPage::class)
            ->call('create')
            ->set('customerSearch', 'مشتری')
            ->assertSee('مشتری مجاز')
            ->assertDontSee('مشتری غیرمجاز');
    }

    public function test_selected_customer_can_be_saved_from_the_modal(): void
    {
        $user = $this->crmUser();
        $customer = $this->customer('مشتری انتخاب‌شده');
        $dueDate = Jalalian::fromCarbon(Carbon::now('Asia/Tehran'))->format('Y/m/d');

        Livewire::actingAs($user)->test(FollowUpsPage::class)
            ->call('create')
            ->set('customerSearch', $customer->name)
            ->call('selectCustomer', $customer->id)
            ->set('form.title', 'تماس درباره سفارش')
            ->set('form.due_date', $dueDate)
            ->set('form.note', 'یادداشت آزمایشی')
            ->call('save')
            ->assertSet('showForm', false);

        $this->assertDatabaseHas('follow_ups', [
            'customer_id' => $customer->id,
            'user_id' => $user->id,
            'title' => 'تماس درباره سفارش',
            'note' => 'یادداشت آزمایشی',
        ]);
    }

    public function test_dashboard_reminder_is_claimed_once_per_user_and_local_day(): void
    {
        $user = $this->crmUser();
        $today = Carbon::now('Asia/Tehran')->startOfDay()->utc();
        $this->followUp($user, $this->customer('مشتری یادآوری'), 'تماس امروز', $today);
        $this->followUp($user, $this->customer('مشتری عقب‌افتاده'), 'تماس عقب‌افتاده', $today->copy()->subDay());

        Livewire::actingAs($user)->test(FoundationDashboard::class)
            ->assertSee('یادآوری شروع روز کاری')->assertSee('تماس امروز')->assertSee('تماس عقب‌افتاده');
        Livewire::actingAs($user)->test(FoundationDashboard::class)->assertDontSee('یادآوری شروع روز کاری');

        $other = $this->crmUser();
        $this->followUp($other, $this->customer('مشتری دوم'), 'پیگیری کاربر دوم', $today);
        Livewire::actingAs($other)->test(FoundationDashboard::class)
            ->assertSee('یادآوری شروع روز کاری')->assertSee('پیگیری کاربر دوم');
    }
}
