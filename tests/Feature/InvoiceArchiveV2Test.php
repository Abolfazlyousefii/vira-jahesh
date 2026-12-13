<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Modules\Core\Models\Employee;
use Modules\Inventory\Models\Warehouse;
use Modules\Sales\Actions\InvoiceArchiveReport;
use Modules\Sales\Actions\InvoiceArchiveWorkbook;
use Modules\Sales\Livewire\SalesPage;
use Modules\Sales\Models\Sale;
use Tests\TestCase;

class InvoiceArchiveV2Test extends TestCase
{
    use RefreshDatabase;

    private function setupOwner(): User
    {
        $this->seed();
        $user = User::factory()->create();
        $user->assignRole('owner');
        $this->actingAs($user);

        return $user;
    }

    private function invoice(User $user, string $customer = 'مشتری آزمون'): Sale
    {
        return Sale::create(['request_token' => (string) Str::uuid(), 'request_hash' => str_repeat('b', 64), 'user_id' => $user->id,
            'warehouse_id' => Warehouse::firstOrCreate(['name' => 'انبار آزمون'])->id, 'customer_name' => $customer,
            'channel' => 'direct', 'payment_method' => 'cash', 'total_toman' => 125000]);
    }

    public function test_display_number_starts_at_00001_preserves_ids_and_is_searchable(): void
    {
        $user = $this->setupOwner();
        $sale = $this->invoice($user);
        $this->assertSame('00001', $sale->invoice_number);
        $this->assertSame(1, $sale->id);
        $this->assertSame(4001, Sale::idForInvoiceNumber('04001'));
        $this->assertSame('100000', Sale::invoiceNumberFor(100000));
        Livewire::test(SalesPage::class)->set('invoiceSearch', '۰۰۰۰۱')
            ->assertViewHas('sales', fn ($sales) => $sales->total() === 1 && $sales->first()->id === $sale->id)
            ->set('invoiceSearch', '۴۰۰۱')
            ->assertViewHas('sales', fn ($sales) => $sales->total() === 1 && $sales->first()->id === $sale->id);
    }

    public function test_incremental_list_keeps_order_and_filters_reset_loaded_count(): void
    {
        $user = $this->setupOwner();
        for ($i = 0; $i < 45; $i++) {
            $this->invoice($user, 'مشتری '.$i);
        }
        Livewire::test(SalesPage::class)->assertViewHas('sales', fn ($sales) => $sales->count() === 20 && $sales->total() === 45)
            ->call('loadMoreInvoices')->assertViewHas('sales', fn ($sales) => $sales->count() === 40 && $sales->first()->id === 45)
            ->set('invoiceSearch', '4001')->assertSet('invoiceLimit', 20)
            ->assertViewHas('sales', fn ($sales) => $sales->count() === 1);
    }

    public function test_detail_print_and_excel_use_real_values_and_preserve_scope(): void
    {
        $user = $this->setupOwner();
        $sale = $this->invoice($user, '=FORMULA');
        $this->get('/panel/sales/'.$sale->id)->assertOk()->assertSee('00001')->assertSee($user->name)->assertSee('دریافت‌شده');
        $response = $this->get('/panel/sales/'.$sale->id.'/print')->assertOk();
        $response->assertSee('00001')->assertSee('125,000')->assertSee('چاپ فاکتور')
            ->assertDontSee('رسید حرارتی')->assertDontSee('جمع‌وجور A5')->assertDontSee('print-color-adjust:exact')
            ->assertHeader('Cache-Control', 'no-store, private');
        foreach (['a4', 'a5', 'thermal', 'items', 'invalid'] as $layout) {
            $this->get('/panel/sales/'.$sale->id.'/print?layout='.$layout)->assertRedirect('/panel/sales/'.$sale->id.'/print');
        }
        $export = $this->get('/panel/sales/export?invoiceSearch=4001')->assertOk()->assertDownload();
        $export->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $path = tempnam(sys_get_temp_dir(), 'vira-test-');
        file_put_contents($path, $export->streamedContent());
        $zip = new \ZipArchive;
        try {
            $this->assertTrue($zip->open($path));
            $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
            foreach (['[Content_Types].xml', '_rels/.rels', 'xl/workbook.xml', 'xl/_rels/workbook.xml.rels', 'xl/styles.xml', 'xl/worksheets/sheet1.xml'] as $part) {
                $document = new \DOMDocument;
                $this->assertTrue($document->loadXML($zip->getFromName($part)));
            }
            $this->assertStringContainsString('=FORMULA', $xml);
            $this->assertStringContainsString('>00001<', $xml);
            $this->assertStringContainsString('t="inlineStr"', $xml);
            $this->assertStringNotContainsString('<f>', $xml);
            $this->assertStringContainsString('<v>125000</v>', $xml);
            $this->assertStringContainsString('rightToLeft="1"', $xml);
        } finally {
            $zip->close();
            unlink($path);
        }
        $this->get('/panel/sales/print-list?invoiceSearch=4001')->assertOk()
            ->assertSee('چاپ لیست فاکتورها')->assertSee('=FORMULA')->assertSee('125,000')
            ->assertHeader('Cache-Control', 'no-store, private');
        $viewer = User::factory()->create();
        $viewer->givePermissionTo(['panel.access', 'sales.view']);
        $this->actingAs($viewer)->get('/panel/sales/export')->assertForbidden();
        $this->get('/panel/sales/print-list')->assertForbidden();
        config(['vira.modules.Sales.enabled' => false]);
        $this->get('/panel/sales/'.$sale->id)->assertNotFound();
        $this->get('/panel/sales/'.$sale->id.'/print')->assertNotFound();
        $this->get('/panel/sales/export')->assertNotFound();
        $this->get('/panel/sales/print-list')->assertNotFound();
    }

    public function test_read_only_viewer_cannot_mutate_returns_and_seller_cannot_print_hidden_invoice(): void
    {
        $user = $this->setupOwner();
        $sale = $this->invoice($user);
        $this->post('/logout');
        $this->get('/panel/sales/'.$sale->id)->assertRedirect('/login');
        $viewer = User::factory()->create();
        $this->actingAs($viewer)->get('/panel/sales/'.$sale->id.'/print')->assertForbidden();
        $viewer->givePermissionTo(['panel.access', 'sales.view']);
        Employee::create(['user_id' => $viewer->id, 'name' => 'فروشنده آزمون', 'position_title' => 'فروشنده', 'is_active' => true]);
        Livewire::test(SalesPage::class)->call('sortInvoices', 'amount')
            ->assertViewHas('sales', fn ($sales) => $sales->total() === 0);
        $this->get('/panel/sales/'.$sale->id.'/print')->assertNotFound();
        $this->get('/panel/sales/'.$sale->id)->assertNotFound();
        $this->get('/panel/sales/print-list')->assertForbidden();
        $viewer->givePermissionTo('sales.manage');
        $this->get('/panel/sales/print-list')->assertOk()->assertDontSee($sale->customer_name);
        $path = app(InvoiceArchiveWorkbook::class)->create(
            app(InvoiceArchiveReport::class)->query(request())
        );
        $zip = new \ZipArchive;
        try {
            $zip->open($path);
            $this->assertStringNotContainsString($sale->customer_name, $zip->getFromName('xl/worksheets/sheet1.xml'));
        } finally {
            $zip->close();
            unlink($path);
        }
    }

    public function test_excel_and_print_include_all_filtered_rows_not_only_the_loaded_page(): void
    {
        $user = $this->setupOwner();
        for ($i = 0; $i < 25; $i++) {
            $this->invoice($user, 'مشتری گزارش '.$i);
        }
        $this->invoice($user, 'مشتری خارج فیلتر');
        $request = Request::create('/panel/sales/export', 'GET', ['invoiceSearch' => 'مشتری گزارش']);
        $path = app(InvoiceArchiveWorkbook::class)->create(
            app(InvoiceArchiveReport::class)->query($request)
        );
        $zip = new \ZipArchive;
        try {
            $zip->open($path);
            $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
            $this->assertSame(26, substr_count($xml, '<row '));
            $this->assertStringNotContainsString('مشتری خارج فیلتر', $xml);
        } finally {
            $zip->close();
            unlink($path);
        }
        $this->get('/panel/sales/print-list?invoiceSearch='.urlencode('مشتری گزارش'))->assertOk()
            ->assertSee('مشتری گزارش 24')->assertDontSee('مشتری خارج فیلتر');
    }

    public function test_clicking_archive_columns_toggles_stable_server_order_and_report_order(): void
    {
        $owner = $this->setupOwner();
        $owner->forceFill(['name' => 'Zed'])->save();
        $seller = User::factory()->create(['name' => 'Ada']);
        $a = $this->invoice($owner, 'Alpha');
        $a->forceFill(['total_toman' => 300, 'created_at' => now()->subDays(2)])->save();
        $b = $this->invoice($seller, 'Beta');
        $b->forceFill(['total_toman' => 100, 'created_at' => now()])->save();
        $c = $this->invoice($seller, 'Alpha');
        $c->forceFill(['total_toman' => 100, 'created_at' => now()->subDay()])->save();
        $expected = ['number' => [$a->id, $b->id, $c->id], 'customer' => [$a->id, $c->id, $b->id],
            'seller' => [$b->id, $c->id, $a->id], 'amount' => [$b->id, $c->id, $a->id], 'date' => [$a->id, $c->id, $b->id]];
        $page = Livewire::test(SalesPage::class);
        foreach ($expected as $column => $ids) {
            $page->call('sortInvoices', $column)->assertSet('invoiceLimit', 20)
                ->assertViewHas('sales', fn ($sales) => $sales->pluck('id')->all() === $ids)
                ->call('loadMoreInvoices')->call('sortInvoices', $column)->assertSet('invoiceLimit', 20)
                ->assertViewHas('sales', fn ($sales) => $sales->pluck('id')->all() === array_reverse($ids));
        }
        $query = app(InvoiceArchiveReport::class)->query(Request::create('/panel/sales/export', 'GET', ['invoiceSort' => 'amount_desc']));
        $this->assertSame([$a->id, $c->id, $b->id], $query->pluck('id')->all());
        $page->call('sortInvoices', 'total_toman desc; drop table sales')->assertUnprocessable();
        $disabled = Livewire::test(SalesPage::class);
        config(['vira.modules.Sales.enabled' => false]);
        $disabled->call('sortInvoices', 'amount')->assertNotFound();
    }
}
