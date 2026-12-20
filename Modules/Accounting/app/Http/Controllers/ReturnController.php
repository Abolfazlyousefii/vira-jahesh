<?php

namespace Modules\Accounting\Http\Controllers;

use Illuminate\Http\Request;
use Modules\Accounting\Actions\PurchaseReturnDirectory;
use Modules\Accounting\Actions\PurchaseReturns;
use Modules\Accounting\Actions\SaleReturns;
use Modules\Accounting\Support\ReturnAccess;

final class ReturnController
{
    private function service(string $side): SaleReturns|PurchaseReturns
    {
        return $side === 'sale' ? app(SaleReturns::class) : app(PurchaseReturns::class);
    }

    public function index(Request $request, string $side)
    {
        ReturnAccess::check($side);
        $year = $request->validate(['year' => 'nullable|integer|min:1'], [], ['year' => 'سال مالی'])['year'] ?? null;
        if ($side === 'purchase' && $request->filled('journal')) {
            $journal = $request->validate(['journal' => 'integer|min:1'], [], ['journal' => 'سند'])['journal'];
            $year = app(PurchaseReturnDirectory::class)->yearForJournal((int) $journal);
        }
        $data = $this->service($side)->directory($year ? (int) $year : null);
        $data['side'] = $side;
        $data['canWrite'] = ReturnAccess::canWrite($side);
        $data['otherSide'] = ReturnAccess::visible($side === 'sale' ? 'purchase' : 'sale');

        return ($request->expectsJson() ? response()->json($data) : response()->view('accounting::returns', compact('data')))->header('Cache-Control', 'private, no-store');
    }

    public function save(Request $request, string $side)
    {
        ReturnAccess::check($side, true);
        $parameters = $request->validate([
            'action' => 'required|in:preview,post',
            'token' => 'required_if:action,post|uuid',
            'digest' => 'required_if:action,post|string|size:64',
        ], [], ['action' => 'عملیات', 'token' => 'شناسهٔ درخواست', 'digest' => 'شناسهٔ پیش‌نمایش']);
        $service = $this->service($side);
        $input = $request->only($side === 'sale'
            ? ['return_id', 'bank', 'reference', 'date', 'item_id', 'quantity', 'reason']
            : ['purchase_id', 'receipt_id', 'reason', 'reference', 'lines']);
        $result = $parameters['action'] === 'post'
            ? $service->post($input, $parameters['token'], $parameters['digest'])
            : $service->preview($input);

        return response()->json($result)->header('Cache-Control', 'private, no-store');
    }
}
