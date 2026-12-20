<?php

namespace Modules\Accounting\Http\Controllers;

use Illuminate\Http\Request;
use Modules\Accounting\Actions\CollectionDirectory;
use Modules\Accounting\Actions\CollectionSettlement;
use Modules\Accounting\Actions\PosPosting;
use Modules\Accounting\Support\CollectionAccess;
use Modules\Core\Support\WorkspaceAccess;

final class CollectionController
{
    private const STATES = ['open' => 'باز', 'partial' => 'تسویه بخشی', 'cheque' => 'در انتظار وصول چک', 'paid' => 'تسویه‌شده', 'review' => 'نیازمند بررسی'];

    private function report(Request $request, CollectionDirectory $directory, PosPosting $pos): array
    {
        CollectionAccess::check();
        $year = $request->validate(['year' => 'nullable|integer|min:1'], [], ['year' => 'سال مالی'])['year'] ?? null;
        $data = $directory->data($year ? (int) $year : null);
        $data['access']['pos'] = PosPosting::visible();
        $data['access']['approve'] = $data['access']['pos'] && PosPosting::canPost();
        $data['pending'] = $data['access']['pos'] && isset($data['year']) ? array_values($pos->pending($data['year'])) : [];
        if ($data['access']['approve'] && $data['pending']) {
            $data['terminals'] = array_column($pos->terminals(), 'name', 'id');
        }
        $data['states'] = self::STATES;

        return $data;
    }

    public function index(Request $request, CollectionDirectory $directory, PosPosting $pos)
    {
        $data = $this->report($request, $directory, $pos);

        return ($request->expectsJson() ? response()->json($data) : response()->view('accounting::collections', compact('data')))->header('Cache-Control', 'private, no-store');
    }

    public function sources(int $party, CollectionSettlement $settlement)
    {
        CollectionAccess::check(true);
        abort_unless(CollectionAccess::canAllocateExisting(), 403);

        return response()->json(['sources' => array_values($settlement->available($party))])->header('Cache-Control', 'private, no-store');
    }

    public function save(Request $request, CollectionSettlement $settlement, PosPosting $pos)
    {
        CollectionAccess::check(true);
        $data = $request->validate([
            'action' => 'required|in:preview,post,posPreview,posPost',
            'token' => 'required_if:action,post|nullable|uuid',
            'digest' => 'required_if:action,post,posPost|nullable|string|size:64',
            'sale_id' => 'required_if:action,posPreview,posPost|nullable|integer|min:1',
            'terminal' => 'nullable|integer|min:1',
            'reference' => 'nullable|string|max:80',
        ], [], ['action' => 'عملیات', 'token' => 'شناسهٔ درخواست', 'digest' => 'تأیید پیش‌نمایش', 'sale_id' => 'فاکتور صندوق', 'terminal' => 'کارت‌خوان', 'reference' => 'شماره پیگیری']);
        $input = $request->only(['date', 'reference', 'note', 'allocations', 'payments']);
        $result = match ($data['action']) {
            'preview' => $settlement->preview($input),
            'post' => ['collection' => $settlement->post($input, $data['token'], $data['digest'])],
            'posPreview' => $pos->preview((int) $data['sale_id'], $data['reference'] ?? null, $data['terminal'] ?? null),
            'posPost' => ['journal' => $pos->post((int) $data['sale_id'], $data['reference'] ?? null, $data['terminal'] ?? null, $data['digest'])],
        };

        return response()->json($result)->header('Cache-Control', 'private, no-store');
    }

    public function output(Request $request, string $format, CollectionDirectory $directory, PosPosting $pos)
    {
        $data = $this->report($request, $directory, $pos);
        abort_unless(isset($data['year']), 404);
        $filters = $request->validate(['q' => 'nullable|string|max:100', 'party' => 'nullable|integer|min:1', 'mode' => 'nullable|in:open,all,cheques,paid,review,pos', 'order' => 'nullable|in:new,old,amount'], [], ['q' => 'جست‌وجو', 'party' => 'مشتری', 'mode' => 'وضعیت', 'order' => 'ترتیب']);
        $mode = $filters['mode'] ?? 'open';
        $queue = $mode === 'pos';
        abort_if($queue && ! $data['access']['pos'], 403);
        $normalize = static fn ($value) => preg_replace('/[\s‌]+/u', '', mb_strtolower(strtr(WorkspaceAccess::digits((string) $value), ['ي' => 'ی', 'ك' => 'ک'])));
        $query = $normalize($filters['q'] ?? '');
        $list = collect($queue ? $data['pending'] : $data['invoices'])->filter(function ($x) use ($mode, $query, $normalize, $filters, $queue) {
            if (! empty($filters['party']) && ($x['party'] ?? null) !== (int) $filters['party']) {
                return false;
            }
            if ($query !== '' && ! str_contains($normalize(implode(' ', [$x['invoice'], $x['customer'], $queue ? $x['cashier'] : $x['seller']])), $query)) {
                return false;
            }

            return match ($mode) {
                'open' => $x['eligible'],'cheques' => $x['cheques'] > 0,'paid','review' => $x['status'] === $mode,default => true,
            };
        });
        $order = $filters['order'] ?? 'new';
        $sort = $order === 'amount' ? [[$queue ? 'amount' : 'open', 'desc'], ['id', 'desc']] : [['date', $order === 'old' ? 'asc' : 'desc'], ['id', $order === 'old' ? 'asc' : 'desc']];
        $rows = $list->sortBy($sort)->map(fn ($x) => $queue ? [$x['invoice'], $x['date'], $x['customer'], $x['cashier'], $x['method'] === 'cash' ? 'نقدی' : 'کارت‌خوان', $x['amount'], $x['returned']] : [$x['invoice'], $x['date'], $x['customer'], $x['seller'], $x['total'], $x['received'], $x['cheques'], $x['status'] === 'review' ? '—' : $x['open'], self::STATES[$x['status']]]);
        $title = ['open' => 'مطالبات باز', 'all' => 'همه فاکتورها', 'cheques' => 'چک‌های در جریان', 'paid' => 'تسویه‌شده‌ها', 'review' => 'نیازمند بررسی', 'pos' => 'صف تأیید صندوق'][$mode];

        return LedgerOutput::download($format, 'مطالبات و تسویه فروش · '.$title, $data['years'][$data['year']].' · تا '.$data['today'],
            $queue ? 'فروش‌های در انتظار ثبت سند، پیش از کسر بازپرداخت' : 'خالص فاکتور پس از کسر مرجوعی‌های سنددار و آخرین وضعیت دریافت تا امروز. چک در جریان از مانده قابل دریافت کسر شده است.',
            $queue ? ['فاکتور', 'تاریخ', 'مشتری', 'صندوقدار', 'روش', 'مبلغ', 'برگشتی'] : ['فاکتور', 'تاریخ', 'مشتری', 'فروشنده', 'خالص فاکتور', 'وصول‌شده', 'چک در جریان', 'مانده', 'وضعیت'],
            $queue ? [5, 6] : [4, 5, 6, 7], $rows, route('panel.accounting.collections', ['year' => $data['year']] + $filters), 'collections.xlsx', 'تسویه فروش');
    }
}
