<?php

namespace Tests\Feature;

use App\Livewire\FoundationDashboard;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Modules\Accounting\Actions\Ledger;
use Tests\TestCase;

final class ValuationWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    private string $path = '/panel/accounting/valuation';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::factory()->create()->assignRole('owner'));
    }

    public function test_valuation_separates_setup_and_empty_book_without_writing(): void
    {
        $this->get($this->path)->assertOk()->assertSee('هنوز سال مالی')->assertDontSee('valuation-data');
        $year = app(Ledger::class)->openYear('سال آزمایشی', '1405/01/01', '1405/12/29');
        $this->get($this->path)->assertOk()->assertSee('valuation-data')->assertSee('ارزش‌گذاری موجودی')->assertDontSee('دفتر آزمایشی ویرا');
        $this->getJson($this->path.'?year='.$year)->assertOk()->assertJsonPath('stock', [])->assertJsonPath('access.post', true);
        $this->getJson($this->path.'?year=99991')->assertNotFound();
        $this->postJson($this->path, ['year' => $year, 'action' => 'post', 'ids' => []])->assertUnprocessable();
        $this->assertDatabaseCount('accounting_journals', 0);
    }

    public function test_grants_gate_every_endpoint_and_navigation(): void
    {
        $u = User::factory()->create();
        $u->givePermissionTo(['panel.access', 'accounting.view', 'inventory.view', 'sales.view']);
        $this->actingAs($u)->get('/panel')->assertDontSee($this->path);
        $this->getJson($this->path)->assertForbidden();
        $u->givePermissionTo('accounting-valuation.view');
        $this->get('/panel')->assertSee($this->path);
        $this->getJson($this->path)->assertOk()->assertJsonPath('access.post', false);
        foreach (['preview', 'basis', 'post'] as $action) {
            $this->postJson($this->path, compact('action'))->assertForbidden();
        }
        foreach (['Sales', 'Inventory', 'Accounting'] as $module) {
            config(["vira.modules.$module.enabled" => false]);
            $this->get('/panel')->assertDontSee($this->path);
            $this->getJson($this->path)->assertNotFound();
            $this->postJson($this->path)->assertNotFound();
            config(["vira.modules.$module.enabled" => true]);
        }
    }

    public function test_widgets_are_opt_in_and_permission_scoped(): void
    {
        $widget = Livewire::test(FoundationDashboard::class)->assertDontSee('اسناد در انتظار ثبت')
            ->set('editing', true)->assertSee('اسناد در انتظار ثبت')->assertSee('چک‌های سررسیدشده')
            ->call('toggleWidget', 'accounting.drafts')->call('toggleWidget', 'accounting.due')
            ->set('editing', false)->assertSee('اسناد در انتظار ثبت')->assertSee('چک‌های سررسیدشده');
        $this->assertEquals(2, DB::table('dashboard_widget_preferences')->where('is_visible', true)->count());
        $u = User::factory()->create();
        $u->givePermissionTo(['panel.access', 'accounting.view']);
        Livewire::actingAs($u)->test(FoundationDashboard::class)->set('editing', true)->assertSee('اسناد در انتظار ثبت')->assertDontSee('چک‌های سررسیدشده')->call('toggleWidget', 'accounting.due')->assertForbidden();
    }
}
