<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Modules\Core\Models\Employee;
use Modules\Inventory\Models\Warehouse;
use Modules\Sales\Livewire\MyInvoices;
use Modules\Sales\Models\FulfillmentOrder;
use Modules\Sales\Models\Sale;
use Tests\TestCase;

class MyInvoicesWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_my_invoices_hide_other_sellers_and_show_only_open_orders_on_the_tracking_page(): void
    {
        $this->seed();
        $seller = $this->employee('فروشنده');
        $other = $this->employee('فروشنده');
        $old = $this->invoice($seller->user, null, 'مشتری تاریخی');
        $finished = $this->invoice($seller->user, $seller, 'مشتری ارسال‌شده', 'shipped');
        $own = $this->invoice($other->user, $seller, 'مشتری ارجاع‌شده', 'collecting');
        $outside = $this->invoice($seller->user, $other, 'مشتری خارج از دامنه', 'shipping');

        $this->actingAs($seller->user)->get(route('panel.sales.mine'))->assertOk()
            ->assertSeeInOrder(['مشتریان من', 'فاکتورهای من', 'فاکتورهای در جریان من'])
            ->assertSee($old->customer_name)->assertSee($finished->customer_name)->assertSee($own->customer_name)
            ->assertDontSee($outside->customer_name)->assertDontSee('بررسی مالی فاکتورها')->assertDontSee('گزارش‌های فروش');

        $this->get(route('panel.sales.in-progress'))->assertOk()->assertSee($own->customer_name)
            ->assertDontSee($finished->customer_name)->assertDontSee($old->customer_name);

        Livewire::test(MyInvoices::class, ['inProgress' => true])->call('selectInvoice', $own->id)
            ->assertSee('کاربر مالی آزمون')->assertSee('تأیید مالی و ارجاع به جمع‌آوری')
            ->assertDontSee('یادداشت خصوصی مالی آزمون')->assertDontSee('مرجع خصوصی آزمون');
        Livewire::test(MyInvoices::class)->call('selectInvoice', $outside->id)->assertNotFound();
        config(['vira.fulfillment.enabled' => false]);
        $this->get(route('panel.sales.in-progress'))->assertNotFound();
        $this->get(route('panel.sales.mine'))->assertOk()->assertSee($old->customer_name);
    }

    public function test_sales_manager_personal_page_excludes_team_invoices_and_finance_has_its_own_menu(): void
    {
        $this->seed();
        $manager = $this->employee('مدیر فروش');
        $seller = $this->employee('فروشنده', $manager->id);
        $invoice = $this->invoice($seller->user, $seller, 'مشتری تیم مدیر', 'finance');

        $this->actingAs($manager->user)->get(route('panel.sales.mine'))->assertOk()
            ->assertSee('گزارش‌های فروش')->assertDontSee($invoice->customer_name)->assertDontSee('بررسی مالی فاکتورها');
        $this->get(route('panel.fulfillment.finance'))->assertForbidden();

        $owner = User::factory()->create()->assignRole('owner');
        $finance = $this->actingAs($owner)->get(route('panel.fulfillment.finance'));
        $finance->assertOk()->assertSee('data-navigation-group="finance"', false)->assertSee('کارتابل فاکتورهای قبلی');
        $this->get(route('panel.fulfillment.finance.previous'))->assertOk()->assertSee($invoice->customer_name);
        Livewire::test(MyInvoices::class)->call('selectInvoice', $invoice->id)->assertNotFound();
    }

    public function test_commerce_navigation_groups_related_pages_and_keeps_each_destination_visible_to_authorized_users(): void
    {
        $this->seed();
        $owner = User::factory()->create()->assignRole('owner');
        $response = $this->actingAs($owner)->get(route('panel.sales.proformas'))->assertOk();
        $html = new \DOMDocument;
        @$html->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
        $xpath = new \DOMXPath($html);
        $links = '//div[@data-navigation-group="commerce"]//a';
        $this->assertSame(5, $xpath->query($links)->length);
        $this->assertSame(route('panel.sales.mine'), $xpath->query($links.'[@aria-current="location"]')->item(0)?->getAttribute('href'));
        $this->assertSame(route('panel.sales.proformas'), $xpath->query('//nav[@data-commerce-pages]//a[@aria-current="page"]')->item(0)?->getAttribute('href'));
        $this->assertSame(1, $xpath->query('//nav[@data-commerce-pages]//a[@href="'.route('panel.sales.in-progress').'"]')->length);
        $response->assertSee('href="'.route('panel.customers.transfers').'"', false)->assertSee('href="'.route('panel.reports').'"', false);

        $seller = $this->employee('فروشنده');
        config(['vira.fulfillment.enabled' => false]);
        $this->actingAs($seller->user)->get(route('panel.sales.mine'))->assertOk()
            ->assertDontSee('href="'.route('panel.sales.in-progress').'"', false)
            ->assertDontSee('href="'.route('panel.reports').'"', false);
    }

    private function employee(string $title, ?int $managerId = null): Employee
    {
        $user = User::factory()->create()->assignRole('operator')->givePermissionTo(['sales.view', 'customers.view']);

        return Employee::create(['user_id' => $user->id, 'name' => $user->name, 'position_title' => $title,
            'manager_id' => $managerId, 'is_active' => true])->load('user');
    }

    private function invoice(User $issuer, ?Employee $assignee, string $customer, ?string $status = null): Sale
    {
        $sale = new Sale(['request_token' => Str::uuid(), 'request_hash' => str_repeat('a', 64), 'user_id' => $issuer->id,
            'warehouse_id' => Warehouse::firstOrCreate(['name' => 'انبار آزمون'])->id, 'customer_name' => $customer,
            'channel' => 'direct', 'payment_method' => 'cash', 'total_toman' => 135000]);
        $sale->assigned_employee_id = $assignee?->id;
        $sale->save();
        if ($status) {
            FulfillmentOrder::create(['sale_id' => $sale->id, 'status' => $status, 'finance_review' => 'یادداشت خصوصی مالی آزمون',
                'finance_reference' => 'مرجع خصوصی آزمون', 'history' => $status === 'collecting'
                    ? [['from' => 'finance', 'to' => 'ready', 'actor_id' => $issuer->id, 'actor' => 'کاربر مالی آزمون', 'at' => now()->toISOString()]]
                    : []]);
        }

        return $sale;
    }
}
