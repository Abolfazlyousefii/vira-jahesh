<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Accounting\Actions\BankReconciliation;
use Modules\Accounting\Actions\ChartWorkspace;
use Modules\Accounting\Actions\Ledger;
use Modules\Accounting\Actions\Treasury;
use Modules\Accounting\Livewire\PostingRulesPage;
use Modules\Core\Models\Party;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

final class BankReconciliationTest extends TestCase
{
    use RefreshDatabase;

    private int $year;

    private int $party;

    private string $bank;

    private string $terminal;

    private BankReconciliation $desk;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 1));
        $this->seed();
        $this->actingAs(User::factory()->create(['name' => 'خزانه‌دار'])->assignRole('owner'));
        $this->year = app(Ledger::class)->openYear('سال آزمون', '1405/01/01', '1405/12/29');
        $this->party = Party::create(['name' => 'شخص آزمون', 'kind' => 'legal'])->id;
        $this->bank = $this->dimension('bank', '901');
        $this->terminal = $this->dimension('terminal', '902');
        $this->desk = app(BankReconciliation::class);
    }

    private function dimension(string $method, string $code): string
    {
        $id = DB::table('accounting_dimensions')->insertGetId(['book_id' => 1, 'code' => $code, 'name' => 'تفصیلی '.$code, 'type' => 'detail', 'detail_groups' => json_encode([$method])]);

        return $method.':'.$id;
    }

    private function voucher(string $fund, string $code, int $amount, bool $post = true): object
    {
        [$method, $detail] = explode(':', $fund);
        $data = ['kind' => $amount > 0 ? 'receipt' : 'payment', 'date' => '1405/05/05', 'party' => $this->party,
            'description' => 'تسویه مانده', 'reference' => 'A-13', 'lines' => [['method' => $method, 'detail' => $detail, 'amount' => abs($amount), 'tracking' => $code]]];
        $treasury = app(Treasury::class);

        return $treasury->save($this->year, $data, (string) Str::uuid(), 0, $post ? $treasury->plan($this->year, $data)->digest : null);
    }

    private function row(string $reference, int $amount, string $date = '1405/05/05'): array
    {
        return compact('date', 'amount', 'reference') + ['description' => 'شرح ردیف'];
    }

    private function import(string $fund, array $rows): int
    {
        $plan = $this->desk->preview($this->year, $fund, compact('rows'));
        $this->desk->import($this->year, $fund, compact('rows'), (string) Str::uuid(), $plan['digest']);

        return $this->desk->directory($this->year, $fund)['rows'][0]['id'];
    }

    private function rejects(callable $run, int $status = 422): void
    {
        try {
            $run();
            $this->fail('The action must be rejected');
        } catch (ValidationException $e) {
            $this->assertSame($status, $e->status);
        } catch (HttpExceptionInterface $e) {
            $this->assertSame($status, $e->getStatusCode());
        }
    }

    public function test_statement_checks_signed_amounts_date_range_duplicate_rows_and_idempotent_import(): void
    {
        $data = ['rows' => [$this->row('۰۰۹', 400), $this->row('۱۰', -580)], 'opening' => 160, 'closing' => -20];
        $preview = $this->desk->preview($this->year, $this->bank, $data);
        $this->assertSame([-180, 400, 580, 2], [$preview['total'], $preview['incoming'], $preview['outgoing'], $preview['count']]);
        $this->assertSame('009', $preview['rows'][0]['reference']);
        $this->assertDatabaseCount('accounting_statement_rows', 0);
        $token = (string) Str::uuid();
        $save = fn ($input) => $this->desk->import($this->year, $this->bank, $input, $token, $preview['digest']);
        $changed = $data;
        $changed['rows'][0]['description'] = 'ویرایش';
        $this->rejects(fn () => $save($changed));
        $this->assertSame($save($data), $save($data));
        $this->rejects(fn () => $save($changed));
        $this->rejects(fn () => $this->import($this->bank, [$this->row('009', 500), $this->row('new', 300)]));
        $this->assertDatabaseCount('accounting_statement_rows', 2);
        $this->assertSame(-180, $this->desk->directory($this->year, $this->bank)['batches'][0]['total']);
        $this->import($this->terminal, $data['rows']);
        $this->assertDatabaseCount('accounting_statement_rows', 4);
        $this->assertDatabaseCount('accounting_journals', 0);
    }

    public function test_wrong_amounts_overlaps_and_invalid_dates_are_rejected_before_writes(): void
    {
        $row = $this->row('1', 400);
        foreach ([
            ['rows' => []], ['rows' => [$row, $row]], ['rows' => [$this->row('1', 0)]],
            ['rows' => [$row], 'opening' => 50], ['rows' => [$row], 'opening' => 50, 'closing' => 500],
            ['rows' => [$this->row('1', 100, '1406/02/01')]], ['rows' => [$this->row('1', 400, '1405/12/01')]],
            ['rows' => [array_replace($row, ['amount' => 1.5])]], ['rows' => [$this->row('1', Ledger::MAX_AMOUNT + 1)]],
        ] as $invalid) {
            $this->rejects(fn () => $this->desk->preview($this->year, $this->bank, $invalid));
        }
        $this->import($this->bank, [$this->row('', 300)]);
        $this->rejects(fn () => $this->import($this->bank, [$this->row('', 300)]));
        $this->assertDatabaseCount('accounting_statement_rows', 1);
    }

    public function test_only_posted_fund_lines_appear_and_reference_guides_suggestions_without_automatic_action(): void
    {
        $voucher = $this->voucher($this->bank, '۰۰۹', 500);
        $this->voucher($this->bank, '010', 500);
        $this->voucher($this->bank, '011', 500, false);
        $this->voucher($this->dimension('bank', '903'), '009', 500);
        $this->voucher($this->terminal, '009', 500);
        $this->import($this->bank, [$this->row('009', 500), $this->row('', 500)]);
        $state = $this->desk->directory($this->year, $this->bank);
        $this->assertCount(2, $state['lines']);
        $line = collect($state['lines'])->firstWhere('journal', $voucher->journal_id);
        $this->assertSame('009', $line['reference']);
        $this->assertSame([$line['id']], collect($state['rows'])->firstWhere('reference', '009')['suggested']);
        $this->assertSame([], collect($state['rows'])->firstWhere('reference', '')['suggested']);
        $this->assertEmpty($state['matches']);
        app(Ledger::class)->reverse($voucher->journal_id, '1405/05/06', 'تصحیح رسید');
        $state = $this->desk->directory($this->year, $this->bank);
        $this->assertCount(3, $state['lines']);
        $this->assertSame(-500, $state['lines'][0]['amount']);
        $this->assertSame(500, collect($state['funds'])->firstWhere('key', $this->bank)['balance']);
    }

    public function test_historical_mapping_is_included_and_unassigned_lines_never_mix_with_this_bank(): void
    {
        app(ChartWorkspace::class)->change('leaf', DB::table('accounting_books')->value('chart_version'), [
            'code' => '1109', 'parent' => '11', 'name' => 'بانک شعبه', 'nature' => 'debit', 'detail' => 'optional', 'groups' => ['bank'],
        ]);
        Livewire::test(PostingRulesPage::class)->call('choose', 'receipt')->set('accounts.bank', '1109')
            ->call('preview')->call('publish')->assertHasNoErrors();
        $this->voucher($this->bank, '01', 1000);
        Livewire::test(PostingRulesPage::class)->call('choose', 'receipt')->set('accounts.bank', '1102')
            ->call('preview')->call('publish')->assertHasNoErrors();
        $this->voucher($this->bank, '02', 2000);
        $ledger = app(Ledger::class);
        $accounts = DB::table('accounting_accounts')->where('book_id', 1)->pluck('id', 'code');
        $draft = $ledger->save(null, (string) Str::uuid(), 0, '1405/05/06', 'سند بدون تفصیلی بانک', [
            ['account_id' => $accounts['1102'], 'debit' => 100],
            ['account_id' => $accounts['1101'], 'credit' => 100],
        ]);
        $ledger->post($draft->id, $draft->version);
        $state = $this->desk->directory($this->year, $this->bank);
        $this->assertSame([2000, 1000], array_column($state['lines'], 'amount'));
        $this->assertSame(3000, collect($state['funds'])->firstWhere('key', $this->bank)['balance']);
    }

    public function test_competing_rows_never_get_the_same_suggestion_and_same_day_trace_wins(): void
    {
        $this->voucher($this->bank, '۰۰۹', 500);
        $this->import($this->bank, [
            $this->row('009', 500),
            $this->row('', 500),
            $this->row('009', 500, '1405/05/06'),
        ]);
        $state = $this->desk->directory($this->year, $this->bank);
        $this->assertSame([[], [], [$state['lines'][0]['id']]], array_column($state['rows'], 'suggested'));
    }

    public function test_batch_replacement_needs_new_preview_and_cannot_release_another_funds_lines(): void
    {
        $this->voucher($this->bank, '045', 500);
        $data = ['rows' => [$this->row('045', 500)]];
        $preview = $this->desk->preview($this->year, $this->bank, $data);
        $this->rejects(fn () => $this->desk->import($this->year, $this->terminal, $data, (string) Str::uuid(), $preview['digest']));
        $id = $this->import($this->bank, $data['rows']);
        $this->rejects(fn () => $this->desk->import($this->year, $this->bank, $data, (string) Str::uuid(), $preview['digest']));
        $state = $this->desk->directory($this->year, $this->bank);
        $this->rejects(fn () => $this->desk->voidBatch($this->year, $this->terminal, $state['batches'][0]['id'], 'نامعتبر'));
        $line = $state['lines'][0]['id'];
        $match = $this->desk->match($this->year, $this->bank, $id, [$line], (string) Str::uuid());
        $this->rejects(fn () => $this->desk->unmatch($this->year, $this->terminal, $match['id'], 'نامعتبر'));
        $this->assertSame($match['id'], $this->desk->directory($this->year, $this->bank)['lines'][0]['match']);
    }

    public function test_terminal_batch_requires_exact_sum_unique_free_lines_and_reasoned_undo(): void
    {
        $this->voucher($this->terminal, '01', 1200);
        $this->voucher($this->terminal, '02', 3500);
        $this->voucher($this->bank, '03', 4700);
        $this->voucher($this->bank, '04', -4700);
        $wrong = $this->desk->directory($this->year, $this->bank)['lines'];
        $id = $this->import($this->terminal, [$this->row('batch', 4700), $this->row('other', 4700)]);
        $before = $this->desk->directory($this->year, $this->terminal);
        $lines = array_column($before['lines'], 'id');
        $other = $before['rows'][1]['id'];
        $link = fn ($row, $ids, $token = null) => $this->desk->match($this->year, $this->terminal, $row, $ids, $token ?? (string) Str::uuid());
        $this->rejects(fn () => $link($id, [$lines[0]]));
        $this->rejects(fn () => $link($id, [$wrong[0]['id']]));
        $this->rejects(fn () => $link($id, [$wrong[1]['id']]));
        $this->rejects(fn () => $link($id, [...$lines, $lines[0]]));
        $token = (string) Str::uuid();
        $result = $link($id, $lines, $token);
        $this->assertSame($result, $link($id, array_reverse($lines), $token));
        $this->rejects(fn () => $link($other, $lines, $token));
        $this->rejects(fn () => $link($other, $lines));
        $this->rejects(fn () => $link($id, $lines));
        $state = $this->desk->directory($this->year, $this->terminal);
        $this->assertSame([$result['id'], $result['id']], array_column($state['lines'], 'match'));
        $this->assertSame($result['id'], $state['rows'][0]['match']);
        $this->rejects(fn () => $this->desk->voidBatch($this->year, $this->terminal, $state['batches'][0]['id'], 'اشتباه'));
        $this->rejects(fn () => $this->desk->unmatch($this->year, $this->terminal, $result['id'], '  '));
        $this->desk->unmatch($this->year, $this->terminal, $result['id'], 'اصلاح تطبیق');
        $this->assertNotSame($result, $link($other, $lines));
        $history = $this->desk->directory($this->year, $this->terminal)['matches'];
        $this->assertCount(2, $history);
        $this->assertTrue($history[1]['undone']);
        $this->assertSame('اصلاح تطبیق', $history[1]['reason']);
        $this->assertDatabaseCount('accounting_journals', 4);
    }

    public function test_void_keeps_history_and_allows_corrected_import_but_never_erases_fresh_matches(): void
    {
        $this->voucher($this->bank, '004', -1500);
        $rows = [$this->row('004', -1500)];
        $id = $this->import($this->bank, $rows);
        $state = $this->desk->directory($this->year, $this->bank);
        $line = $state['lines'][0]['id'];
        $batch = $state['batches'][0]['id'];
        $match = $this->desk->match($this->year, $this->bank, $id, [$line], (string) Str::uuid());
        $this->desk->unmatch($this->year, $this->bank, $match['id'], 'اشتباه');
        $this->desk->voidBatch($this->year, $this->bank, $batch, 'اصلاح گردش');
        $this->rejects(fn () => $this->desk->match($this->year, $this->bank, $id, [$line], (string) Str::uuid()));
        $state = $this->desk->directory($this->year, $this->bank);
        $this->assertEmpty($state['rows']);
        $this->assertSame('اصلاح گردش', $state['batches'][0]['voidReason']);
        $this->assertSame('004', $state['matches'][0]['reference']);
        $this->assertNotSame($id, $this->import($this->bank, $rows));
        $this->assertDatabaseCount('accounting_statement_rows', 2);
    }

    public function test_fiscal_boundary_module_and_permissions_are_rechecked_for_every_action(): void
    {
        $data = ['rows' => [$this->row('009', 500)]];
        $this->rejects(fn () => $this->desk->directory($this->year, 'terminal:99999'), 404);
        $this->rejects(fn () => $this->desk->directory($this->year + 1, $this->bank), 404);
        $this->import($this->bank, $data['rows']);
        DB::table('accounting_years')->where('id', $this->year)->update(['closed_at' => now()]);
        $this->assertFalse($this->desk->directory($this->year, $this->bank)['writable']);
        $this->rejects(fn () => $this->desk->preview($this->year, $this->bank, $data));
        $this->rejects(fn () => $this->desk->voidBatch($this->year, $this->bank, 1, 'خطا'));
        $this->actingAs(User::factory()->create()->givePermissionTo(['panel.access', 'accounting.view', 'accounting-treasury.view']));
        $actions = [
            fn () => $this->desk->preview($this->year, $this->bank, $data),
            fn () => $this->desk->import($this->year, $this->bank, $data, (string) Str::uuid(), 'x'),
            fn () => $this->desk->match($this->year, $this->bank, 1, [1], (string) Str::uuid()),
            fn () => $this->desk->unmatch($this->year, $this->bank, 1, 'اصلاح'),
            fn () => $this->desk->voidBatch($this->year, $this->bank, 1, 'اصلاح'),
        ];
        foreach ($actions as $action) {
            $this->rejects($action, 403);
        }
        config(['vira.modules.Accounting.enabled' => false]);
        foreach ([...$actions, fn () => $this->desk->directory($this->year)] as $action) {
            $this->rejects($action, 404);
        }
    }
}
