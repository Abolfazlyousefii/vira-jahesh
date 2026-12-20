<?php

namespace Modules\Accounting\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Accounting\Actions\BankReconciliation;
use Modules\Accounting\Actions\LiquidityPlan;
use Modules\Accounting\Actions\PartyLedgerReport;
use Modules\Accounting\Actions\StatementReader;
use Modules\Accounting\Actions\Treasury;
use Modules\Core\Support\WorkspaceAccess;

final class TreasuryControlController
{
    private const LABELS = [
        'year' => 'سال مالی', 'fund' => 'حساب یا پایانه', 'days' => 'بازهٔ برنامه',
        'action' => 'عملیات', 'token' => 'شناسهٔ درخواست', 'digest' => 'پیش‌نمایش',
        'unit' => 'واحد پول', 'statement' => 'صورت‌حساب', 'row' => 'تراکنش',
        'lines' => 'ردیف‌های دفتر', 'lines.*' => 'ردیف دفتر', 'id' => 'شناسه',
        'reason' => 'دلیل', 'status' => 'وضعیت', 'opening' => 'ماندهٔ آغاز', 'closing' => 'ماندهٔ پایان',
    ];

    public function index(Request $request, ?string $format = null)
    {
        Treasury::access();
        $query = $request->validate([
            'year' => 'nullable|integer|min:1', 'fund' => 'nullable|string|max:60',
            'days' => 'nullable|integer|in:7,30,90',
        ], [], self::LABELS);
        $calendar = app(PartyLedgerReport::class);
        $year = $calendar->period(isset($query['year']) ? (int) $query['year'] : null)?->id;
        $side = $request->routeIs('panel.accounting.treasury.reconcile*') ? 'reconcile' : 'liquidity';
        $data = ['year' => $year, 'years' => $calendar->years()->pluck('name', 'id')->all()];
        if ($year) {
            $data += $side === 'reconcile'
                ? app(BankReconciliation::class)->directory($year, $query['fund'] ?? '')
                : app(LiquidityPlan::class)->directory($year, (int) ($query['days'] ?? 30));
        }

        if ($format) {
            abort_unless($year, 404);

            return TreasuryControlOutput::download($side, $format, $data);
        }

        return ($request->expectsJson() ? response()->json($data)
            : response()->view('accounting::treasury-control', compact('side', 'data')))
            ->header('Cache-Control', 'private, no-store');
    }

    public function reconcile(Request $request, BankReconciliation $desk)
    {
        Treasury::access(true);
        $data = $request->validate([
            'year' => 'required|integer|min:1', 'fund' => 'required|string|max:60',
            'action' => 'required|in:preview,import,match,unmatch,void',
            'token' => 'required_if:action,import,match|uuid',
            'digest' => 'required_if:action,import|string|size:64',
            'unit' => 'required_if:action,preview,import|in:rial,toman',
            'statement' => 'required_if:action,preview,import|string|max:3200000',
            'opening' => 'nullable|string|max:32', 'closing' => 'nullable|string|max:32',
            'row' => 'required_if:action,match|integer|min:1',
            'lines' => 'required_if:action,match|array|list|min:1|max:100',
            'lines.*' => 'integer|min:1|distinct', 'id' => 'required_if:action,void,unmatch|integer|min:1',
            'reason' => 'required_if:action,void,unmatch|string|max:255',
        ], [], self::LABELS);
        $year = (int) $data['year'];
        $fund = $data['fund'];
        if (in_array($data['action'], ['preview', 'import'], true)) {
            // The string envelope preserves trailing empty spreadsheet cells across TrimStrings.
            $text = json_decode($data['statement'], true, 2);
            if (! is_string($text)) {
                throw ValidationException::withMessages(['statement' => 'متن صورت‌حساب را دوباره وارد کنید.']);
            }
            $source = ['rows' => app(StatementReader::class)->read($text, $data['unit'])];
            foreach (['opening', 'closing'] as $key) {
                $source[$key] = $this->balance($data[$key] ?? null, $data['unit']);
            }
        }

        $result = match ($data['action']) {
            'preview' => $desk->preview($year, $fund, $source),
            'import' => $desk->import($year, $fund, $source, $data['token'], $data['digest']),
            'match' => $desk->match($year, $fund, (int) $data['row'], array_map('intval', $data['lines']), $data['token']),
            'unmatch' => $desk->unmatch($year, $fund, (int) $data['id'], $data['reason']),
            'void' => $desk->voidBatch($year, $fund, (int) $data['id'], $data['reason']),
        };

        return response()->json($result)->header('Cache-Control', 'private, no-store');
    }

    private function balance(?string $value, string $unit): ?int
    {
        if ($value === null) {
            return null;
        }
        $text = WorkspaceAccess::digits($value);
        $digits = str_replace([',', '٬'], '', $text);
        $scale = $unit === 'rial' ? 10 : 1;
        if (! preg_match('/^-?(?:[0-9]+|[0-9]{1,3}(?:[,٬][0-9]{3})+)$/uD', $text)
            || strlen(ltrim($digits, '-')) > 17 || abs((int) $digits) > 9007199254740991 * $scale
            || (int) $digits % $scale !== 0) {
            throw ValidationException::withMessages(['opening' => 'مانده‌ها باید عدد صحیح با معادل دقیق تومان باشند.']);
        }

        return intdiv((int) $digits, $scale);
    }

    public function liquidity(Request $request, LiquidityPlan $plan)
    {
        Treasury::access(true);
        $data = $request->validate([
            'year' => 'required|integer|min:1', 'action' => 'required|in:create,finish',
            'token' => 'required_if:action,create|uuid', 'id' => 'required_if:action,finish|integer|min:1',
            'status' => 'required_if:action,finish|in:done,cancelled', 'reason' => 'required|string|max:500',
        ], [], self::LABELS);
        $year = (int) $data['year'];
        $result = $data['action'] === 'create'
            ? $plan->create($year, $request->only(['kind', 'date', 'title', 'amount', 'reason']), $data['token'])
            : $plan->finish($year, (int) $data['id'], $data['status'], $data['reason']);

        return response()->json($result)->header('Cache-Control', 'private, no-store');
    }
}
