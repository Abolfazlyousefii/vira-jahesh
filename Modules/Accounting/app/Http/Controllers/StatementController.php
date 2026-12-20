<?php

namespace Modules\Accounting\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\Accounting\Actions\Ledger;
use Modules\Accounting\Actions\StatementDesk;
use Modules\Accounting\Actions\StatementReview;
use Modules\Accounting\Actions\Treasury;
use Modules\Accounting\Support\AccountingAccess;

final class StatementController
{
    private const RANGE = ['year' => 'nullable|integer|min:1', 'from' => 'nullable|string|max:10', 'to' => 'nullable|string|max:10'];

    private const LABELS = ['year' => 'سال مالی', 'from' => 'تاریخ شروع', 'to' => 'تاریخ پایان', 'report' => 'صورت مالی', 'compare' => 'مقایسه', 'group' => 'طبقه‌بندی', 'account' => 'حساب', 'journal' => 'سند', 'revision' => 'نسخهٔ طبقه‌بندی', 'reason' => 'دلیل طبقه‌بندی', 'digest' => 'نسخهٔ گزارش', 'note' => 'یادداشت بازبینی'];

    public function index(Request $request, StatementDesk $desk, ?string $format = null)
    {
        AccountingAccess::check();
        $filters = $request->validate(self::RANGE + ['report' => ['sometimes', Rule::in(array_keys(StatementDesk::REPORTS))], 'compare' => 'sometimes|boolean'], [], self::LABELS);
        $data = $desk->read($filters);
        if ($format) {
            abort_if(! $data['period'] || $data['report'] === 'review', 404);

            return StatementOutput::download($format, $data);
        }
        if ($request->header('X-Statement') === 'content') {
            return response()->view('accounting::statements.content', $data)->header('Cache-Control', 'private, no-store');
        }

        return ($request->expectsJson() ? response()->json($data) : response()->view('accounting::statements.index', $data))->header('Cache-Control', 'private, no-store');
    }

    public function trace(Request $request, StatementDesk $desk)
    {
        AccountingAccess::check();
        $filters = $request->validate(self::RANGE + ['group' => 'required|string|max:30', 'account' => 'nullable|integer|min:1'], [], self::LABELS);
        $data = DB::transaction(fn () => $desk->trace($filters));
        foreach ($data['rows'] as &$row) {
            $row['jalali'] = Ledger::jalali($row['date']);
        }

        return response()->json($data)->header('Cache-Control', 'private, no-store');
    }

    public function classify(Request $request, StatementDesk $desk)
    {
        StatementDesk::authorizeClassification();
        $data = $request->validate(['year' => 'required|integer|min:1', 'journal' => 'required|integer|min:1',
            'group' => ['required', Rule::in([...array_keys(StatementDesk::ACTIVITIES), 'auto'])], 'reason' => 'required|string|max:255', 'revision' => 'nullable|string|size:64'], [], self::LABELS);
        $desk->classify($data);

        return response()->json(['message' => 'طبقه‌بندی گزارش ذخیره شد. سند حسابداری تغییر نکرد.']);
    }

    public function review(Request $request, StatementReview $review)
    {
        Treasury::access();
        AccountingAccess::check('accounting-posting.manage');
        $data = $request->validate(['year' => 'required|integer|min:1', 'digest' => 'required|string|size:64', 'note' => 'required|string|max:255'], [], self::LABELS);
        $review->confirm((int) $data['year'], $data['digest'], $data['note']);

        return response()->json(['message' => 'بازبینی برای همین نسخه از صورت‌های مالی ثبت شد.']);
    }
}
