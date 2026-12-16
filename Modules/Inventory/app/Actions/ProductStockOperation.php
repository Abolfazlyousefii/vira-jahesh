<?php

namespace Modules\Inventory\Actions;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Models\Product;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Inventory\Models\ProductStockOperation as Operation;
use Modules\Inventory\Models\StockBalance;
use Modules\Inventory\Support\StocktakeFreeze;

final class ProductStockOperation
{
    public function handle(string $token, string $kind, int $warehouse, ?int $target, array $lines, string $reason): Operation
    {
        WorkspaceAccess::check('Inventory', 'inventory.manage');
        WorkspaceAccess::check('Catalog', 'catalog.view');
        $reason = trim($reason);
        Validator::make(compact('token', 'kind', 'warehouse', 'target', 'lines', 'reason'), [
            'token' => 'required|uuid', 'kind' => 'required|in:transfer,count,block,unblock',
            'warehouse' => 'required|integer|exists:warehouses,id',
            'target' => 'nullable|required_if:kind,transfer|different:warehouse|integer|exists:warehouses,id',
            'reason' => 'required|string|max:255', 'lines' => 'required|array|min:1|max:1000',
            'lines.*.product_id' => 'required|integer|distinct|exists:products,id',
            'lines.*.quantity' => 'required|integer|between:0,1000000',
            'lines.*.version' => 'nullable|integer|min:0',
        ], [], ['lines' => 'اقلام', 'reason' => 'علت', 'lines.*.quantity' => 'مقدار', 'target' => 'انبار مقصد'])->validate();
        $lines = collect($lines)->map(fn ($l) => ['product_id' => (int) $l['product_id'], 'quantity' => (int) $l['quantity'], 'version' => isset($l['version']) ? (int) $l['version'] : null])->sortBy('product_id')->values()->all();
        if ($kind !== 'transfer') {
            $target = null;
        }
        $hash = hash('sha256', json_encode([$kind, $warehouse, $target, $lines, $reason]));
        if ($existing = Operation::where('request_token', $token)->first()) {
            return $this->repeated($existing, $hash);
        }
        try {
            return DB::transaction(function () use ($token, $kind, $warehouse, $target, $lines, $reason, $hash): Operation {
                // Stable product lock order is shared with final sale and catalog editing.
                Product::whereIn('id', array_column($lines, 'product_id'))->orderBy('id')->lockForUpdate()->get();
                $op = Operation::create(['request_token' => $token, 'request_hash' => $hash, 'kind' => $kind, 'warehouse_id' => $warehouse, 'target_warehouse_id' => $target, 'reason' => $reason, 'lines' => [], 'user_id' => auth()->id()]);
                $recorded = [];
                foreach ($lines as $line) {
                    app(StocktakeFreeze::class)->check($warehouse, $line['product_id'], 'lines');
                    $balance = StockBalance::firstOrCreate(['warehouse_id' => $warehouse, 'product_id' => $line['product_id']], ['quantity' => 0]);
                    $balance = StockBalance::whereKey($balance->id)->lockForUpdate()->firstOrFail();
                    $before = ['quantity' => (int) $balance->quantity, 'blocked' => (int) $balance->blocked, 'version' => (int) $balance->version];
                    if ($kind === 'count') {
                        if ($line['version'] === null || $line['version'] !== $before['version']) {
                            $this->invalid('مبنای شمارش تغییر کرده است؛ موجودی را تازه‌سازی و دوباره شمارش کنید.');
                        }
                        $delta = $line['quantity'] - $before['quantity'];
                        if ($line['quantity'] < $before['blocked']) {
                            $this->invalid('شمارش کمتر از مقدار مسدود است؛ ابتدا مسدودی را تعیین تکلیف کنید.');
                        }
                        if ($delta) {
                            app(StockLedger::class)->postCount($warehouse, $line['product_id'], $delta, $reason, 'product-operation:'.$op->id);
                        }
                    } elseif ($kind === 'transfer') {
                        if ($line['quantity'] < 1) {
                            $this->invalid('مقدار انتقال باید مثبت باشد.');
                        }
                        $childToken = (string) Str::uuid();
                        app(RecordStockDocument::class)->handle($childToken, 'transfer', $warehouse, $line['product_id'], $line['quantity'], $reason, $target);
                    } else {
                        app(StockLedger::class)->postBlock($warehouse, $line['product_id'], $line['quantity'], $kind === 'unblock', $reason, 'product-operation:'.$op->id);
                    }
                    $balance->refresh();
                    $recorded[] = [...$line, 'before' => $before, 'after' => ['quantity' => (int) $balance->quantity, 'blocked' => (int) $balance->blocked, 'version' => (int) $balance->version]];
                }
                $op->update(['lines' => $recorded]);

                return $op;
            }, 5);
        } catch (UniqueConstraintViolationException $e) {
            $existing = Operation::where('request_token', $token)->first();
            if (! $existing) {
                throw $e;
            }

            return $this->repeated($existing, $hash);
        }
    }

    private function repeated(Operation $op, string $hash): Operation
    {
        abort_unless($op->user_id === auth()->id(), 403);
        if (! hash_equals($op->request_hash, $hash)) {
            $this->invalid('این درخواست با اطلاعات دیگری ثبت شده است؛ عملیات تازه باز کنید.');
        }

        return $op;
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['lines' => $message]);
    }
}
