<?php

namespace Modules\Accounting\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Modules\Accounting\Actions\Ledger;
use Modules\Accounting\Actions\PurchaseBook;
use Modules\Accounting\Actions\PurchaseDirectory;

final class PurchaseController
{
    public function index(Request $request, PurchaseDirectory $directory)
    {
        $data = $directory->data($request->integer('year') ?: null);

        return response()->view('accounting::purchases', compact('data'))->header('Cache-Control', 'private, no-store');
    }

    public function save(Request $request, PurchaseBook $book)
    {
        PurchaseBook::access(true);
        $request->validate(['proof' => 'nullable|file', 'payload' => 'nullable|string'], [], ['proof' => 'تصویر فاکتور', 'payload' => 'اطلاعات فاکتور']);
        $data = $request->isJson() ? $request->json()->all() : json_decode((string) $request->input('payload', ''), true);
        abort_unless(is_array($data), 422);
        unset($data['evidence']);

        return response()->json($book->execute($data, $request->file('proof')))->header('Cache-Control', 'private, no-store');
    }

    public function proof(int $id, PurchaseDirectory $directory)
    {
        $path = $directory->find($id)->proof;
        $disk = Storage::disk(Ledger::EVIDENCE_DISK);
        abort_unless($path && $disk->exists($path), 404);

        return $disk->download($path, PurchaseBook::number($id).'.'.pathinfo($path, PATHINFO_EXTENSION), ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff', 'Content-Type' => 'application/octet-stream']);
    }

    public function print(Request $request, PurchaseDirectory $directory, ?int $id = null)
    {
        $data = $directory->data($id ? $directory->find($id)->year_id : ($request->integer('year') ?: null));
        $rows = collect($data['invoices'] ?? []);
        $invoice = null;
        if ($id) {
            $invoice = $rows->firstWhere('id', $id);
            abort_unless($invoice, 404);
        } elseif ($request->has('ids')) {
            $ids = array_map('intval', explode(',', (string) $request->input('ids')));
            $rows = $rows->whereIn('id', $ids)->sortBy(fn ($r) => array_search($r['id'], $ids, true));
        }

        return response()->view('accounting::purchase-print', compact('rows', 'invoice', 'data'))->header('Cache-Control', 'private, no-store');
    }
}
