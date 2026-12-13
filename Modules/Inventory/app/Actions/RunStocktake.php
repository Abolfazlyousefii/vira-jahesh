<?php

namespace Modules\Inventory\Actions;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Models\Product;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Inventory\Models\ProductStockOperation;
use Modules\Inventory\Models\StockBalance;
use Modules\Inventory\Models\StocktakeLine;
use Modules\Inventory\Models\StocktakeSession;
use Modules\Inventory\Models\Warehouse;
use Modules\Inventory\Support\StocktakeAccess;
use Modules\Inventory\Support\StocktakeScope;
use Modules\Sales\Actions\PendingWarehouseDispatches;

final class RunStocktake
{
    public const MAX_QUANTITY = 1000000000;

    public const MEASURED_UNITS = ['متر', 'کیلو', 'کیلوگرم', 'گرم', 'لیتر'];

    public function start(string $token, array $input): StocktakeSession
    {
        StocktakeAccess::check('session', true);
        $data = Validator::make([...$input, 'token' => $token], [
            'token' => 'required|uuid', 'warehouse' => 'required|integer|min:1', 'scope' => ['required', Rule::in(array_keys(StocktakeSession::SCOPES))],
            'selector' => 'nullable|required_unless:scope,warehouse|string|max:255', 'counter' => 'required|integer|min:1',
            'title' => 'required|string|max:120', 'cutoff' => 'nullable|string|max:500', 'ready' => 'accepted',
        ], ['ready.accepted' => 'آمادگی انبار و بررسی اسناد ورود و خروج را تأیید کنید.'], [
            'warehouse' => 'انبار', 'scope' => 'محدوده', 'selector' => 'کالا یا دسته', 'counter' => 'شمارشگر', 'title' => 'عنوان جلسه', 'cutoff' => 'یادداشت شروع',
        ])->validate();
        $data['selector'] = $data['scope'] === 'warehouse' ? null : trim($data['selector']);
        $hash = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($token, $data, $hash): StocktakeSession {
            $warehouse = Warehouse::lockForUpdate()->findOrFail((int) $data['warehouse']);
            if ($existing = StocktakeSession::where('request_token', $token)->first()) {
                abort_unless($existing->created_by === auth()->id(), 403);
                $this->require(hash_equals($existing->request_hash, $hash), 'این درخواست قبلاً با مشخصات دیگری ثبت شده است.');

                return $existing;
            }
            $this->selectCounter((int) $data['counter']);
            $products = StocktakeScope::products($warehouse->id, $data['scope'], $data['selector']);
            $this->require($products->exists(), 'در این محدوده کالایی پیدا نشد. برای شمارش کالای بدون سابقهٔ موجودی، کد دقیق کالا را انتخاب کنید.');

            $active = StocktakeSession::active()->where('warehouse_id', $warehouse->id)->lockForUpdate()->get(['id', 'scope']);
            $productIds = (clone $products)->select('products.id')->toBase();
            $overlap = $active->isNotEmpty() && ($data['scope'] === 'warehouse' || $active->contains('scope', 'warehouse')
                || StocktakeLine::whereIn('stocktake_session_id', $active->modelKeys())->whereIn('product_id', $productIds)->exists());
            $this->require(! $overlap, 'برای بخشی از این محدوده جلسهٔ انبارگردانی باز وجود دارد.');
            $this->require(! app(ReserveStock::class)->overlapsStocktake($warehouse->id, $data['scope'] === 'warehouse' ? null : $productIds),
                'این محدوده رزرو فعال دارد. ابتدا رزروهای فروش را تعیین تکلیف کنید.');
            $this->require(! app(PendingWarehouseDispatches::class)->overlapsStocktake($warehouse->id, $data['scope'] === 'warehouse' ? null : $productIds),
                'فاکتور ارسال‌نشده در این محدوده وجود دارد. ابتدا صف جمع‌آوری، بسته‌بندی و ارسال را تعیین تکلیف کنید.');

            $session = StocktakeSession::create([
                'request_token' => $token, 'request_hash' => $hash, 'title' => $data['title'],
                'warehouse_id' => $warehouse->id, 'warehouse_name' => $warehouse->name, 'scope' => $data['scope'],
                'selector' => $data['selector'], 'cutoff' => $data['cutoff'] ?? null, 'status' => 'counting',
                'created_by' => auth()->id(), 'counter_id' => (int) $data['counter'],
            ]);
            $products->select(['products.id', 'products.name', 'products.sku', 'products.barcode', 'products.unit',
                'products.color', 'products.size', 'products.options', 'balance.quantity as stock', 'balance.blocked as held', 'balance.version as revision'])
                ->chunkById(250, function ($chunk) use ($session): void {
                    StocktakeLine::insert($chunk->map(fn (Product $product) => [
                        'stocktake_session_id' => $session->id, 'product_id' => $product->id, 'name' => $product->name,
                        'sku' => $product->sku, 'barcode' => $product->barcode, 'unit' => $product->unit,
                        'variant' => StocktakeScope::variant($product) ?: null,
                        'expected' => (int) $product->stock, 'blocked' => (int) $product->held, 'balance_version' => (int) $product->revision,
                    ])->all());
                }, 'products.id', 'id');
            $this->event($session, 'started');

            return $session;
        }, 5);
    }

    public function saveCount(int $id, int $lineId, int $quantity, int $version): StocktakeLine
    {
        return $this->changeCount($id, function (StocktakeSession $session, int $round) use ($lineId, $quantity, $version): StocktakeLine {
            $line = $this->roundLines($session, $round)->findOrFail($lineId);
            $this->require($line->version === $version, 'این مقدار تغییر کرده است. آخرین ثبت را بررسی کنید.');

            return $this->writeCount($session, $line, $round, $quantity);
        });
    }

    public function zeroCounts(int $id, bool $overwrite): int
    {
        return $this->changeCount($id, function (StocktakeSession $session, int $round) use ($overwrite): int {
            $field = $round === 1 ? 'first_count' : 'second_count';
            $query = $this->roundLines($session, $round)
                ->where(fn (Builder $query) => $query->whereNull($field)->when($overwrite, fn (Builder $q) => $q->orWhere($field, '>', 0)));
            $count = 0;
            $query->chunkById(125, function ($lines) use ($session, $field, $round, &$count): void {
                $session->lines()->whereKey($lines->modelKeys())->update([$field => 0, 'version' => DB::raw('version + 1')]);
                $at = now();
                $actor = auth()->user();
                $session->events()->insert($lines->map(fn (StocktakeLine $line) => [
                    'stocktake_session_id' => $session->id, 'stocktake_line_id' => $line->id, 'actor_id' => $actor->id, 'actor_name' => $actor->name,
                    'kind' => 'counted', 'created_at' => $at, 'details' => json_encode([
                        'round' => $round, 'before' => $line->{$field}, 'quantity' => 0, 'bulk_zero' => true,
                    ], JSON_THROW_ON_ERROR),
                ])->all());
                $count += $lines->count();
            });
            if ($count) {
                $this->event($session, 'bulk_zero', ['round' => $round, 'rows' => $count, 'overwrite' => $overwrite]);
            }

            return $count;
        });
    }

    public function scan(int $id, string $code): StocktakeLine
    {
        $code = WorkspaceAccess::digits($code);
        $this->require($code !== '' && mb_strlen($code) <= 64, 'بارکد یا کد کالا را وارد کنید.');

        return $this->changeCount($id, function (StocktakeSession $session, int $round) use ($code): StocktakeLine {
            $matches = $this->roundLines($session, $round)->where(fn ($query) => $query->where('barcode', $code)->orWhere('sku', $code))->limit(2)->get();
            $this->require($matches->count() === 1, 'کد به یک قلم مشخص در این برگه نمی‌رسد. کالا را جست‌وجو کنید یا مورد را برای بررسی ثبت کنید.');
            $line = $matches->first();
            $this->require($line->unit && ! in_array($line->unit, self::MEASURED_UNITS, true), 'مقدار این کالا را با واحد ثبت‌شده، دستی وارد کنید.');

            return $this->writeCount($session, $line, $round, 1 + ($round === 1 ? $line->first_count : $line->second_count));
        });
    }

    public function reportException(int $id, string $code, string $note): void
    {
        $data = Validator::make(['code' => WorkspaceAccess::digits($code), 'note' => trim($note)], [
            'code' => 'required|string|max:64', 'note' => 'nullable|string|max:500',
        ], [], ['code' => 'بارکد یا شناسه', 'note' => 'توضیح'])->validate();
        $this->changeCount($id, function (StocktakeSession $session, int $round) use ($data): void {
            $entry = $session->exceptions()->create([...$data, 'actor_id' => auth()->id()]);
            $this->event($session, 'exception', ['entry' => $entry->id, 'round' => $round, 'code' => $entry->code, 'note' => $entry->note]);
        });
    }

    public function submit(int $id): void
    {
        $this->changeCount($id, function (StocktakeSession $session, int $round): void {
            $field = $round === 1 ? 'first_count' : 'second_count';
            $this->require(! $this->roundLines($session, $round)->whereNull($field)->exists(),
                'هنوز قلم شمارش‌نشده وجود دارد. برای کالای موجودنبودۀ برگه، صفر را ثبت کنید.');
            $session->update(['status' => 'review']);
            $this->event($session, 'submitted', ['round' => $round]);
        });
    }

    public function requestRecount(int $id, int $counter): void
    {
        $this->review($id, function (StocktakeSession $session) use ($counter): void {
            $this->require($session->recount_id === null && $session->lines()->disputed()->exists(), 'برای این جلسه بازشماری جدید لازم نیست.');
            $this->require(! in_array($counter, [$session->counter_id, auth()->id()], true), 'بازشماری را به شخصی غیر از شمارشگر اول و بررسی‌کننده بسپارید.');
            $user = $this->selectCounter($counter);
            $session->update(['status' => 'recount', 'recount_id' => $user->id]);
            $this->event($session, 'recount', ['assignee' => $user->name]);
        });
    }

    public function resolve(int $id, int $lineId, ?int $quantity, string $reason): void
    {
        $reason = $this->reason($reason);
        $this->review($id, function (StocktakeSession $session) use ($lineId, $quantity, $reason): void {
            $line = $session->lines()->disputed()->findOrFail($lineId);
            $this->require($line->resolved_count === null, 'نتیجهٔ این ردیف قبلاً تأیید شده است.');
            $this->require($line->second_count !== null && ($quantity === null || in_array($quantity, [$line->first_count, $line->second_count], true)),
                'پس از بازشماری، یکی از مقدارهای ثبت‌شده یا حفظ موجودی مبنا را انتخاب کنید.');
            $this->resolveLine($session, $line, $quantity ?? $line->expected, $reason, $quantity === null);
        });
    }

    public function resolveMatching(int $id, string $reason): int
    {
        $reason = $this->reason($reason);
        $count = 0;
        $this->review($id, function (StocktakeSession $session) use ($reason, &$count): void {
            $count = 0;
            $session->lines()->readyForBulkReview()->chunkById(125, function ($lines) use ($session, $reason, &$count): void {
                foreach ($lines as $line) {
                    $this->resolveLine($session, $line, $line->second_count, $reason);
                }
                $count += $lines->count();
            });
            if ($count) {
                $this->event($session, 'bulk_review', ['rows' => $count, 'reason' => $reason]);
            }
        });

        return $count;
    }

    public function resolveException(int $id, int $entryId, string $reason): void
    {
        $reason = $this->reason($reason);
        $this->review($id, function (StocktakeSession $session) use ($entryId, $reason): void {
            $entry = $session->exceptions()->whereNull('resolution')->findOrFail($entryId);
            $entry->update(['resolution' => $reason]);
            $this->event($session, 'exception_checked', ['entry' => $entry->id, 'reason' => $reason]);
        });
    }

    public function close(int $id): StocktakeSession
    {
        StocktakeAccess::check('review', true);
        $warehouse = StocktakeAccess::sessions()->findOrFail($id)->warehouse_id;

        return DB::transaction(function () use ($id, $warehouse): StocktakeSession {
            Warehouse::lockForUpdate()->findOrFail($warehouse);
            $session = StocktakeAccess::sessions()->lockForUpdate()->findOrFail($id);
            abort_unless(StocktakeAccess::mayReview($session), 403);
            if ($session->status === 'closed') {
                return $session;
            }
            $this->require($session->status === 'review', 'جلسه هنوز آمادهٔ تأیید نیست.');
            $this->require(! $session->lines()->whereNull('first_count')->exists()
                && ! $session->lines()->disputed()->where(fn ($query) => $query->whereNull('second_count')->orWhereNull('resolved_count'))->exists()
                && ! $session->exceptions()->whereNull('resolution')->exists(),
                'پیش از تأیید نهایی، شمارش و تعیین تکلیف همهٔ مغایرت‌ها و موارد خارج از فهرست را کامل کنید.');
            $adjustments = ['shortage' => [], 'surplus' => []];
            $session->lines()->chunkById(250, function ($lines) use ($session, &$adjustments): void {
                $balances = StockBalance::where('warehouse_id', $session->warehouse_id)->whereIn('product_id', $lines->pluck('product_id'))
                    ->get()->keyBy('product_id');
                foreach ($lines as $line) {
                    $before = $this->balance($balances->get($line->product_id));
                    $this->require($before === ['quantity' => $line->expected, 'blocked' => $line->blocked, 'version' => $line->balance_version],
                        'موجودی مبنای یک قلم تغییر کرده است. جلسه را لغو کنید و با مبنای تازه دوباره بشمارید.');
                    $quantity = $line->resolved_count ?? $line->first_count;
                    $delta = $quantity - $line->expected;
                    if ($delta !== 0) {
                        $adjustments[$delta < 0 ? 'shortage' : 'surplus'][] = $line;
                    }
                }
            });
            foreach ($adjustments as $direction => $lines) {
                $session->setAttribute($direction.'_operation_id', $this->post($session, $direction, $lines));
            }
            $session->status = 'closed';
            $session->save();
            $this->event($session, 'closed', ['shortages' => count($adjustments['shortage']), 'surpluses' => count($adjustments['surplus'])]);

            return $session;
        }, 5);
    }

    public function cancel(int $id, string $reason): void
    {
        StocktakeAccess::check('session', true);
        $reason = $this->reason($reason);
        DB::transaction(function () use ($id, $reason): void {
            $session = StocktakeAccess::sessions()->active()->lockForUpdate()->findOrFail($id);
            $session->update(['status' => 'canceled']);
            $this->event($session, 'canceled', ['reason' => $reason]);
        }, 5);
    }

    public function roundLines(StocktakeSession $session, int $round): Builder
    {
        return $session->lines()->getQuery()->when($round === 2, fn (Builder $query) => $query->disputed());
    }

    private function changeCount(int $id, callable $change): mixed
    {
        StocktakeAccess::check('count', true);

        return DB::transaction(function () use ($id, $change): mixed {
            $session = StocktakeAccess::sessions()->lockForUpdate()->findOrFail($id);
            abort_unless(in_array(auth()->id(), [$session->counter_id, $session->recount_id], true), 403);
            $round = StocktakeAccess::round($session);
            $this->require($round !== null, 'برگه برای ثبت شمارش باز نیست.');

            return $change($session, $round);
        }, 5);
    }

    private function writeCount(StocktakeSession $session, StocktakeLine $line, int $round, int $quantity): StocktakeLine
    {
        $this->require($quantity >= 0 && $quantity <= self::MAX_QUANTITY, 'مقدار شمارش از محدودهٔ مجاز خارج است.');
        $field = $round === 1 ? 'first_count' : 'second_count';
        $previous = $line->{$field};
        $line->update([$field => $quantity, 'version' => $line->version + 1]);
        $this->event($session, 'counted', ['round' => $round, 'before' => $previous, 'quantity' => $quantity], $line);

        return $line;
    }

    private function review(int $id, callable $change): void
    {
        StocktakeAccess::check('review', true);
        DB::transaction(function () use ($id, $change): void {
            $session = StocktakeAccess::sessions()->lockForUpdate()->findOrFail($id);
            abort_unless(StocktakeAccess::mayReview($session), 403);
            $this->require($session->status === 'review', 'جلسه در مرحلهٔ بررسی مغایرت نیست.');
            $change($session);
        }, 5);
    }

    private function resolveLine(StocktakeSession $session, StocktakeLine $line, int $quantity, string $reason, bool $keptBasis = false): void
    {
        $this->require($quantity >= $line->blocked,
            'تعداد تأییدشده از مقدار مسدود کمتر است. در صورت تأیید کسری، جلسه را لغو کنید، مسدودی را تعیین تکلیف کنید و دوباره بشمارید.');
        $line->update(['resolved_count' => $quantity, 'reason' => $reason]);
        $this->event($session, 'resolved', ['quantity' => $quantity, 'reason' => $reason, 'kept_basis' => $keptBasis], $line);
    }

    private function post(StocktakeSession $session, string $direction, array $lines): ?int
    {
        if ($lines === []) {
            return null;
        }
        $reason = ($direction === 'shortage' ? 'کسری' : 'اضافی').' انبارگردانی '.$session->number;
        $operation = ProductStockOperation::create([
            'request_token' => (string) Str::uuid(), 'request_hash' => hash('sha256', $session->request_token.'|'.$direction),
            'kind' => 'count', 'warehouse_id' => $session->warehouse_id, 'reason' => $reason, 'lines' => [], 'user_id' => auth()->id(),
        ]);
        $data = [];
        foreach ($lines as $line) {
            $quantity = $line->resolved_count;
            $delta = $quantity - $line->expected;
            app(StockLedger::class)->postStocktake($session, $line->product_id, $delta, $reason, $operation->id);
            $data[] = [
                'product_id' => $line->product_id, 'name' => $line->name, 'sku' => $line->sku, 'unit' => $line->unit, 'variant' => $line->variant,
                'quantity' => $quantity, 'version' => $line->balance_version, 'note' => $line->reason,
                'before' => ['quantity' => $line->expected, 'blocked' => $line->blocked, 'version' => $line->balance_version],
                'after' => ['quantity' => $quantity, 'blocked' => $line->blocked, 'version' => $line->balance_version + 1],
            ];
        }
        $operation->update(['lines' => $data]);

        return $operation->id;
    }

    private function balance(?StockBalance $balance): array
    {
        return ['quantity' => $balance?->quantity ?? 0, 'blocked' => $balance?->blocked ?? 0, 'version' => $balance?->version ?? 0];
    }

    private function selectCounter(int $id)
    {
        $counter = StocktakeAccess::counters()->find($id);
        $this->require($counter !== null, 'شمارشگر باید حساب فعال و مجوز ثبت شمارش داشته باشد.');

        return $counter;
    }

    private function event(StocktakeSession $session, string $kind, array $details = [], ?StocktakeLine $line = null): void
    {
        $session->events()->create(['stocktake_line_id' => $line?->id, 'actor_id' => auth()->id(), 'actor_name' => auth()->user()->name,
            'kind' => $kind, 'details' => $details]);
    }

    private function reason(string $reason): string
    {
        $reason = trim($reason);
        $this->require($reason !== '' && mb_strlen($reason) <= 500, 'دلیل تصمیم را در حداکثر ۵۰۰ نویسه وارد کنید.');

        return $reason;
    }

    private function require(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['stocktake' => $message]);
        }
    }
}
