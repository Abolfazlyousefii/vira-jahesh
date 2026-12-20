<?php

namespace Modules\Accounting\Actions;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

/** Reconstruct actual cash and bank movements from the posted book, without changing it. */
final class CashFlowStatement
{
    // Only the built-in trade accounts are classified by code. Other leaves require evidence.
    private const TRADE = ['1103', '1201', '1202', '1203', '1204', '1206', '1301', '2101', '2102', '2103', '2201',
        '4001', '4002', '5001', '6001', '6002', '6003', '6004'];

    private const TRADE_SOURCES = ['receipt', 'payment', 'sale', 'sale_return', 'buy_return', 'expense', 'cheque'];

    private const ACTIVITIES = ['operating', 'investing', 'financing'];

    public function __construct(private Treasury $treasury) {}

    public static function revision(?object $marker): ?string
    {
        return $marker ? hash('sha256', json_encode([(int) $marker->journal_id, $marker->category, $marker->reason,
            (int) $marker->user_id, (string) $marker->updated_at], JSON_THROW_ON_ERROR)) : null;
    }

    /** The caller resolves the period through PartyLedgerReport::period, just like the account register. */
    public function report(stdClass $period): array
    {
        Treasury::access();

        return DB::transaction(function () use ($period) {
            $codes = array_keys(array_intersect($this->treasury->fundCodes(), ['cash', 'bank']));
            $posted = LedgerMovements::posted($period)->where(fn ($q) => $q->whereNull('j.fiscal_kind')->orWhere('j.fiscal_kind', 'opening'));
            $cash = (clone $posted)->whereIn('a.code', $codes);
            $groups = array_fill_keys([...self::ACTIVITIES, 'unclassified', 'transfer'], ['in' => 0, 'out' => 0, 'net' => 0, 'rows' => []]);
            $openingRows = [];
            $opening = 0;
            foreach ($this->journals($cash, $posted, $codes, $period->from)->cursor() as $journal) {
                $incoming = self::amount($journal->incoming);
                $outgoing = self::amount($journal->outgoing);
                $amount = $incoming - $outgoing;
                $before = $journal->fiscal_kind === 'opening' || $journal->document_date < $period->from;
                [$group, $basis] = $before
                    ? ['opening', $journal->fiscal_kind ? 'سند افتتاحیه' : 'گردش پیش از ابتدای بازه']
                    : $this->classify($journal, $incoming, $outgoing);
                $manual = ! $before && $group !== 'transfer' && in_array($journal->category, self::ACTIVITIES, true);
                $row = [
                    'journal' => $journal->journal_id, 'number' => $journal->number, 'date' => $journal->document_date,
                    'description' => $journal->description, 'amount' => $amount, 'basis' => $basis, 'manual' => $manual,
                    'incoming' => $incoming, 'outgoing' => $outgoing, 'reason' => $manual ? $journal->reason : '',
                    'revision' => $manual ? self::revision($journal) : null,
                ];
                if ($before) {
                    $openingRows[] = $row;
                    $opening = self::amount($opening + $amount);

                    continue;
                }
                $groups[$group]['rows'][] = $row;
                if ($group !== 'transfer') {
                    $groups[$group]['in'] = self::amount($groups[$group]['in'] + $incoming);
                    $groups[$group]['out'] = self::amount($groups[$group]['out'] + $outgoing);
                    $groups[$group]['net'] = $groups[$group]['in'] - $groups[$group]['out'];
                }
            }
            // Check the book independently, summing bounded documents so the database does not overflow on high turnover.
            $balances = (clone $cash)->selectRaw('SUM(CAST(l.debit AS SIGNED) - CAST(l.credit AS SIGNED)) AS balance')
                ->groupBy('j.document_date', 'j.number', 'j.id')->orderBy('j.document_date')->orderBy('j.number')->orderBy('j.id');
            $closing = 0;
            foreach ($balances->cursor() as $balance) {
                $closing = self::amount($closing + self::amount($balance->balance));
            }
            $difference = self::amount($closing - $opening - array_sum(array_column($groups, 'net')));

            return compact('opening', 'openingRows', 'closing', 'groups', 'difference');
        });
    }

    private function journals(Builder $cash, Builder $posted, array $codes, string $from): Builder
    {
        // Aggregate each side separately. Joining the raw legs would multiply amounts on composite vouchers.
        $flows = $cash->select('l.journal_id')->selectRaw('SUM(l.debit) AS incoming, SUM(l.credit) AS outgoing')->groupBy('l.journal_id');
        $counterpart = $posted->whereNull('j.fiscal_kind')->where('j.document_date', '>=', $from)->whereNotIn('a.code', $codes)
            ->select('l.journal_id')->groupBy('l.journal_id')
            ->selectRaw("MIN(CASE WHEN a.code = '3001' THEN 1 ELSE 0 END) AS capital")
            ->selectRaw('MIN(CASE WHEN a.code IN ('.implode(',', array_fill(0, count(self::TRADE), '?')).') THEN 1 ELSE 0 END) AS trade', self::TRADE);
        $original = DB::table('accounting_journals as o')->join('accounting_years as y', 'y.id', '=', 'o.year_id')
            ->where('y.book_id', 1)->where('o.status', 'posted')
            ->leftJoin('accounting_cash_classifications as previous', 'previous.journal_id', '=', 'o.id')
            ->select('o.id', 'o.treasury_kind', 'previous.category', 'previous.reason');

        return DB::query()->fromSub($flows, 'f')->join('accounting_journals as j', 'j.id', '=', 'f.journal_id')
            ->leftJoinSub($counterpart, 'n', 'n.journal_id', '=', 'j.id')
            ->leftJoinSub($original, 'origin', 'origin.id', '=', 'j.reverses_id')
            ->leftJoin('accounting_cash_classifications as c', 'c.journal_id', '=', 'j.id')
            ->select('f.*', 'j.number', 'j.document_date', 'j.description', 'j.fiscal_kind', 'j.reverses_id',
                'c.category', 'c.reason', 'c.user_id', 'c.updated_at', 'n.capital', 'n.trade',
                'origin.category as prior_category', 'origin.reason as prior_reason')
            ->selectRaw('COALESCE(j.treasury_kind, origin.treasury_kind) as source')
            ->orderBy('j.document_date')->orderBy('j.number')->orderBy('j.id');
    }

    private function classify(stdClass $journal, int $in, int $out): array
    {
        if ($journal->capital === null && $in === $out) {
            return ['transfer', 'انتقال داخلی میان حساب‌های نقدی'];
        }
        if (in_array($journal->category, self::ACTIVITIES, true)) {
            return [$journal->category, 'طبقه‌بندی حسابدار · '.$journal->reason];
        }
        if (in_array($journal->prior_category, self::ACTIVITIES, true)) {
            return [$journal->prior_category, 'طبق طبقه‌بندی سند اصلی · '.$journal->prior_reason];
        }
        if ($in && $out) {
            return ['unclassified', 'ورود و خروج همراه با حساب غیرنقدی است. اگر هر دو گردش ماهیت یکسان دارند، طبقه‌بندی کنید. در غیر این صورت سند اصلاحی ثبت کنید.'];
        }
        $prefix = $journal->reverses_id ? 'معکوس · ' : '';
        if ($journal->capital) {
            return ['financing', $prefix.'طرف مقابل سند، سرمایه است'];
        }
        if (in_array($journal->source, self::TRADE_SOURCES, true)) {
            return ['operating', $prefix.'سند مرتبط با عملیات تجاری'];
        }

        return $journal->trade
            ? ['operating', $prefix.'حساب‌های عملیاتی دفتر']
            : ['unclassified', 'طرف حساب ترکیبی است یا طبقه‌بندی مشخصی ندارد'];
    }

    private static function amount(mixed $number): int
    {
        if ((! is_int($number) && ! (is_string($number) && preg_match('/^-?[0-9]+$/D', $number))) || abs((int) $number) > 9_007_199_254_740_991) {
            throw ValidationException::withMessages(['amount' => 'مجموع مبالغ از محدودهٔ نمایش دقیق بیشتر است.']);
        }

        return (int) $number;
    }
}
