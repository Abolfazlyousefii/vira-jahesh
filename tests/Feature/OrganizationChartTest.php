<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Core\Livewire\StaffPage;
use Modules\Core\Models\Employee;
use Modules\Core\Models\OrganizationUnit;
use Tests\TestCase;

class OrganizationChartTest extends TestCase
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

    public function test_chart_is_the_staff_management_screen_without_summary_cards(): void
    {
        $this->owner();

        $this->get('/panel/staff')
            ->assertOk()
            ->assertSee('چارت سازمانی')
            ->assertSee('افزودن واحد')
            ->assertSee('افزودن پرسنل')
            ->assertDontSee('مدیریت ساختار مجموعه')
            ->assertDontSee('واحدها، جایگاه‌ها و ارتباط مدیران و کارکنان را از یک صفحه مدیریت کنید.')
            ->assertDontSee('برای مشاهده پرونده و ویرایش هر شخص، روی کارت او کلیک کنید.')
            ->assertDontSee('کل کارکنان')
            ->assertDontSee('حساب‌های فعال')
            ->assertDontSee('جایگاه‌های خالی');
    }

    public function test_owner_can_create_units_and_personnel_profiles_without_login_accounts(): void
    {
        $this->owner();

        $page = Livewire::test(StaffPage::class)
            ->call('createUnit')
            ->set('unitForm.name', 'بازرگانی')
            ->call('saveUnit')
            ->assertHasNoErrors();

        $unit = OrganizationUnit::where('name', 'بازرگانی')->firstOrFail();

        $page->call('createEmployee')
            ->set('employeeForm.name', 'علی رضایی')
            ->set('employeeForm.phone', '۰۹۱۲۱۲۳۴۵۶۷')
            ->set('employeeForm.position_title', 'فروشنده')
            ->set('employeeForm.organization_unit_id', (string) $unit->id)
            ->call('saveEmployee')
            ->assertHasNoErrors()
            ->assertSet('selectedEmployeeId', Employee::where('name', 'علی رضایی')->value('id'));

        $employee = Employee::where('name', 'علی رضایی')->firstOrFail();

        $this->assertSame('09121234567', $employee->phone);
        $this->assertNull($employee->user_id);
        $this->assertSame($unit->id, $employee->organization_unit_id);

        $page->call('openEmployee', $employee->id)
            ->assertSee('علی رضایی')
            ->assertSee('فروشنده');
    }

    public function test_personnel_can_be_given_a_user_account_from_their_profile(): void
    {
        $this->owner();

        $employee = Employee::create([
            'name' => 'حسین کریمی',
            'phone' => '09120000005',
            'position_title' => 'فروشنده',
            'is_active' => true,
        ]);

        Livewire::test(StaffPage::class)
            ->call('openEmployee', $employee->id)
            ->call('createAccountForEmployee', $employee->id)
            ->set('form.phone', '09120000005')
            ->set('password', 'Secure-hossein-123!')
            ->set('password_confirmation', 'Secure-hossein-123!')
            ->set('form.access.customers', 'view')
            ->call('save')
            ->assertHasNoErrors();

        $employee->refresh();
        $this->assertNotNull($employee->user_id);
        $this->assertSame('09120000005', $employee->user->phone);
        $this->assertSame('09120000005@vira.local', $employee->user->email);
        $this->assertTrue($employee->user->can('customers.view'));
        $this->assertFalse($employee->user->can('customers.manage'));
    }

    public function test_changing_a_linked_employee_phone_updates_the_account_and_retires_the_old_alias(): void
    {
        $this->owner();
        $user = User::factory()->create([
            'email' => '09123333333@vira.local',
            'phone' => '09123333333',
        ]);
        $user->assignRole('operator');
        $employee = Employee::create([
            'user_id' => $user->id,
            'name' => $user->name,
            'phone' => '09123333333',
            'position_title' => 'کارشناس',
            'is_active' => true,
        ]);

        Livewire::test(StaffPage::class)
            ->call('editEmployee', $employee->id)
            ->set('employeeForm.phone', '09124444444')
            ->call('saveEmployee')
            ->assertHasNoErrors();

        $user->refresh();
        $employee->refresh();

        $this->assertSame('09124444444', $employee->phone);
        $this->assertSame('09124444444', $user->phone);
        $this->assertSame('09124444444@vira.local', $user->email);
    }

    public function test_employee_reporting_cycles_are_rejected(): void
    {
        $this->owner();

        $manager = Employee::create(['name' => 'مدیر فروش', 'position_title' => 'مدیر فروش']);
        $seller = Employee::create(['name' => 'فروشنده', 'position_title' => 'فروشنده', 'manager_id' => $manager->id]);

        Livewire::test(StaffPage::class)
            ->call('editEmployee', $manager->id)
            ->set('employeeForm.manager_id', (string) $seller->id)
            ->call('saveEmployee')
            ->assertHasErrors('employeeForm.manager_id');

        $this->assertNull($manager->fresh()->manager_id);
    }

    public function test_deactivating_personnel_preserves_the_profile_and_does_not_disable_its_account(): void
    {
        $owner = $this->owner();
        $user = User::factory()->create();
        $user->assignRole('operator');
        $employee = Employee::create([
            'user_id' => $user->id,
            'name' => $user->name,
            'position_title' => 'کارشناس',
            'is_active' => true,
        ]);

        Livewire::test(StaffPage::class)
            ->call('deactivateEmployee', $employee->id)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('employees', ['id' => $employee->id, 'is_active' => false]);
        $this->assertTrue($user->fresh()->is_active);
        $this->assertDatabaseHas('employees', ['user_id' => $user->id]);
    }

    public function test_non_owner_cannot_manage_the_organization_chart(): void
    {
        $this->owner();
        $operator = User::factory()->create();
        $operator->assignRole('operator');

        Livewire::actingAs($operator)->test(StaffPage::class)->assertForbidden();
    }
}
