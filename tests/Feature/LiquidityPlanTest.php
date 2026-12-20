<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Actions\ChartWorkspace;
use Modules\Accounting\Actions\ChequeBook;
use Modules\Accounting\Actions\Ledger;
use Modules\Accounting\Actions\LiquidityPlan;
use Modules\Accounting\Actions\Treasury;
use Modules\Core\Models\Party;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class LiquidityPlanTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private int $year;

    private int $party;

    private int $bank;

    private LiquidityPlan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-10-25 21:15:00', 'UTC'));
        $this->seed();
        $this->actingAs($this->owner = User::factory()->create()->assignRole('owner'));
        $this->year = app(Ledger::class)->openYear('سال آزمون', '1405/01/01', '1405/12/29');
        $this->party = Party::create(['name' => 'شخص نمونه', 'kind' => 'legal'])->id;
        $this->bank = $this->dimension('bank', '8101');
        $this->plan = app(LiquidityPlan::class);
    }

    private function dimension(string $kind, string $code): int
    {
        return DB::table('accounting_dimensions')->insertGetId(['book_id' => 1, 'code' => $code, 'name' => 'حساب نمونه '.$code, 'type' => 'detail', 'detail_groups' => json_encode([$kind])]);
    }

    private function date(int $offset = 0): string
    {
        return Ledger::jalali(now('Asia/Tehran')->addDays($offset)->toDateString());
    }

    private function data(array $changes = []): array
    {
        return $changes + ['kind' => 'out', 'date' => $this->date(1), 'amount' => '۱٬۵۰۰', 'title' => 'اجارهٔ انبار', 'reason' => 'بر اساس توافق اجاره'];
    }

    private function rejected(callable $action, ?int $status = null): void
    {
        try {
            $action();
            $this->fail('Expected operation to be rejected');
        } catch (ValidationException $e) {
            $this->assertNull($status);
            $this->assertNotEmpty($e->errors());
        } catch (HttpException $e) {
            $this->assertSame($status, $e->getStatusCode());
        }
    }

    private function cheque(string $kind, int $offset, int $amount, string $purpose = 'trade', ?string $step = null): object
    {
        $book = app(ChequeBook::class);
        $date = $this->date(-20);
        $cheque = $book->register(['kind' => $kind, 'purpose' => $purpose, 'party' => $this->party,
            'amount' => $amount, 'serial' => (string) $amount, 'series' => '112', 'bank' => 'بانک نمونه',
            'branch' => 'شعبه یک', 'issuer' => 'صادرکننده', 'format' => 'classic', 'date' => $date, 'issued' => $date,
            'due' => $this->date($offset), 'location' => 'صندوق', 'account' => $kind === 'out' ? $this->bank : null], (string) Str::uuid());
        if ($step === 'pending') {
            return $cheque;
        }
        foreach (array_filter(['approve', $step]) as $op) {
            $data = ['date' => $this->date(), 'reference' => 'مرجع '.$amount, 'note' => 'تأیید برگه',
                'account' => ChequeBook::needsBank($cheque, $op) ? $this->bank : null,
                'recipient' => $op === 'endorse' ? Party::create(['name' => 'گیرنده', 'kind' => 'legal'])->id : null];
            $preview = $book->plan($cheque->id, $cheque->version, $op, $data);
            $cheque = $book->commit($cheque->id, $cheque->version, $op, $data, (string) Str::uuid(), $preview->digest);
        }

        return $cheque;
    }

    public function test_cash_and_bank_through_today_exclude_terminal_future_drafts_and_non_cash_cheques(): void
    {
        $desk = app(Treasury::class);
        $terminal = $this->dimension('terminal', '8102');
        foreach ([0, 1, 2] as $i) {
            $data = ['kind' => 'receipt', 'date' => $this->date($i === 1 ? 1 : 0), 'party' => $this->party,
                'description' => 'برگه آزمون', 'lines' => [
                    ['method' => 'cash', 'amount' => 1000],
                    ['method' => 'bank', 'detail' => $this->bank, 'amount' => 2000, 'tracking' => '91'.$i],
                    ['method' => 'terminal', 'detail' => $terminal, 'amount' => 3000, 'tracking' => '92'.$i],
                ]];
            $preview = $desk->plan($this->year, $data);
            $desk->save($this->year, $data, (string) Str::uuid(), 0, $i === 2 ? null : $preview->digest);
        }
        $this->cheque('in', 0, 150, step: 'clear');
        $this->cheque('in', 0, 160, step: 'pending');
        $this->cheque('in', 1, 170, step: 'endorse');
        $this->cheque('out', 2, 180, 'guarantee');
        $this->cheque('in', -1, 190);
        $this->cheque('out', -2, 210);
        $this->cheque('in', 2, 310, step: 'deposit');
        $this->cheque('in', 2, 90);
        $this->cheque('out', 1, 3400);
        $this->cheque('out', 7, 1000);
        $report = $this->plan->directory(0, 7);
        $this->assertSame('2026-10-26', Ledger::parseDate($report['today'], 'date'));
        $this->assertSame($this->date(6), $report['until']);
        $this->assertSame([1000, 2150, 3000, 3150], [$report['cash'], $report['bank'], $report['terminal'], $report['opening']]);
        $this->assertSame([190, 210], [$report['overdueIn'], $report['overdueOut']]);
        $this->assertSame([400, 3400, 150, 250], [$report['incoming'], $report['outgoing'], $report['closing'], $report['shortage']]);
        $this->assertSame([-250, 150], array_column($report['daily'], 'balance'));
        $this->assertCount(5, $report['rows']);
        $this->assertSame(4400, $this->plan->directory($this->year, 30)['outgoing']);
        $this->assertSame(6000, (int) $desk->balances($this->year)->where('method', 'terminal')->sum('balance'));
    }

    public function test_planning_is_retry_safe_has_explanations_and_never_posts_or_pays(): void
    {
        $idempotency = (string) Str::uuid();
        $record = $this->plan->create($this->year, $this->data(), $idempotency);
        $this->assertSame($record, $this->plan->create($this->year, $this->data(['amount' => 1500]), $idempotency));
        $this->rejected(fn () => $this->plan->create($this->year, $this->data(['amount' => 2000]), $idempotency));
        $this->rejected(fn () => $this->plan->create($this->year, $this->data(), (string) Str::uuid()));
        $second = $this->plan->create($this->year, $this->data(['kind' => 'in', 'amount' => 800, 'date' => $this->date(89)]), (string) Str::uuid());
        $this->assertSame(0, $this->plan->directory($this->year)['incoming']);
        $this->assertSame(-700, $this->plan->directory($this->year, 90)['closing']);
        $this->rejected(fn () => $this->plan->finish($this->year, $record['id'], 'done', ''));
        $this->rejected(fn () => $this->plan->finish($this->year, $record['id'], 'unknown', 'نمونه'));
        $this->travel(2)->days();
        $this->assertSame(1500, $this->plan->directory($this->year)['overdueOut']);
        $closed = $this->plan->finish($this->year, $record['id'], 'done', 'ثبت جداگانه در خزانه');
        $this->assertSame($closed, $this->plan->finish($this->year, $record['id'], 'done', 'ثبت جداگانه در خزانه'));
        $this->rejected(fn () => $this->plan->finish($this->year, $record['id'], 'cancelled', 'اصلاح مجدد'));
        $this->plan->finish($this->year, $second['id'], 'cancelled', 'لغو برنامه');
        $report = $this->plan->directory($this->year, 90);
        $this->assertSame([], $report['rows']);
        $this->assertSame(0, $report['closing']);
        $this->assertCount(2, $report['history']);
        $done = collect($report['history'])->firstWhere('id', $record['id']);
        $this->assertSame('ثبت جداگانه در خزانه', $done['finishReason']);
        $this->assertSame($this->date(), $done['finished']);
        $this->assertDatabaseCount('accounting_journals', 0);
        $this->assertDatabaseCount('accounting_vouchers', 0);
    }

    public function test_prior_default_bank_and_unassigned_bank_lines_stay_in_the_book_balance(): void
    {
        $desk = app(Treasury::class);
        $chart = app(ChartWorkspace::class);
        $state = $chart->read();
        $defaults = array_column($state['defaults'], 'code', 'key');
        $state = $chart->change('leaf', $state['revision'], ['code' => '1109', 'parent' => '11', 'name' => 'بانک شعبه',
            'nature' => 'debit', 'detail' => 'required', 'groups' => ['bank']]);
        $state = $chart->change('defaults', $state['revision'], ['bank' => '1109'] + $defaults);
        $data = ['kind' => 'receipt', 'date' => $this->date(), 'party' => $this->party, 'description' => 'واریز',
            'lines' => [['method' => 'bank', 'detail' => $this->bank, 'amount' => 1300, 'tracking' => '5300']]];
        $preview = $desk->plan($this->year, $data);
        $desk->save($this->year, $data, (string) Str::uuid(), 0, $preview->digest);
        $chart->change('defaults', $state['revision'], $defaults);
        $this->assertSame(1300, $this->plan->directory($this->year)['bank']);
        $this->assertSame('bank', $desk->fundCodes()[1109]);
        $ledger = app(Ledger::class);
        $accounts = DB::table('accounting_accounts')->where('book_id', 1)->pluck('id', 'code');
        $draft = $ledger->save(null, (string) Str::uuid(), 0, $this->date(), 'گردش بدون تفصیلی', [
            ['account_id' => $accounts['1102'], 'debit' => 100, 'credit' => 0],
            ['account_id' => $accounts['1101'], 'credit' => 100, 'debit' => 0],
        ]);
        $ledger->post($draft->id, $draft->version);
        $report = $this->plan->directory($this->year);
        $this->assertSame([1400, -100, 1300], [$report['bank'], $report['cash'], $report['opening']]);
        $this->assertStringContainsString('بدون تفصیلی', $report['message']);
        app(Ledger::class)->openYear('دوره بعد', '1406/01/01', '1406/12/29');
        $this->travelTo(Carbon::parse('2027-03-22 10:00:00', 'UTC'));
        $report = $this->plan->directory(0);
        $this->assertSame(0, $report['opening']);
        $this->assertStringContainsString('افتتاحیه', $report['message']);
    }

    public function test_validation_uses_real_calendar_and_open_current_year_but_keeps_future_plans_across_year_end(): void
    {
        foreach ([['kind' => 'cheque'], ['date' => '1405/13/01'], ['date' => $this->date(90)], ['date' => $this->date(-1)],
            ['amount' => 0], ['amount' => 1.5], ['amount' => '1,00'], ['amount' => Ledger::MAX_AMOUNT + 1], ['title' => ' '], ['reason' => ' ']] as $changes) {
            $this->rejected(fn () => $this->plan->create($this->year, $this->data($changes), (string) Str::uuid()));
        }
        $this->rejected(fn () => $this->plan->create($this->year, $this->data(), 'wrong'));
        $this->rejected(fn () => $this->plan->directory($this->year, 1));
        $this->rejected(fn () => $this->plan->directory(123456), 404);
        $next = app(Ledger::class)->openYear('آینده', '1406/01/01', '1406/12/29');
        $this->assertFalse($this->plan->directory($next)['available']);
        $this->assertNull($this->plan->directory($next)['opening']);
        $this->rejected(fn () => $this->plan->create($next, $this->data(), (string) Str::uuid()));
        $this->travelTo(Carbon::parse('2027-03-19 10:00:00', 'UTC'));
        $entry = $this->plan->create($this->year, $this->data(['date' => '1406/01/02']), (string) Str::uuid());
        $this->travel(2)->days();
        $this->assertSame(1500, $this->plan->directory($next)['outgoing']);
        $this->rejected(fn () => $this->plan->finish($this->year, $entry['id'], 'done', 'بدون ثبت مالی'));
        app(Ledger::class)->closeYear($next, 'بستن سال خالی');
        $this->assertFalse($this->plan->directory($next)['available']);
        $this->rejected(fn () => $this->plan->create($next, $this->data(), (string) Str::uuid()));
    }

    public function test_read_and_manage_grants_are_separate_and_cheques_are_never_disclosed_without_permission(): void
    {
        $this->cheque('in', 1, 555);
        $entry = $this->plan->create($this->year, $this->data(), (string) Str::uuid());
        $viewer = User::factory()->create()->givePermissionTo(['panel.access', 'accounting.view', 'accounting-treasury.view']);
        $this->actingAs($viewer);
        $data = $this->plan->directory($this->year);
        $this->assertFalse($data['canWrite']);
        $this->assertFalse($data['canCheques']);
        $this->assertSame(0, $data['incoming']);
        $this->assertSame(['plan'], array_column($data['rows'], 'source'));
        $this->rejected(fn () => $this->plan->create($this->year, $this->data(), (string) Str::uuid()), 403);
        $this->rejected(fn () => $this->plan->finish($this->year, $entry['id'], 'done', 'اتمام'), 403);
        $this->actingAs(User::factory()->create()->givePermissionTo(['panel.access', 'accounting.view']));
        $this->rejected(fn () => $this->plan->directory($this->year), 403);
        $this->actingAs($this->owner);
        config(['vira.modules.Accounting.enabled' => false]);
        $this->rejected(fn () => $this->plan->directory($this->year), 404);
        $this->rejected(fn () => $this->plan->create($this->year, $this->data(), (string) Str::uuid()), 404);
        $this->rejected(fn () => $this->plan->finish($this->year, $entry['id'], 'done', 'اتمام'), 404);
    }
}
