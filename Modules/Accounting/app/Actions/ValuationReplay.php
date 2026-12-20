<?php

namespace Modules\Accounting\Actions;

use Illuminate\Validation\ValidationException;
use stdClass;

/** Internal replay of the immutable movement stream. No stock or accounting writes. */
final class ValuationReplay
{
    private array $stock = [];

    private array $transfers = [];

    private array $received = [];

    private array $sold = [];

    private array $rows = [];

    private array $sales = [];

    private array $corrections = [];

    private array $deferred = [];

    private array $missing = [];

    private array $exceptions = [];

    public function __construct(
        private readonly stdClass $period,
        private readonly bool $firstYear,
        private readonly array $products,
        private readonly array $warehouses,
        private readonly array $purchases,
        private readonly array $bases,
        private readonly array $costs,
        private readonly array $revenue,
        private array $refunds = [],
        private array $buyReturns = [],
    ) {}

    public function run(array $movements, array $unshipped): array
    {
        foreach ($movements as $movement) {
            $this->apply($movement);
        }
        // A posted return must resolve exactly once to its physical movement.
        $this->ensure(! $this->refunds && ! $this->buyReturns);
        $waiting = [];
        $turnover = 0;
        foreach ($unshipped as $sale) {
            $journal = $this->revenue[$sale['sale']] ?? null;
            if ($journal && $journal->year_id === $this->period->id) {
                $turnover = ValuationMath::bounded($turnover + $sale['revenue']);
                $waiting[] = $sale + $this->identity($sale) + ['date' => $sale['day'], 'sale_id' => $sale['sale'], 'sale_journal' => $journal->id];
            }
        }

        $value = $openingValue = 0;
        foreach ($this->stock as $balance) {
            $value = ValuationMath::bounded($value + ($balance['value'] ?? 0));
            $openingValue = ValuationMath::bounded($openingValue + ($balance['openingValue'] ?? 0));
        }

        $pending = $unknown = [];
        $confirmed = $estimated = $cogs = $outgoing = 0;
        foreach ($this->sales as $index => $sale) {
            $returns = $this->deferred[$sale['line']] ?? [];
            $sale['returnCost'] = array_sum(array_column($returns, 'cost'));
            $this->sales[$index] = $sale;
            $turnover = ValuationMath::bounded($turnover + $sale['revenue']);
            if ($sale['cost'] === null) {
                $unknown[] = $sale;

                continue;
            }
            $outgoing = ValuationMath::bounded($outgoing + $sale['cost']);
            $estimated = ValuationMath::bounded($estimated + $sale['profit']);
            if ($sale['journal']) {
                $cogs = ValuationMath::bounded($cogs + $sale['cost']);
                $confirmed = ValuationMath::bounded($confirmed + $sale['profit']);
            } else {
                $pending[] = $sale + ['returns' => $returns];
            }
        }
        foreach ($this->corrections as $row) {
            if ($row['cost'] === null) {
                continue;
            }
            $estimated = ValuationMath::bounded($estimated + $row['profit']);
            if ($row['journal']) {
                $cogs = ValuationMath::bounded($cogs + $row['cost']);
                $confirmed = ValuationMath::bounded($confirmed + $row['profit']);
            }
        }

        return compact('waiting', 'value', 'openingValue', 'pending', 'unknown', 'confirmed', 'estimated', 'cogs') + [
            'rows' => $this->rows, 'stock' => array_values($this->stock), 'sales' => $this->sales,
            'missing' => $this->missing, 'exceptions' => $this->exceptions, 'corrections' => $this->corrections,
        ];
    }

    private function identity(array $m): array
    {
        $wh = (int) $m['wh'];
        $item = (int) $m['item'];
        $key = $wh.':'.$item;
        $this->ensure(isset($this->warehouses[$wh], $this->products[$item]));

        return compact('key', 'wh', 'item') + ['warehouse' => $this->warehouses[$wh]] + $this->products[$item];
    }

    private function apply(array $m): void
    {
        $identity = $this->identity($m);
        $key = $identity['key'];
        $prior = $m['day'] < $this->period->starts_on;
        $first = ! isset($this->stock[$key]);
        $b = $this->stock[$key] ?? ($identity + ['openingQty' => 0, 'openingValue' => 0, 'qty' => 0, 'value' => 0, 'avg' => null]);
        $before = $b['qty'];
        $beforeValue = $b['value'];
        $qty = abs((int) $m['delta']);
        $inward = $m['delta'] > 0;
        $m['qty'] = $qty;
        if ($first && $inward && $m['kind'] === 'adjustment') {
            $m['kind'] = 'opening';
        }
        $m += $identity + ['date' => $m['day'], 'inward' => $inward, 'before' => $before,
            'sale_id' => $m['sale'] ?? null, 'sale_journal' => $this->revenue[$m['sale'] ?? 0]->id ?? null,
            'journal' => null, 'number' => null, 'editable' => false, 'reason' => ''];
        if ($inward) {
            $cost = $this->incoming($m, $prior);
        } else {
            $cost = $this->outgoing($m, $b);
        }
        $after = $before + (int) $m['delta'];
        $value = ($cost === null || $beforeValue === null) ? null : ValuationMath::bounded($beforeValue + ($inward ? $cost : -$cost));
        // An unknown carrying amount contaminates its pool up to full physical depletion only.
        if ($after === 0) {
            $value = 0;
        }
        $avg = $after > 0 && $value !== null ? ValuationMath::share($value, $after, 1) : null;
        $knownDelta = ($value ?? 0) - ($beforeValue ?? 0);
        $this->stock[$key] = ['qty' => $after, 'value' => $value, 'avg' => $avg] + ($prior ? ['openingQty' => $after, 'openingValue' => $value] : []) + $b;
        $m += compact('cost', 'after', 'value', 'avg', 'knownDelta', 'beforeValue');
        if ($m['kind'] === 'return' && isset($this->refunds[$m['return']])) {
            $this->correction($m, $this->refunds[$m['return']]);
            unset($this->refunds[$m['return']]);
        }
        if ($inward && $cost === null && ! in_array($m['kind'], ['transfer', 'return'], true)) {
            $this->missing[] = $m;
        }
        if ($prior) {
            return;
        }

        if ($m['kind'] === 'sale') {
            $this->sales[] = $this->issue($m);
        } elseif (! $m['journal'] && ($m['kind'] === 'return' || (! $inward && ($m['kind'] !== 'transfer' || $cost === null)))) {
            $m['reason'] = match ($m['kind']) {
                'return' => 'برگشت از فروش در انتظار تطبیق مالی است.',
                'transfer' => 'بهای مبنای انتقال در انبار مبدأ مشخص نیست.',
                default => 'خروج غیر‌فروشی؛ اثر مالی آن در دفتر بررسی شود.',
            };
            $this->exceptions[] = $m;
        }
        $this->rows[] = $m;
    }

    /** A financial return adjusts profit on its journal date. Kardex quantity and cost remain positive. */
    private function correction(array &$m, stdClass $refund): void
    {
        $this->ensure($refund->sale_id === $m['sale_id'] && $refund->quantity === $m['qty'] && $refund->amount === -$m['revenue']);
        $m['journal'] = $refund->journal_id;
        $m['number'] = $refund->number;
        if ($refund->year_id !== $this->period->id) {
            return;
        }
        $issue = $this->sold[$m['line']]['issue'];
        $cost = $m['cost'];
        $journal = null;
        $number = null;
        if ($issue) {
            $this->ensure($refund->issue_id === $issue->id && $refund->cost === $cost);
            $reversal = ($refund->deferred ?? false) ? $issue : $refund;
            $journal = $reversal->journal_id;
            $number = $reversal->number;
        } else {
            $this->ensure($refund->issue_id === null && $refund->cost === null);
            $this->deferred[$m['line']][] = [
                'return' => $m['return'], 'cost' => $cost, 'date' => $refund->document_date, 'journal' => $refund->journal_id,
            ];
        }
        $this->corrections[] = [
            'date' => $refund->document_date, 'journal' => $journal, 'number' => $number, 'qty' => -$m['qty'],
            'refund_journal' => $refund->journal_id, 'refund_number' => $refund->number,
            'cost' => $cost === null ? null : -$cost, 'profit' => $cost === null ? null : $m['revenue'] + $cost,
        ] + $m;
    }

    private function incoming(array &$m, bool $prior): ?int
    {
        $qty = $m['qty'];
        if ($m['kind'] === 'transfer') {
            $source = $this->transfers[$m['transfer']] ?? null;
            $this->ensure($source && $source['item'] === $m['item'] && $source['qty'] === $qty && $source['wh'] !== $m['wh']);
            unset($this->transfers[$m['transfer']]);

            return $source['cost'];
        }
        if ($m['kind'] === 'return') {
            $sale = $this->sold[$m['line']] ?? null;
            $this->ensure($sale && $sale['qty'] >= $qty);
            if ($sale['cost'] === null) {
                $this->sold[$m['line']]['qty'] -= $qty;

                return null;
            }
            $cost = ValuationMath::share($sale['cost'], $sale['qty'], $qty);
            $this->sold[$m['line']]['qty'] -= $qty;
            $this->sold[$m['line']]['cost'] -= $cost;

            return $cost;
        }
        if ($m['kind'] === 'buy') {
            if ($m['receipt'] !== null) {
                $line = $this->purchases[$m['receipt']][$m['item']] ?? null;
                if (! $line) {
                    $m['reason'] = 'رسید خرید در انتظار تطبیق با فاکتور قطعی است.';

                    return null;
                }
                $m['purchase_id'] = $line['purchase_id'];
                $m['purchase_journal'] = $line['purchase_journal'];
                $pool = $this->received[$line['purchase_id']][$m['item']] ?? ['qty' => 0, 'cost' => 0];
                $total = $qty + $pool['qty'];
                $allocated = ValuationMath::share($line['total'], $line['qty'], $total);
                $this->received[$line['purchase_id']][$m['item']] = ['qty' => $total, 'cost' => $allocated];
                $m['invoiceUnit'] = $line['unit'];
                $m['netAdjustment'] = $allocated - $pool['cost'] - ValuationMath::amount($qty, $line['unit']);

                return $allocated - $pool['cost'];
            }
            if (($m['price'] ?? 0) > 0) {
                return ValuationMath::amount($qty, $m['price']);
            }
        }

        $basis = $this->bases[$m['id']] ?? null;
        if ($basis) {
            $this->ensure($basis->quantity === $qty && $basis->product_id === $m['item'] && $basis->warehouse_id === $m['wh']);
            $m['basis'] = $basis->unit_toman;
            $m['basisNote'] = $basis->note;

            return ValuationMath::amount($qty, $basis->unit_toman);
        }
        $m['editable'] = ! $this->period->closed_at && (! $prior || $this->firstYear);
        $m['reason'] = $prior && ! $this->firstYear ? 'بهای مبنا باید در دورهٔ اصلی بررسی شود.' : 'بهای مبنای ورود کالا ثبت نشده است.';

        return null;
    }

    private function outgoing(array &$m, array $b): ?int
    {
        $qty = $m['qty'];
        $this->ensure($qty <= $b['qty']);
        $cost = $b['value'] === null ? null : ValuationMath::share($b['value'], $b['qty'], $qty);
        if ($m['kind'] === 'transfer') {
            $this->transfers[$m['transfer']] = ['item' => $m['item'], 'wh' => $m['wh'], 'qty' => $qty, 'cost' => $cost];
        } elseif ($m['kind'] === 'sale') {
            $posted = $this->costs[$m['id']] ?? null;
            if ($posted) {
                $this->ensure($posted->warehouse_id === $m['wh'] && $posted->product_id === $m['item'] && $posted->sale_id === $m['sale_id']
                    && $posted->quantity === $qty && $posted->sale_toman === $m['revenue'] && $posted->cost_toman === $cost);
                $m['journal'] = $posted->journal_id;
                $m['number'] = $posted->number;
            }
            $this->sold[$m['line']] = compact('qty', 'cost') + ['issue' => $posted];
        } elseif ($m['kind'] === 'purchase_return') {
            $return = $this->buyReturns[$m['purchaseReturn']][$m['item']] ?? null;
            $this->ensure($return && $return['wh'] === $m['wh'] && $return['qty'] === $qty && $cost !== null && $return['cost'] === $cost);
            $m['ref'] = PurchaseReturnDirectory::number($m['purchaseReturn']);
            $m['journal'] = $return['journal'];
            $m['number'] = $return['number'];
            unset($this->buyReturns[$m['purchaseReturn']][$m['item']]);
            if (! $this->buyReturns[$m['purchaseReturn']]) {
                unset($this->buyReturns[$m['purchaseReturn']]);
            }
        }

        return $cost;
    }

    /** The kardex always shows the stock amount. Only same-period recognized sales may enter profit. */
    private function issue(array $row): array
    {
        $sale = $this->revenue[$row['sale_id']] ?? null;
        $row['carryingCost'] = $row['cost'];
        $row['reason'] = match (true) {
            ! $sale => 'سند قطعی درآمد این فاکتور در دفتر یافت نشد.',
            $sale->year_id !== $this->period->id => 'سال مالی فروش و خروج انبار متفاوت است.',
            $row['cost'] === null => 'ابتدا بهای مبنای ورودی‌های این کالا را تکمیل کنید.',
            $row['cost'] <= 0 => 'بهای خروج صفر است؛ مبنای ثبت بررسی شود.',
            $row['cost'] > Ledger::MAX_AMOUNT => 'مبلغ خروج بیش از سقف مجاز یک سند است.',
            default => '',
        };
        if ($row['reason'] !== '') {
            $row['cost'] = null;
        }
        $row['profit'] = $row['cost'] === null ? null : $row['revenue'] - $row['cost'];

        return $row;
    }

    private function ensure(bool $condition): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['valuation' => 'گردش انبار با سوابق ثبت‌شده هم‌خوانی ندارد. مبنا، انتقال و سند بهای خروج را بررسی کنید.']);
        }
    }
}
