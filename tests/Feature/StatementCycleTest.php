<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Accounting\Actions\CashFlowStatement;
use Modules\Accounting\Actions\FinancialPosition;
use Modules\Accounting\Actions\FiscalClosing;
use Modules\Accounting\Actions\Ledger;
use Modules\Accounting\Actions\PartyLedgerReport;
use Modules\Accounting\Actions\Treasury;
use Modules\Core\Models\Party;
use Tests\TestCase;

final class StatementCycleTest extends TestCase
{
    use RefreshDatabase;

    private array $accounts;

    private array $parties;

    private array $details;

    private function journal(string $date, string $description, int $debit, int $credit, int $amount): int
    {
        $ledger = app(Ledger::class);
        $line = fn (int $code) => [
            'account_id' => $this->accounts[$code], 'party_id' => $this->parties[$code] ?? null,
            'detail_id' => $this->details[$code] ?? null,
        ];
        $draft = $ledger->save(null, (string) Str::uuid(), 0, $date, $description, [
            $line($debit) + ['debit' => $amount], $line($credit) + ['credit' => $amount],
        ]);

        return $ledger->post($draft->id, $draft->version)->id;
    }

    private function voucher(int $year, string $date, string $kind, array $lines): int
    {
        $desk = app(Treasury::class);
        $form = ['kind' => $kind, 'date' => $date, 'description' => 'تسویه حساب تجاری',
            'party' => $this->parties[$kind === 'receipt' ? 1201 : 2101], 'lines' => $lines];
        $plan = $desk->plan($year, $form);

        return $desk->save($year, $form, (string) Str::uuid(), 0, $plan->digest)->journal_id;
    }

    public function test_statements_trace_real_vouchers_and_survive_closing_and_next_year_settlement(): void
    {
        $this->seed();
        $this->actingAs(User::factory()->create()->assignRole('owner'));
        $ledger = app(Ledger::class);
        $calendar = app(PartyLedgerReport::class);
        $year = $ledger->openYear('دورهٔ مالی فروشگاه', '1404/01/01', '1404/12/29');
        $next = $ledger->openYear('دورهٔ بعدی فروشگاه', '1405/01/01', '1405/12/29');
        $this->accounts = DB::table('accounting_accounts')->pluck('id', 'code')->all();
        $this->parties = [
            1201 => Party::create(['name' => 'خریدار نمونه', 'kind' => 'legal'])->id,
            2101 => Party::create(['name' => 'تأمین‌کننده نمونه', 'kind' => 'legal'])->id,
        ];
        foreach ([1102 => 'bank', 1103 => 'terminal'] as $code => $method) {
            $this->details[$code] = DB::table('accounting_dimensions')->insertGetId([
                'book_id' => 1, 'code' => (string) $code, 'type' => 'detail',
                'name' => $code === 1102 ? 'بانک نمونه' : 'پایانه نمونه', 'detail_groups' => json_encode([$method]),
            ]);
        }

        $capital = $this->journal('1404/01/01', 'آورده نقدی', 1101, 3001, 10_000_000);
        $this->journal('1404/02/03', 'خرید اعتباری', 1301, 2101, 6_000_000);
        $sale = $this->journal('1404/03/15', 'فروش اعتباری', 1201, 4001, 8_000_000);
        $this->journal('1404/03/15', 'بهای خروج', 5001, 1301, 5_000_000);
        $this->journal('1404/04/12', 'تخفیف فروش', 4002, 1201, 500_000);
        $receipt = $this->voucher($year, '1404/05/01', 'receipt', [
            ['method' => 'cash', 'amount' => '4000000'],
            ['method' => 'bank', 'amount' => '1000000', 'detail' => $this->details[1102], 'tracking' => '3278'],
            ['method' => 'terminal', 'amount' => '700000', 'detail' => $this->details[1103], 'tracking' => '5312'],
        ]);
        $payment = $this->voucher($year, '1404/06/05', 'payment', [['method' => 'cash', 'amount' => '3000000']]);
        $error = $this->journal('1404/08/05', 'اجاره', 6001, 1101, 500_000);
        $reversal = $ledger->reverse($error, '1404/08/06', 'اصلاح مبلغ اجاره')->id;
        $rent = $this->journal('1404/08/06', 'اجاره اصلاح‌شده', 6001, 1101, 400_000);
        $transfer = $this->journal('1404/12/29', 'واریز از صندوق به بانک', 1102, 1101, 2_000_000);

        $closing = app(FiscalClosing::class)->inspect($year, $this->accounts[3002]);
        $this->assertSame([], $closing->blocks);
        $this->assertSame(2_100_000, $closing->result);
        $position = app(FinancialPosition::class);
        $cash = app(CashFlowStatement::class);

        // A date cut between the rent entry and its correction must still show the original cost.
        $day = $calendar->period($year, '1404/08/05', '1404/08/05');
        $asOf = $position->report($day);
        $this->assertSame(-500_000, $asOf['profit']);
        $this->assertSame(2_000_000, $asOf['earnings']);
        $this->assertSame(15_000_000, $asOf['asset']);
        $this->assertSame(0, $asOf['difference']);
        $dayCash = $cash->report($day);
        $this->assertSame(12_000_000, $dayCash['opening']);
        $this->assertSame(11_500_000, $dayCash['closing']);
        $this->assertSame(-500_000, array_sum(array_column($dayCash['groups'], 'net')));

        foreach (['before', 'after'] as $stage) {
            if ($stage === 'after') {
                $rollover = $ledger->rollover($year, $closing->equityId, $closing->digest, 'تطبیق صورت‌های مالی فروشگاه');
                $this->assertTrue($ledger->trial($year)->every(fn ($line) => $line->balance === 0));
            }
            $scope = $calendar->period($year);
            $statement = $position->report($scope);
            foreach ([
                'revenue' => 7_500_000, 'cost' => 5_000_000, 'gross' => 2_500_000, 'expense' => 400_000,
                'profit' => 2_100_000, 'asset' => 15_100_000, 'liability' => 3_000_000, 'equity' => 10_000_000,
                'earnings' => 2_100_000, 'difference' => 0,
            ] as $field => $value) {
                $this->assertSame($value, $statement[$field], "$stage closing: $field");
            }
            $this->assertSame([$sale => 8_000_000], array_column($position->trace($scope, 'revenue', $this->accounts[4001]), 'amount', 'journal'));
            $expenses = array_column($position->trace($scope, 'expense', $this->accounts[6001]), 'amount', 'journal');
            ksort($expenses);
            $this->assertSame([$error => 500_000, $reversal => -500_000, $rent => 400_000], $expenses);
            $this->assertSame([$receipt => 700_000], array_column($position->trace($scope, 'asset', $this->accounts[1103]), 'amount', 'journal'));

            $flows = $cash->report($scope);
            $this->assertSame(0, $flows['opening']);
            $this->assertSame(11_600_000, $flows['closing']);
            $this->assertSame(0, $flows['difference']);
            $this->assertSame(10_000_000, $flows['groups']['financing']['net']);
            $this->assertSame(1_600_000, $flows['groups']['operating']['net']);
            $byJournal = collect($flows['groups'])->pluck('rows')->flatten(1)->sortBy('journal');
            $this->assertSame([
                $capital => 10_000_000, $receipt => 5_000_000, $payment => -3_000_000, $error => -500_000,
                $reversal => 500_000, $rent => -400_000, $transfer => 0,
            ], $byJournal->pluck('amount', 'journal')->all());
            $this->assertCount(7, $byJournal);
            $this->assertSame([$transfer], array_column($flows['groups']['transfer']['rows'], 'journal'));
            $this->assertSame(11_600_000, array_sum(array_column($flows['groups'], 'net')));
        }

        // The carried balance is not a new sale or a cash inflow. Terminal funds become cash only on settlement.
        $settlement = $this->journal('1405/01/02', 'تسویه کارت‌خوان', 1102, 1103, 700_000);
        $this->voucher($next, '1405/01/03', 'receipt', [['method' => 'cash', 'amount' => '1800000']]);
        $this->voucher($next, '1405/01/04', 'payment', [['method' => 'cash', 'amount' => '3000000']]);
        $this->journal('1405/01/05', 'اجاره ابتدای سال', 6001, 1101, 300_000);
        $scope = $calendar->period($next);
        $statement = $position->report($scope);
        $this->assertSame([$rollover->opening_id => 2_100_000], array_column($position->trace($scope, 'equity', $this->accounts[3002]), 'amount', 'journal'));
        $this->assertSame(0, $statement['revenue']);
        $this->assertSame(-300_000, $statement['profit']);
        $this->assertSame(12_100_000, $statement['equity']);
        $this->assertSame(11_800_000, $statement['asset']);
        $this->assertSame(0, $statement['liability']);
        $this->assertSame(0, $statement['difference']);
        $flows = $cash->report($scope);
        $this->assertSame(11_600_000, $flows['opening']);
        $this->assertSame([$rollover->opening_id => 11_600_000], array_column($flows['openingRows'], 'amount', 'journal'));
        $this->assertSame(10_800_000, $flows['closing']);
        $this->assertSame(0, $flows['difference']);
        $this->assertSame(-800_000, array_sum(array_column($flows['groups'], 'net')));
        $this->assertSame(700_000, collect($flows['groups'])->pluck('rows')->flatten(1)->firstWhere('journal', $settlement)['amount']);
    }
}
