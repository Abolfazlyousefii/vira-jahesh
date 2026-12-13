<?php

namespace Modules\Inventory\Http\Controllers;

use Illuminate\Http\Request;
use Modules\Inventory\Actions\RunStocktake;
use Modules\Inventory\Support\StocktakeAccess;

final class PrintStocktake
{
    public function __invoke(int $stocktake, Request $request, RunStocktake $action)
    {
        $session = StocktakeAccess::sessions()->with(['counter', 'recountCounter'])->findOrFail($stocktake);
        $result = $request->boolean('result');
        $review = StocktakeAccess::mayReview($session);
        abort_if($result && ! $review, 403);
        $round = $session->recount_id === auth()->id() || ($review && $request->integer('round') === 2 && $session->recount_id) ? 2 : 1;
        $query = $result ? $session->lines()->getQuery() : $action->roundLines($session, $round);

        return view('inventory::print.stocktake', [
            'session' => $session, 'round' => $round, 'result' => $result, 'lines' => $query->orderBy('id')->cursor(),
        ]);
    }
}
