<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Actions\Ledger;
use Modules\Accounting\Actions\StatementReader;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class StatementReaderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAs(User::factory()->create()->assignRole('owner'));
    }

    public function test_csv_preserves_tracking_and_quotes_and_converts_rials_exactly(): void
    {
        $csv = "\xEF\xBB\xBFتاریخ,واریز,برداشت,شماره پیگیری,شرح\r\n"
            ."۱۴۰۵/۰۹/۲۰,\"۱,۲۳۰\",,٠٠١۴,\"تسویه, \"\"اول\"\"\"\r\n"
            ."١٤٠٥/٠٩/٢١,۰,۲٬۰۰۰,۰۰۰۰,کارمزد\r\n";

        $this->assertSame([
            ['date' => '1405/09/20', 'amount' => 123, 'reference' => '0014', 'description' => 'تسویه, "اول"'],
            ['date' => '1405/09/21', 'amount' => -200, 'reference' => '0000', 'description' => 'کارمزد'],
        ], app(StatementReader::class)->read($csv, 'rial'));
    }

    public function test_spreadsheet_and_short_input_accept_blank_opposite_side_and_maximum_amount(): void
    {
        $reader = app(StatementReader::class);
        $rows = $reader->read("تاریخ\tواریز\tبرداشت\tشماره پیگیری\n۱۴۰۵/۰۱/۰۱\t\t1,100\t00012\n1405/01/02\t20\t\t00013", 'toman');
        $this->assertSame([-1100, 20], array_column($rows, 'amount'));
        $this->assertSame(['00012', '00013'], array_column($rows, 'reference'));
        $this->assertSame([['date' => '1405/09/20', 'amount' => Ledger::MAX_AMOUNT, 'reference' => '', 'description' => '']],
            $reader->read('1405/09/20,'.Ledger::MAX_AMOUNT.'0,', 'rial'));
        $this->assertCount(500, $reader->read("تاریخ,واریز,برداشت\n".str_repeat("1405/09/20,0,1\n", 500), 'toman'));
    }

    public function test_invalid_rows_and_units_fail_the_entire_input_in_persian(): void
    {
        $reader = app(StatementReader::class);
        $examples = [
            '', "\xFF", "1405/09/20,10,\0", 'تاریخ,واریز,برداشت', "تاریخ,برداشت,واریز\n1405/09/20,50,",
            '1405/12/31,10,', '1405/09/20,1', '1405/09/20,1,1', '1405/09/20,0,0', '1405/09/20,,',
            '1405/09/20,1.0,', '1405/09/20,-20,', '1405/09/20,1e5,', '1405/09/20,"1,22",',
            '1405/09/20,10000000000001,', '1405/09/20,99999999999999999999999999999999,0',
            '1405/09/20,10,,000,"شرح', '1405/09/20,10,,000,"شرح"متن', '1405/09/20,10,,000,شرح,ستون',
            "تاریخ,واریز,برداشت\n1405/09/20,10,0\n1405/09/20,,1,234",
            "1405/09/20,10,0\n1405/09/21\t\t300", "1405/09/20,10,0\n1405/09/21,0,۰",
            '1405/09/20,10,,'.str_repeat('۱', 101), '1405/09/20,10,,0,'.str_repeat('ن', 256),
            str_repeat("1405/09/20,10,\n", 501), str_repeat(' ', 524288).'1405/09/20,10,',
        ];
        foreach ($examples as $text) {
            try {
                $reader->read($text, 'toman');
                $this->fail('Invalid statement accepted: '.substr($text, 0, 64));
            } catch (ValidationException $e) {
                $this->assertMatchesRegularExpression('/\p{Arabic}/u', $e->errors()['statement'][0]);
            }
        }
        foreach (['rial' => 'statement', 'invalid' => 'unit'] as $unit => $key) {
            try {
                $reader->read("1405/09/20,20,\n1405/09/21,0,11", $unit);
                $this->fail('Invalid currency conversion accepted.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey($key, $e->errors());
                if ($unit === 'rial') {
                    $this->assertStringContainsString('۲', $e->errors()[$key][0]);
                }
            }
        }
    }

    public function test_read_checks_access_and_module_before_input_validation(): void
    {
        $reader = app(StatementReader::class);
        $user = User::factory()->create()->givePermissionTo(['panel.access', 'accounting.view', 'accounting-treasury.view']);
        $this->actingAs($user);
        foreach ([403, 404] as $expected) {
            config(['vira.modules.Accounting.enabled' => $expected === 403]);
            try {
                $reader->read('', 'unknown');
                $this->fail('Access was not checked.');
            } catch (HttpException $e) {
                $this->assertSame($expected, $e->getStatusCode());
            }
        }
    }
}
