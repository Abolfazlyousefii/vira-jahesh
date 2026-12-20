<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Accounting\Actions\Ledger;
use Tests\TestCase;

final class ReturnWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    private string $path = '/panel/accounting/returns/';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_returns_are_empty_until_a_fiscal_year_exists_and_invalid_actions_never_post(): void
    {
        $this->get($this->path.'sale')->assertRedirect('/login');
        $this->actingAs(User::factory()->create()->assignRole('owner'));
        $this->get($this->path.'other')->assertNotFound();
        foreach (['sale', 'purchase'] as $side) {
            $this->get($this->path.$side)->assertOk()->assertSee('هنوز سال مالی')->assertDontSee('returns-data');
        }
        $year = app(Ledger::class)->openYear('سال آزمایشی', '1405/01/01', '1405/12/29');
        foreach (['sale' => 'rows', 'purchase' => 'invoices'] as $side => $key) {
            $url = $this->path.$side;
            $this->get($url)->assertOk()->assertSee('returns-data');
            $this->getJson($url)->assertOk()->assertJsonPath('year', $year)->assertJsonPath($key, [])->assertJsonPath('canWrite', true);
            $this->getJson($url.'?year=invalid')->assertUnprocessable();
            foreach (['preview', 'post', 'unsupported'] as $action) {
                $this->postJson($url, compact('action'))->assertUnprocessable();
            }
        }
        $this->get('/panel/accounting/collections')->assertSee($this->path.'sale');
        $this->get('/panel/accounting/purchases')->assertSee($this->path.'purchase');
        $this->assertDatabaseCount('accounting_journals', 0);
    }

    public function test_each_side_checks_its_own_permissions_and_module_on_every_request(): void
    {
        foreach (['sale' => ['Sales', 'accounting-collections.view'], 'purchase' => ['Inventory', 'accounting-purchases.view']] as $side => [$module,$permission]) {
            $u = User::factory()->create();
            $u->givePermissionTo(['accounting.view', 'sales.view', 'inventory.view', 'panel.access']);
            $url = $this->path.$side;
            $this->actingAs($u)->getJson($url)->assertForbidden();
            $u->givePermissionTo($permission);
            $this->getJson($url)->assertOk()->assertJsonPath('canWrite', false);
            foreach (['preview', 'post'] as $action) {
                $this->postJson($url, compact('action'))->assertForbidden();
            }
            foreach (['Accounting', $module] as $disabled) {
                config(["vira.modules.$disabled.enabled" => false]);
                $this->getJson($url)->assertNotFound();
                $this->postJson($url)->assertNotFound();
                config(["vira.modules.$disabled.enabled" => true]);
            }
        }
    }
}
