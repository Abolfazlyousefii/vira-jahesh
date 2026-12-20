<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Accounting\Actions\Ledger;
use Tests\TestCase;
use ZipArchive;

final class StatementOutputTest extends TestCase
{
    use RefreshDatabase;

    public function test_exports_retain_accounts_used_only_in_the_prior_period_and_trace_prior_cash_without_double_counting_the_opening(): void
    {
        $this->seed();
        $this->actingAs(User::factory()->create()->assignRole('owner'));
        $ledger = app(Ledger::class);
        $ledger->openYear('سال نخست', '1404/01/01', '1404/12/29');
        $year = $ledger->openYear('سال دوم', '1405/01/01', '1405/12/29');
        $ids = DB::table('accounting_accounts')->pluck('id', 'code');
        foreach ([
            ['1404/02/01', 'اجارهٔ قبلی', 6001, 1101, 900],
            ['1405/02/01', 'آوردهٔ نقدی', 1101, 3001, 2200],
            ['1405/03/01', 'پرداخت حمل', 6002, 1101, 400],
        ] as [$date, $label, $debit, $credit, $amount]) {
            $draft = $ledger->save(null, (string) Str::uuid(), 0, $date, $label, [
                ['account_id' => $ids[$debit], 'debit' => $amount],
                ['account_id' => $ids[$credit], 'credit' => $amount],
            ]);
            $ledger->post($draft->id, $draft->version);
        }

        $url = '/panel/accounting/statements/';
        $query = '?report=income&year='.$year.'&compare=1';
        $this->get($url.'print'.$query)->assertOk()->assertSeeInOrder(['سال دوم', 'سال نخست'])
            ->assertSee('افتتاحیه')->assertSee('اجاره')->assertSee('حمل و ارسال')->assertSee('-400')->assertSee('-900');
        $download = $this->get($url.'xlsx'.$query)->assertDownload('income.xlsx');
        $path = tempnam(sys_get_temp_dir(), 'vira-comparison-');
        $zip = new ZipArchive;
        try {
            file_put_contents($path, $download->streamedContent());
            $this->assertTrue($zip->open($path) === true);
            $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
            $zip->close();
            $xml = simplexml_load_string($sheet);
            $xml->registerXPathNamespace('x', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
            $rent = $xml->xpath('//x:row[x:c[2]/x:is/x:t="6001"]/x:c/x:v');
            $this->assertSame(['0', '900'], array_map('strval', $rent));
            $this->assertStringContainsString('<v>-400</v>', $sheet);
            $this->assertStringContainsString('<v>-900</v>', $sheet);
        } finally {
            unlink($path);
        }
        $this->get($url.'print?report=balance&year='.$year.'&compare=1')->assertOk()
            ->assertSee('اختلاف ترازنامه')->assertSee('1,800')->assertSee('-900');
        $this->get($url.'print?report=cash&year='.$year.'&compare=1')->assertOk()
            ->assertSee('سال پیشین')->assertSee('آوردهٔ نقدی')->assertSee('اجارهٔ قبلی')->assertSee('1,800')->assertSee('-900');
        $this->get($url.'print?report=cash&year='.$year.'&from=1405/03/01')->assertOk()
            ->assertSee('آوردهٔ نقدی')->assertSee('گردش پیش از ابتدای بازه')->assertSee('پرداخت حمل')
            ->assertSee('2,200')->assertSee('1,800')->assertSee('-400')->assertDontSee('اجارهٔ قبلی');
    }
}
