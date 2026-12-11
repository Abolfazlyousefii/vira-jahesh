<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Modules\Core\Models\Employee;
use Modules\Customers\Models\Customer;
use Modules\Inventory\Models\Warehouse;
use Modules\Sales\Livewire\SalesPage;
use Modules\Sales\Models\Sale;
use Morilog\Jalali\Jalalian;
use Tests\TestCase;

class InvoiceArchiveFiltersTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): User
    {
        $this->seed();
        $user = User::factory()->create();
        $user->assignRole('owner');
        $this->actingAs($user);

        return $user;
    }

    private function sale(User $issuer, Customer $customer, Carbon $date): Sale
    {
        $sale = Sale::create(['request_token' => Str::uuid(), 'request_hash' => str_repeat('c', 64), 'user_id' => $issuer->id,
            'warehouse_id' => Warehouse::firstOrCreate(['name' => 'انبار آزمون'])->id, 'customer_id' => $customer->id,
            'customer_name' => $customer->name, 'channel' => 'direct', 'payment_method' => 'cash', 'total_toman' => 10000]);
        $sale->forceFill(['created_at' => $date])->save();

        return $sale;
    }

    public function test_customer_live_search_by_phone_code_and_name_and_issuer_filter(): void
    {
        $owner = $this->owner();
        $seller = User::factory()->create(['name' => 'فروشنده دوم']);
        $customer = Customer::create(['name' => 'فروشگاه سرو', 'mobile' => '09123456789']);
        $customer->phoneNumbers()->create(['type' => 'phone', 'number_normalized' => '02188776655']);
        $other = Customer::create(['name' => 'مشتری دیگر', 'mobile' => '09998887766']);
        $wanted = $this->sale($seller, $customer, now());
        $this->sale($owner, $customer, now());
        $this->sale($seller, $other, now());
        $page = Livewire::test(SalesPage::class);
        foreach (['۰۹۱۲۳۴', '۰۲۱۸۸۷۷', (string) $customer->id, 'فروشگاه سرو'] as $term) {
            $page->set('invoiceCustomerSearch', $term)->assertViewHas('invoiceCustomerOptions', fn ($options) => $options->contains('id', $customer->id));
        }
        $page->call('selectInvoiceCustomer', $customer->id)->assertSet('invoiceCustomerId', (string) $customer->id)
            ->assertViewHas('sales', fn ($sales) => $sales->total() === 2)
            ->set('invoiceSellerId', (string) $seller->id)
            ->assertViewHas('sales', fn ($sales) => $sales->total() === 1 && $sales->first()->id === $wanted->id)
            ->call('resetInvoiceFilters')->assertSet('invoiceSellerId', '')->assertSet('invoiceCustomerId', '')
            ->assertViewHas('sales', fn ($sales) => $sales->total() === 3);
        $page->assertDontSee('کانال فروش')->set('invoiceSellerId', '-1')->assertHasErrors('invoiceSellerId');
    }

    public function test_jalali_range_includes_whole_tehran_end_day_and_exports_match(): void
    {
        $owner = $this->owner();
        $customer = Customer::create(['name' => 'داخل بازه', 'mobile' => '09121112233']);
        $day = Carbon::create(2026, 12, 3, 0, 0, 0, 'Asia/Tehran');
        $from = Jalalian::fromCarbon($day)->format('Y/m/d');
        $this->sale($owner, $customer, $day->copy()->utc());
        $this->sale($owner, $customer, $day->copy()->endOfDay()->utc());
        $outside = Customer::create(['name' => 'خارج بازه', 'mobile' => '09124445566']);
        $this->sale($owner, $outside, $day->copy()->subSecond()->utc());
        $this->sale($owner, $outside, $day->copy()->addDay()->utc());
        Livewire::test(SalesPage::class)->set('invoiceFrom', $from)->set('invoiceTo', $from)
            ->assertViewHas('sales', fn ($sales) => $sales->total() === 2);
        $query = http_build_query(['invoiceFrom' => $from, 'invoiceTo' => $from, 'invoiceCustomerId' => $customer->id, 'invoiceSellerId' => $owner->id]);
        $this->get('/panel/sales/print-list?'.$query)->assertOk()->assertSee('داخل بازه')->assertDontSee('خارج بازه');
        $this->get('/panel/sales/export?'.$query)->assertOk()->assertDownload();
        Livewire::test(SalesPage::class)->set('invoiceFrom', '۱۴۰۵/۱۳/۰۱')->assertHasErrors('invoiceFrom')
            ->assertViewHas('sales', fn ($sales) => $sales->total() === 0);
        $this->getJson('/panel/sales/print-list?invoiceFrom=1405/13/01')->assertUnprocessable();
        $this->getJson('/panel/sales/export?invoiceSellerId[]=1')->assertUnprocessable();
        Livewire::test(SalesPage::class)->set('invoiceFrom', $from)->set('invoiceTo', '1404/01/01')->assertHasErrors('invoiceTo');
    }

    public function test_customer_lookup_and_seller_options_preserve_permissions_and_responsibility_scope(): void
    {
        $owner = $this->owner();
        $hidden = Customer::create(['name' => 'مشتری محرمانه', 'mobile' => '09120000000']);
        $this->sale($owner, $hidden, now());
        $seller = User::factory()->create();
        $seller->givePermissionTo(['panel.access', 'sales.view', 'customers.view']);
        Employee::create(['user_id' => $seller->id, 'name' => 'فروشنده', 'position_title' => 'فروشنده', 'is_active' => true]);
        $this->actingAs($seller);
        Livewire::test(SalesPage::class)->set('invoiceCustomerSearch', '0912')
            ->assertViewHas('invoiceCustomerOptions', fn ($options) => $options->isEmpty())
            ->assertViewHas('invoiceSellers', fn ($options) => $options->isEmpty())
            ->call('selectInvoiceCustomer', $hidden->id)->assertNotFound();
        $this->actingAs($owner);
        $viewer = User::factory()->create();
        $viewer->givePermissionTo(['panel.access', 'sales.view']);
        $this->actingAs($viewer);
        Livewire::test(SalesPage::class)->set('invoiceCustomerSearch', '0912')
            ->assertViewHas('invoiceCustomerOptions', fn ($options) => $options->isEmpty())
            ->call('selectInvoiceCustomer', $hidden->id)->assertForbidden();
        $this->actingAs($owner);
        config(['vira.modules.Customers.enabled' => false]);
        Livewire::test(SalesPage::class)->assertNotFound();
    }

    public function test_jalali_dropdown_selects_a_day_navigates_leap_months_and_clears_one_bound(): void
    {
        $this->owner();
        Livewire::test(SalesPage::class)->set('invoiceFrom', '1403/12/01')->set('invoiceTo', '1404/01/20')
            ->call('openInvoiceCalendar', 'invoiceFrom')->assertSet('invoiceCalendarField', 'invoiceFrom')
            ->assertViewHas('invoiceCalendar', fn ($calendar) => $calendar['days'] === 30)
            ->call('chooseInvoiceDate', 30)->assertSet('invoiceFrom', '1403/12/30')->assertSet('invoiceCalendarField', '')
            ->assertSet('invoiceTo', '1404/01/20')
            ->call('openInvoiceCalendar', 'invoiceFrom')->call('moveInvoiceCalendar', 1)
            ->assertSet('invoiceCalendarYear', 1404)->assertSet('invoiceCalendarMonth', 1)
            ->call('moveInvoiceCalendar', -1)->assertSet('invoiceCalendarYear', 1403)->assertSet('invoiceCalendarMonth', 12)
            ->call('changeInvoiceCalendar', 1404, 12)
            ->assertViewHas('invoiceCalendar', fn ($calendar) => $calendar['days'] === 29)
            ->call('clearInvoiceDate')->assertSet('invoiceFrom', '')->assertSet('invoiceTo', '1404/01/20');
        Livewire::test(SalesPage::class)->call('openInvoiceCalendar', 'invoiceFrom')
            ->call('changeInvoiceCalendar', 1404, 12)->call('chooseInvoiceDate', 30)->assertUnprocessable();
        Livewire::test(SalesPage::class)->call('openInvoiceCalendar', 'customerId')->assertUnprocessable();
    }
}
