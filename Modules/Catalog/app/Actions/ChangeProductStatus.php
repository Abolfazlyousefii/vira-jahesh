<?php

namespace Modules\Catalog\Actions;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Models\Product;
use Modules\Catalog\Models\ProductGroup;
use Modules\Core\Support\WorkspaceAccess;

final class ChangeProductStatus
{
    public function handle(string $token, int $id, string $kind, bool $enabled, array $ids, string $reason): void
    {
        WorkspaceAccess::check('Catalog', 'catalog.manage');
        Validator::make(compact('token', 'kind', 'reason', 'ids'), ['token' => 'required|uuid', 'kind' => 'in:sale,archive', 'reason' => 'required|string|max:255', 'ids' => 'array|max:1000'])->validate();
        $ids = array_values(array_unique(array_map('intval', $ids)));
        sort($ids);
        $hash = hash('sha256', json_encode([$id, $kind, $enabled, $ids, trim($reason)]));
        try {
            DB::transaction(function () use ($token, $id, $kind, $enabled, $ids, $reason, $hash): void {
                $p = Product::findOrFail($id);
                $record = $p->group_id ? ProductGroup::whereKey($p->group_id)->lockForUpdate()->firstOrFail() : Product::whereKey($id)->lockForUpdate()->firstOrFail();
                if ($old = DB::table('catalog_operations')->where('request_token', $token)->first()) {
                    abort_unless($old->user_id === auth()->id(), 403);
                    if ($old->request_hash !== $hash) {
                        throw ValidationException::withMessages(['reason' => 'این درخواست با اطلاعات دیگری ثبت شده است.']);
                    }

                    return;
                }
                $members = $p->group_id ? Product::where('group_id', $p->group_id)->orderBy('id')->lockForUpdate()->get() : collect([$record]);
                if ($ids && collect($ids)->diff($members->pluck('id'))->isNotEmpty()) {
                    abort(422);
                }
                $before = $members->map->only(['id', 'is_active', 'sale_enabled', 'lifecycle'])->all();
                if ($kind === 'archive') {
                    $record->update(['lifecycle' => $enabled ? 'active' : 'archived', 'version' => $record->version + 1]);
                    if ($p->group_id) {
                        $members->each(fn ($m) => $m->update(['lifecycle' => $record->lifecycle, 'version' => $m->version + 1]));
                    }
                } elseif ($ids) {
                    if ($p->group_id) {
                        $record->increment('version');
                    }
                    $members->whereIn('id', $ids)->each(fn ($m) => $m->update(['is_active' => $enabled, 'version' => $m->version + 1]));
                } else {
                    $record->update(['sale_enabled' => $enabled, 'version' => $record->version + 1]);
                }
                DB::table('catalog_operations')->insert(['request_token' => $token, 'request_hash' => $hash, 'product_id' => $id, 'user_id' => auth()->id(), 'kind' => $kind, 'reason' => trim($reason), 'payload' => json_encode(['before' => $before, 'enabled' => $enabled, 'ids' => $ids]), 'created_at' => now()]);
            }, 5);
        } catch (UniqueConstraintViolationException $e) {
            $old = DB::table('catalog_operations')->where('request_token', $token)->first();
            if (! $old) {
                throw $e;
            }
            abort_unless((int) $old->user_id === (int) auth()->id(), 403);
            if (! hash_equals($old->request_hash, $hash)) {
                throw ValidationException::withMessages(['reason' => 'این درخواست با اطلاعات دیگری ثبت شده است.']);
            }
        }
    }
}
