<?php

namespace Modules\Customers\Actions;

use Illuminate\Database\Eloquent\Builder;
use Modules\Core\Support\IranianMobile;
use Modules\Core\Support\SalesResponsibilityAccess;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Customers\Models\Customer;

final class CustomerDirectory
{
    public function visible(): Builder
    {
        return app(SalesResponsibilityAccess::class)->scope(Customer::query());
    }

    public function search(string $search = ''): Builder
    {
        $search = mb_substr(WorkspaceAccess::digits($search), 0, 120);
        $mobile = IranianMobile::normalize($search);
        if (IranianMobile::isValid($mobile)) {
            $search = $mobile;
        }
        $compact = preg_replace('/[\s\-()]/u', '', $search);
        if (preg_match('/^[0-9]+$/', $compact)) {
            $search = $compact;
        }
        $customerCode = ctype_digit($compact) && strlen($compact) <= 18 ? (int) $compact : null;
        // LIKE wildcards are not user-facing search operators.
        $search = str_replace(['%', '_'], '', $search);

        return $this->visible()->when($search !== '', fn ($query) => $query->where(fn ($q) => $q
            ->where('name', 'like', '%'.$search.'%')
            ->orWhere('mobile', 'like', '%'.$search.'%')
            ->orWhereHas('phoneNumbers', fn ($phones) => $phones->where('number_normalized', 'like', '%'.$search.'%'))
            ->when($customerCode !== null, fn ($q) => $q->orWhereKey($customerCode))
        ))->orderBy('name')->orderBy('id');
    }

    public function find(int $id): Customer
    {
        return $this->visible()->findOrFail($id);
    }

    public function options(string $search, ?int $selectedId = null)
    {
        $priority = collect();
        if ($selectedId && ($selected = $this->visible()->find($selectedId))) {
            $priority->push($selected);
        }

        $compact = preg_replace('/[\\s\\-()]/u', '', WorkspaceAccess::digits($search));
        if (ctype_digit($compact) && strlen($compact) <= 18 && ($exact = $this->visible()->find((int) $compact))) {
            $priority->push($exact);
        }

        return $priority->merge($this->search($search)->limit(50)->get())
            ->unique('id')
            ->take(50)
            ->values();
    }
}
