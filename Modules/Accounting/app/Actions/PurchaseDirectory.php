<?php

namespace Modules\Accounting\Actions;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Support\ChartRules;
use Modules\Catalog\Actions\WarehouseProductDirectory;
use Modules\Inventory\Actions\PurchaseReceipts;
use Modules\Inventory\Actions\SupplierDirectory;

final class PurchaseDirectory
{
    public function __construct(private PartyLedgerReport $report) {}

    public function find(int $id): object
    {
        PurchaseBook::access();
        $row = DB::table('accounting_purchases')->whereIn('year_id', DB::table('accounting_years')->where('book_id', 1)->select('id'))->whereNull('cancelled_at')->find($id);
        abort_unless($row, 404);

        return $row;
    }

    public function data(?int $year): array
    {
        PurchaseBook::access();
        $period = $this->report->period($year);
        $today = Ledger::jalali(now('Asia/Tehran')->toDateString());
        $auth = auth()->user();
        $write = $auth->can('accounting.manage') && $auth->can('accounting-purchases.manage');
        $post = $write && $auth->can('accounting-posting.manage');
        $treasury = $post && $auth->can('accounting-treasury.view') && $auth->can('accounting-treasury.manage');
        $cheques = $post && $auth->can('accounting-cheques.view') && $auth->can('accounting-cheques.manage');
        $access = compact('write', 'post', 'treasury', 'cheques');
        $years = $this->report->years()->pluck('name', 'id');
        if (! $period) {
            return compact('years', 'today', 'access');
        }
        $id = $period->id;
        $suppliers = app(SupplierDirectory::class)->forPurchase()->whereNotNull('party_id')->orderBy('name')->get(['id', 'party_id', 'name']);
        $vendors = $suppliers->pluck('name', 'id')->all();
        $active = array_keys($vendors);
        $parties = $suppliers->pluck('party_id', 'id')->all();
        $accounts = $this->report->accounts($period, 'supplier')->get()->keyBy('party_id');
        $rows = DB::table('accounting_purchases')->where('year_id', $id)->whereNull('cancelled_at')->orderByDesc('id')->get();
        $links = DB::table('accounting_purchase_receipts')->get()->groupBy('purchase_id');
        $exclude = $links->except($rows->pluck('id')->all())->collapse()->pluck('receipt_id')->all();
        $receipts = app(PurchaseReceipts::class)->get(null, false, $exclude)->map(function ($r) use (&$vendors) {
            $r['date'] = Ledger::jalali($r['date']);
            $vendors[$r['vendor']] ??= $r['name'];

            return $r;
        })->values();
        $events = DB::table('accounting_purchase_events as e')->join('users as u', 'u.id', '=', 'e.user_id')->whereIn('e.purchase_id', $rows->pluck('id'))->orderByDesc('e.id')->get(['e.purchase_id', 'e.title', 'u.name as by', 'e.created_at'])->groupBy('purchase_id');
        $allocations = DB::table('accounting_purchase_payments as p')->join('accounting_journals as j', 'j.id', '=', 'p.journal_id')
            ->leftJoin('accounting_cheques as c', 'c.id', '=', 'p.cheque_id')->whereIn('p.purchase_id', $rows->pluck('id'))->orderBy('p.id')->get(['p.*', 'j.number', 'c.state', 'c.due']);
        $items = DB::table('accounting_voucher_lines')->whereIn('voucher_id', $allocations->pluck('voucher_id')->filter())->orderBy('id')->get(['voucher_id', 'method', 'amount'])->groupBy('voucher_id');
        $groups = $allocations->groupBy('purchase_id');
        $journals = DB::table('accounting_journals')->whereIn('id', $rows->pluck('journal_id')->filter())->pluck('number', 'id');
        $invoices = [];
        foreach ($rows as $row) {
            $v = $row->supplier_id;
            $vendors[$v] ??= $row->supplier_name;
            $parties[$v] ??= $row->party_id;
            $payments = $history = [];
            foreach ($groups->get($row->id, []) as $p) {
                $info = ['date' => Ledger::jalali($p->date), 'journal' => $p->journal_id, 'number' => $p->number, 'released' => (bool) $p->released_at, 'amount' => $p->amount];
                if ($p->cheque_id) {
                    $info += ['method' => 'cheque', 'state' => ChequeBook::STATES[$p->state], 'due' => Ledger::jalali($p->due)];
                }
                $history[] = $info;
                if ($p->released_at) {
                    continue;
                }
                if ($p->cheque_id) {
                    $payments[] = $info;
                } else {
                    foreach ($items->get($p->voucher_id, []) as $line) {
                        $payments[] = ['method' => $line->method, 'amount' => $line->amount] + $info;
                    }
                }
            }
            $invoices[] = ['id' => $row->id, 'version' => $row->version, 'vendor' => $v, 'supplierName' => $row->supplier_name, 'ref' => $row->reference, 'links' => collect($links->get($row->id))->pluck('receipt_id'),
                'lines' => json_decode($row->lines, true, flags: JSON_THROW_ON_ERROR), 'discount' => $row->discount, 'freight' => $row->freight, 'tax' => $row->tax,
                'total' => $row->total, 'returned' => $row->returned, 'open' => max(0, $row->total - $row->paid - $row->returned), 'credit' => max(0, $row->paid + $row->returned - $row->total),
                'note' => $row->note ?? '', 'proof' => (bool) $row->proof, 'date' => Ledger::jalali($row->date), 'due' => Ledger::jalali($row->due),
                'posted' => (bool) $row->journal_id, 'journal' => $row->journal_id, 'number' => $journals->get($row->journal_id), 'postDate' => Ledger::jalali($row->date),
                'payments' => $payments, 'history' => $history, 'events' => collect($events->get($row->id))->map(function ($e) {
                    $time = Carbon::parse($e->created_at)->timezone('Asia/Tehran');

                    return ['title' => $e->title, 'by' => $e->by, 'date' => Ledger::jalali($time->toDateString()).' '.$time->format('H:i')];
                })];
        }
        $balances = [];
        foreach ($parties as $v => $party) {
            $a = $accounts->get($party);
            $balances[$v] = ['debit' => (int) ($a->debit ?? 0), 'credit' => (int) ($a->credit ?? 0), 'balance' => -(int) ($a->closing ?? 0),
                'url' => $a ? route('panel.accounting.parties.show', [$party, 'supplier', 'year' => $id], false) : null];
        }
        $goods = [];
        if ($write) {
            foreach (app(WarehouseProductDirectory::class)->purchaseItems() as $sku => $product) {
                $goods[$sku] = $product['name'];
            }
        }
        $banks = $treasury || $cheques ? ChartRules::dimensions()->filter(fn ($d) => $d['type'] === 'detail' && in_array('bank', $d['groups'], true))->pluck('name', 'id') : [];

        return compact('years', 'today', 'access', 'vendors', 'active', 'balances', 'goods', 'banks', 'receipts', 'invoices') + ['year' => $id, 'closed' => (bool) $period->closed_at, 'start' => Ledger::jalali($period->starts_on), 'end' => Ledger::jalali($period->ends_on)];
    }
}
