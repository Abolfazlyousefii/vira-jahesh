<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Accounting\Actions\Ledger;
use Tests\TestCase;

final class TreasuryControlTest extends TestCase
{
    use RefreshDatabase;

    private const BASE = '/panel/accounting/treasury/';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 1));
        $this->seed();
    }

    public function test_both_desks_and_outputs_enforce_permissions_and_disabled_module(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo(['panel.access', 'accounting.view']);
        foreach (['reconcile', 'liquidity'] as $side) {
            $url = self::BASE.$side;
            $this->actingAs($user)->getJson($url)->assertForbidden();
            $user->givePermissionTo('accounting-treasury.view');
            $this->get($url)->assertOk()->assertSee('هنوز سال مالی');
            $this->postJson($url)->assertForbidden();
            config(['vira.modules.Accounting.enabled' => false]);
            $this->getJson($url)->assertNotFound();
            $this->postJson($url)->assertNotFound();
            $this->getJson($url.'/print')->assertNotFound();
            config(['vira.modules.Accounting.enabled' => true]);
            $user->revokePermissionTo('accounting-treasury.view');
            $this->getJson($url.'/xlsx')->assertForbidden();
        }
    }

    public function test_preview_reparses_source_and_preserves_exact_rial_conversion_and_tsv(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('owner'));
        $year = app(Ledger::class)->openYear('سال آزمون', '1405/01/01', '1405/12/29');
        $bank = DB::table('accounting_dimensions')->insertGetId(['book_id' => 1, 'code' => '876', 'name' => 'بانک نمونه', 'type' => 'detail', 'detail_groups' => '["bank"]']);
        $url = self::BASE.'reconcile';
        $this->get(rtrim(self::BASE, '/'))->assertSee($url)->assertSee(self::BASE.'liquidity');
        $this->getJson($url.'?year='.$year)->assertOk()->assertJsonPath('fund', 'bank:'.$bank);
        $data = ['year' => $year, 'action' => 'preview', 'fund' => 'bank:'.$bank, 'unit' => 'rial',
            'statement' => json_encode("۱۴۰۵/۰۵/۰۵\t۱۲۰۰\t"), 'opening' => '-۲۰۰', 'closing' => '۱۰۰۰'];
        $digest = $this->postJson($url, $data)->assertOk()->assertJsonPath('incoming', 120)->assertJsonPath('opening', -20)->json('digest');
        $this->postJson($url, ['opening' => '۱۱'] + $data)->assertUnprocessable();
        $commit = ['action' => 'import', 'token' => (string) Str::uuid(), 'digest' => $digest] + $data;
        $this->postJson($url, ['statement' => json_encode("1405/05/06\t1200\t")] + $commit)->assertUnprocessable();
        $this->postJson($url, $commit)->assertOk();
        $this->postJson($url, $commit)->assertOk();
        $this->getJson($url)->assertJsonCount(1, 'rows');
        $this->get($url.'/print?year='.$year)->assertOk()->assertSee('بانک نمونه');
        $this->get($url.'/xlsx?year='.$year)->assertDownload('reconciliation.xlsx');
        $this->assertDatabaseCount('accounting_journals', 0);
    }

    public function test_planning_actions_never_post_and_read_only_users_cannot_write(): void
    {
        $this->actingAs(User::factory()->create()->assignRole('owner'));
        $year = app(Ledger::class)->openYear('سال جاری', '1405/01/01', '1405/12/29');
        $url = self::BASE.'liquidity';
        $date = Ledger::jalali(now('Asia/Tehran')->toDateString());
        $item = ['year' => $year, 'action' => 'create', 'date' => $date, 'kind' => 'out', 'amount' => '۵۰٬۰۰۰', 'title' => 'هزینه نمونه', 'reason' => 'برآورد برنامه', 'token' => (string) Str::uuid()];
        $id = $this->postJson($url, $item)->assertOk()->json('id');
        $this->getJson($url.'?days=7')->assertOk()->assertJsonPath('outgoing', 50000);
        $this->getJson($url.'?days=8')->assertUnprocessable();
        $this->get($url.'/print?days=7')->assertOk()->assertSee('هزینه نمونه');
        $this->get($url.'/xlsx')->assertDownload('liquidity.xlsx');
        $finish = ['action' => 'finish', 'status' => 'done', 'id' => $id] + $item;
        $this->postJson($url, $finish)->assertOk();
        $this->getJson($url)->assertJsonPath('outgoing', 0)->assertJsonCount(1, 'history');
        $this->assertDatabaseCount('accounting_journals', 0);
        $viewer = User::factory()->create();
        $viewer->givePermissionTo(['accounting.view', 'panel.access', 'accounting-treasury.view']);
        $this->actingAs($viewer)->getJson($url)->assertOk()->assertJsonPath('canWrite', false);
        $this->postJson($url, $item)->assertForbidden();
    }
}
