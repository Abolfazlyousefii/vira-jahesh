<?php

namespace Modules\Catalog\Http\Controllers;

use Illuminate\Http\Request;
use Modules\Catalog\Actions\CatalogOutput;

class CatalogOutputController
{
    public function __invoke(Request $request)
    {
        $request->validate(['filters' => 'array', 'selected' => 'array|max:1000', 'selected.*' => 'integer', 'excluded' => 'array|max:1000', 'excluded.*' => 'integer', 'copies' => 'integer|between:1,50', 'format' => 'in:50x30,60x40', 'output' => 'in:list,labels,csv']);
        $action = app(CatalogOutput::class);
        $filters = $request->input('filters', []);
        $selected = $request->input('selected', []);
        if ($request->input('output') === 'csv') {
            return $action->csv($filters, $selected, $request->boolean('all'), $request->input('excluded', []));
        }
        $rows = $action->query($filters, $selected, $request->boolean('all'), $request->input('excluded', []))->limit(10001)->get();
        abort_if($rows->count() * ($request->input('output') === 'labels' ? (int) $request->input('copies', 1) : 1) > 10000, 422, 'خروجی چاپ بیش از ۱۰هزار قلم است؛ فیلتر را محدود کنید.');

        return response()->view('catalog::print.products', ['rows' => $rows, 'labels' => $request->input('output') === 'labels', 'copies' => (int) $request->input('copies', 1), 'format' => $request->input('format', '60x40'), 'filters' => $filters, 'action' => $action])->header('Cache-Control', 'private, no-store');
    }
}
