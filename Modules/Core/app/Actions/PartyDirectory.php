<?php

namespace Modules\Core\Actions;

use App\Support\ModuleAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Core\Models\Party;
use Modules\Core\Support\PartyFields;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Customers\Actions\CustomerDirectory;
use Modules\Inventory\Actions\SupplierDirectory;

final class PartyDirectory
{
    public const ROLE_LABELS = [
        '' => 'همه نقش‌ها', 'customer' => 'مشتری (شامل دو نقش)', 'supplier' => 'تأمین‌کننده (شامل دو نقش)',
        'customer-only' => 'فقط مشتری', 'supplier-only' => 'فقط تأمین‌کننده', 'both' => 'دارای هر دو نقش',
    ];

    public const STATUS_LABELS = ['active' => 'فعال', 'archived' => 'بایگانی‌شده', 'all' => 'همه وضعیت‌ها'];

    public function canView(string $role): bool
    {
        [$module, $permission, $table] = match ($role) {
            'customer' => ['Customers', 'customers.view', 'customers'],
            'supplier' => ['Inventory', 'inventory.view', 'suppliers'],
        };

        return app(ModuleAccess::class)->available($module) && auth()->user()?->can($permission) && Party::supportsProfile($table);
    }

    public function canManage(string $role): bool
    {
        return $this->canView($role) && auth()->user()->can($role === 'customer' ? 'customers.manage' : 'inventory.manage');
    }

    public function roles(): array
    {
        $customer = $this->canView('customer');
        $supplier = $this->canView('supplier');

        return array_intersect_key(self::ROLE_LABELS, array_flip([
            '', ...($customer ? ['customer', 'customer-only'] : []), ...($supplier ? ['supplier', 'supplier-only'] : []),
            ...($customer && $supplier ? ['both'] : []),
        ]));
    }

    public function query(string $search = '', string $role = '', array $filters = []): Builder
    {
        WorkspaceAccess::check('Core', 'panel.access');
        $customer = $this->canView('customer');
        $supplier = $this->canView('supplier');
        abort_unless($customer || $supplier, 403);
        $ready = app(PartyWorkspaceAccess::class)->ready();

        $query = Party::query()->select('parties.*');
        if ($customer) {
            $query->leftJoinSub(app(CustomerDirectory::class)->visible()->select('id', 'party_id', 'mobile', 'city', 'province', 'assigned_employee_id'), 'visible_customer', 'visible_customer.party_id', '=', 'parties.id')
                ->leftJoin('employees as seller', 'seller.id', '=', 'visible_customer.assigned_employee_id')
                ->addSelect('visible_customer.id as customer_id', 'visible_customer.mobile as customer_phone', 'seller.name as seller_name', 'visible_customer.assigned_employee_id as seller_id');
        }
        if ($supplier) {
            $query->leftJoinSub(app(SupplierDirectory::class)->visible()->select('id', 'party_id', 'phone'), 'visible_supplier', 'visible_supplier.party_id', '=', 'parties.id')
                ->addSelect('visible_supplier.id as supplier_id', 'visible_supplier.phone as supplier_phone');
        }
        $query->where(function (Builder $q) use ($customer, $supplier): void {
            if ($customer) {
                $q->orWhereNotNull('visible_customer.id');
            }
            if ($supplier) {
                $q->orWhereNotNull('visible_supplier.id');
            }
        });
        if (in_array($role, ['customer', 'customer-only', 'both'], true)) {
            $customer ? $query->whereNotNull('visible_customer.id') : $query->whereRaw('1 = 0');
        }
        if (in_array($role, ['supplier', 'supplier-only', 'both'], true)) {
            $supplier ? $query->whereNotNull('visible_supplier.id') : $query->whereRaw('1 = 0');
        }
        if ($role === 'customer-only' && $supplier) {
            $query->whereNull('visible_supplier.id');
        }
        if ($role === 'supplier-only' && $customer) {
            $query->whereNull('visible_customer.id');
        }

        $allowedProfile = [];
        foreach (['customer' => $customer, 'supplier' => $supplier] as $source => $allowed) {
            $table = $source.'s';
            if (Party::supportsProfile($table)) {
                $absent = "not exists (select 1 from $table where $table.party_id = parties.id)";
                $allowedProfile[] = $allowed ? "(visible_$source.id is not null or $absent)" : $absent;
            }
        }
        $profileScope = implode(' and ', $allowedProfile) ?: '1 = 0';
        $query->selectRaw("case when $profileScope then 1 else 0 end as shared_visible");
        $province = $customer ? 'visible_customer.province' : 'null';
        $city = $customer ? 'visible_customer.city' : 'null';
        if ($ready) {
            $query->leftJoin('party_profiles as detail', 'detail.party_id', '=', 'parties.id')
                ->addSelect('detail.archived_at')
                ->selectRaw("case when $profileScope then detail.primary_contact end as profile_phone");
            $province = "coalesce(case when $profileScope then detail.province end, $province)";
            $city = "coalesce(case when $profileScope then detail.city end, $city)";
            match ($filters['status'] ?? '') {
                'active' => $query->whereNull('detail.archived_at'),
                'archived' => $query->whereNotNull('detail.archived_at'),
                default => null,
            };
            $group = $filters['group'] ?? '';
            if ($group !== '') {
                $query->where(function (Builder $q) use ($customer, $supplier, $group): void {
                    if ($customer) {
                        $q->orWhere(fn (Builder $roleQuery) => $roleQuery->whereNotNull('visible_customer.id')->where('detail.customer_group', $group));
                    }
                    if ($supplier) {
                        $q->orWhere(fn (Builder $roleQuery) => $roleQuery->whereNotNull('visible_supplier.id')->where('detail.supplier_group', $group));
                    }
                });
            }
        } elseif (($filters['status'] ?? '') === 'archived' || filled($filters['group'] ?? null)) {
            $query->whereRaw('1 = 0');
        }

        $query->selectRaw("$province as province, $city as city");
        if (in_array($filters['kind'] ?? '', ['person', 'business'], true)) {
            $query->where('parties.kind', $filters['kind']);
        }
        if (filled($filters['province'] ?? null)) {
            $query->whereRaw("$province = ?", [$filters['province']]);
        }
        if (filled($filters['seller'] ?? null)) {
            $customer ? $query->where('visible_customer.assigned_employee_id', $filters['seller']) : $query->whereRaw('1 = 0');
        }

        $term = str_replace(['%', '_'], '', mb_substr(PartyFields::normalize($search), 0, 120));
        if (mb_strlen($term) >= 2) {
            $query->where(function (Builder $q) use ($term, $customer, $supplier, $ready, $profileScope, $city): void {
                $like = '%'.$term.'%';
                $q->whereRaw("lower(replace(replace(replace(replace(parties.name, 'ي', 'ی'), 'ى', 'ی'), 'ك', 'ک'), '‌', ' ')) like ?", [$like])
                    ->orWhereRaw("$city like ?", [$like]);
                if ($ready) {
                    $q->orWhere(fn (Builder $shared) => $shared->whereRaw($profileScope)->where('detail.search_text', 'like', $like));
                }
                if (preg_match('/^p-([0-9]{1,18})$/i', $term, $code)) {
                    $q->orWhere('parties.id', (int) $code[1]);
                }
                if ($customer) {
                    $q->orWhere('visible_customer.mobile', 'like', $like)
                        ->orWhereExists(fn ($phones) => $phones->select(DB::raw('1'))->from('customer_phone_numbers')
                            ->whereColumn('customer_phone_numbers.customer_id', 'visible_customer.id')->where('number_normalized', 'like', $like));
                }
                if ($supplier) {
                    $q->orWhere('visible_supplier.phone', 'like', $like);
                }
            });
        }

        return $query;
    }

    public function ordered(Builder $query, string $sort, string $search = ''): Builder
    {
        $term = PartyFields::normalize($search);
        if (preg_match('/^p-([0-9]{1,18})$/i', $term, $code)) {
            $query->orderByRaw('case when parties.id = ? then 0 else 1 end', [(int) $code[1]]);
        }

        return $sort === 'name' ? $query->orderBy('parties.name')->orderBy('parties.id') : $query->orderByDesc('parties.id');
    }

    public function groups(): array
    {
        if (! app(PartyWorkspaceAccess::class)->ready()) {
            return [];
        }

        $groups = collect();
        foreach (['customer', 'supplier'] as $role) {
            if ($this->canView($role)) {
                $field = 'detail.'.$role.'_group';
                $groups = $groups->merge($this->query('', $role)->whereNotNull($field)->toBase()->select($field)->distinct()->pluck($field));
            }
        }

        return $groups->unique()->sort()->values()->all();
    }
}
