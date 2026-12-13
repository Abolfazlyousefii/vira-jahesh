<?php

namespace Modules\Inventory\Actions;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Modules\Core\Models\Party;
use Modules\Core\Support\PartyFields;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Inventory\Models\Supplier;

final class SupplierDirectory
{
    public function visible(): Builder
    {
        WorkspaceAccess::check('Inventory', 'inventory.view');

        return Supplier::query();
    }

    public function options(string $search, string $selected): Collection
    {
        return $this->search($this->visible(), $search, $selected);
    }

    public function forPurchase(): Builder
    {
        $query = $this->visible();
        if (Party::supportsProfile('suppliers')) {
            $query->whereNotNull('suppliers.party_id');
            if (Schema::hasTable('party_profiles')) {
                $query->whereNotExists(fn ($q) => $q->selectRaw('1')->from('party_profiles')
                    ->whereColumn('party_profiles.party_id', 'suppliers.party_id')->whereNotNull('archived_at'));
            }
        }

        return $query;
    }

    public function purchaseOptions(string $search, string $selected): Collection
    {
        return $this->search($this->forPurchase(), $search, $selected);
    }

    private function search(Builder $query, string $search, string $selected): Collection
    {
        $term = str_replace(['%', '_'], '', mb_substr(PartyFields::normalize($search), 0, 120));
        $eligible = clone $query;
        if (mb_strlen($term) >= 2) {
            $query->where(function (Builder $q) use ($term): void {
                $q->whereRaw("lower(replace(replace(replace(suppliers.name, 'ي', 'ی'), 'ك', 'ک'), '‌', ' ')) like ?", ['%'.$term.'%'])
                    ->orWhere('phone', 'like', '%'.$term.'%');
                if (ctype_digit($term) && strlen($term) <= 18) {
                    $q->orWhereKey((int) $term);
                }
                if (preg_match('/^P-([0-9]{1,18})$/i', $term, $code) && Party::supportsProfile('suppliers')) {
                    $q->orWhere('party_id', (int) $code[1]);
                }
            });
        }
        $options = $query->orderBy('name')->orderBy('id')->limit(30)->get();
        if ($selected !== '' && ! $options->contains('id', (int) $selected)) {
            $chosen = $eligible->find((int) $selected);
            if ($chosen) {
                $options->prepend($chosen);
            }
        }

        return $options;
    }

    /** Existing installations may have the Inventory module physically disabled. */
    public function hasPartyRole(int $partyId): bool
    {
        return Party::supportsProfile('suppliers') && Supplier::where('party_id', $partyId)->exists();
    }

    public function syncPartyName(int $partyId, string $name): void
    {
        WorkspaceAccess::check('Inventory', 'inventory.manage');
        Supplier::where('party_id', $partyId)->update(['name' => $name]);
    }
}
