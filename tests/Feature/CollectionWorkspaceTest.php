<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Accounting\Actions\Ledger;
use Tests\TestCase;

final class CollectionWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    private string $path = '/panel/accounting/collections';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::factory()->create()->assignRole('owner'));
    }

    public function test_new_book_empty_list_outputs_and_invalid_requests_have_no_posting_side_effect(): void
    {
        $this->get($this->path)->assertOk()->assertSee('هنوز سال مالی')->assertDontSee('collection-data');
        $year = app(Ledger::class)->openYear('سال آزمایشی', '1405/01/01', '1405/12/29');
        $this->get($this->path)->assertOk()->assertSee('collection-data')->assertSee('مطالبات و تسویه فروش');
        $this->get('/panel/accounting/parties')->assertOk()->assertSee($this->path);
        $this->get('/panel/accounting/treasury')->assertOk()->assertSee($this->path);
        $this->getJson($this->path)->assertOk()->assertJsonPath('invoices', [])->assertJsonPath('access.write', true);
        $this->get($this->path.'/output/print?year='.$year)->assertOk()->assertSee('مطالبات');
        $this->get($this->path.'/output/xlsx?year='.$year)->assertOk()->assertDownload('collections.xlsx');
        $this->getJson($this->path.'?year=99991')->assertNotFound();
        foreach (['preview', 'post', 'posPreview', 'posPost', 'wrong'] as $action) {
            $this->postJson($this->path, compact('action'))->assertUnprocessable();
        }
        $this->assertDatabaseCount('accounting_journals', 0);
    }

    public function test_collection_boundaries_are_enforced_for_reports_and_mutations(): void
    {
        $u = User::factory()->create();
        $u->givePermissionTo(['accounting.view', 'sales.view', 'panel.access']);
        $this->actingAs($u)->get('/panel/accounting/parties')->assertDontSee($this->path);
        $this->getJson($this->path)->assertForbidden();
        $this->get($this->path.'/output/print')->assertForbidden();
        $u->givePermissionTo('accounting-collections.view');
        $this->getJson($this->path)->assertOk()->assertJsonPath('access.write', false);
        foreach (['preview', 'post', 'posPreview', 'posPost'] as $action) {
            $this->postJson($this->path, compact('action'))->assertForbidden();
        }
        $this->getJson($this->path.'/sources/1')->assertForbidden();
        foreach (['Accounting', 'Sales'] as $module) {
            config(["vira.modules.$module.enabled" => false]);
            $this->getJson($this->path)->assertNotFound();
            $this->getJson($this->path.'/output/xlsx')->assertNotFound();
            $this->postJson($this->path)->assertNotFound();
            config(["vira.modules.$module.enabled" => true]);
        }
    }
}
