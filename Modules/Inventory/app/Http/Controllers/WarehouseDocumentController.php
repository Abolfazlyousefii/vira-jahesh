<?php

namespace Modules\Inventory\Http\Controllers;

use App\Support\DirectoryOutput;
use Carbon\Carbon;
use Modules\Inventory\Actions\WarehouseDocumentDirectory;
use Morilog\Jalali\Jalalian;

final class WarehouseDocumentController
{
    public function archive()
    {
        $filters = request()->only(['kind', 'warehouse', 'supplier', 'status', 'actor', 'from', 'to', 'search', 'sort']);

        return redirect()->route('panel.inventory', $filters);
    }

    public function printList(string $documentKind = '')
    {
        [$filters, $documents] = $this->outputRows($documentKind);
        $types = WarehouseDocumentDirectory::ARCHIVE_TYPES;

        return response()->view('inventory::print.archive', compact('documents', 'filters', 'types', 'documentKind'))->header('Cache-Control', 'private, no-store');
    }

    public function csv(DirectoryOutput $output, string $documentKind = '')
    {
        [$filters, $documents] = $this->outputRows($documentKind);
        $rows = $documents->map(fn ($document) => [
            WarehouseDocumentDirectory::number($document->source, $document->id),
            Jalalian::fromCarbon(Carbon::parse($document->created_at, 'UTC')->timezone('Asia/Tehran'))->format('Y/m/d H:i'),
            WarehouseDocumentDirectory::ARCHIVE_TYPES[$document->kind], $document->warehouse_name, $document->target_warehouse_name,
            $document->supplier_name, $document->actor, $document->reference, $document->status === 'draft' ? 'پیش‌نویس' : 'قطعی',
            WarehouseDocumentDirectory::archiveQuantityLabel($document), WarehouseDocumentDirectory::archiveTotal($document), $document->reason,
        ]);

        return $output->send('csv', 'حواله‌های انبار', 'warehouse-documents.csv', ['شماره', 'تاریخ', 'نوع', 'انبار', 'مقصد انتقال', 'طرف‌حساب', 'ثبت‌کننده', 'مرجع', 'وضعیت', 'مقدار', 'مبلغ نهایی / تومان', 'توضیحات'], $rows, WarehouseDocumentDirectory::archiveUrl($documentKind, $filters), $filters !== []);
    }

    private function outputRows(string $documentKind): array
    {
        $filters = request()->only(['kind', 'warehouse', 'supplier', 'status', 'actor', 'from', 'to', 'search', 'sort']);
        if ($documentKind !== '') {
            $filters['kind'] = $documentKind;
        }
        $query = app(WarehouseDocumentDirectory::class)->query($filters);
        $direction = ($filters['sort'] ?? 'new') === 'old' ? 'asc' : 'desc';
        $documents = $query->orderBy('created_at', $direction)->orderBy('source')->orderBy('id', $direction)->limit(10001)->get();
        abort_if($documents->count() > 10000, 422, 'بازه یا فیلترها را محدود کنید. هر خروجی حداکثر ۱۰ هزار سند دارد.');

        return [$filters, $documents];
    }

    public function __invoke(string $source, int $documentId)
    {
        $detail = app(WarehouseDocumentDirectory::class)->find($source, $documentId);

        return response()->view(request()->routeIs('panel.inventory.documents.print') ? 'inventory::print.document' : 'inventory::document', compact('detail'))->header('Cache-Control', 'private, no-store');
    }
}
