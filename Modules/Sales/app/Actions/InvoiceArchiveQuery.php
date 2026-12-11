<?php

namespace Modules\Sales\Actions;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Sales\Models\Sale;
use Morilog\Jalali\Jalalian;

final class InvoiceArchiveQuery
{
    public function sortSelection(string $sort): array
    {
        if ($sort === 'oldest') {
            return ['column' => 'date', 'direction' => 'asc'];
        }
        if (preg_match('/^(number|customer|seller|amount)_(asc|desc)$/', $sort, $matches)) {
            return ['column' => $matches[1], 'direction' => $matches[2]];
        }

        return ['column' => 'date', 'direction' => 'desc'];
    }

    public function order(Builder $query, string $sort): Builder
    {
        ['column' => $column, 'direction' => $direction] = $this->sortSelection($sort);
        $columns = ['number' => 'sales.id', 'date' => 'sales.created_at', 'customer' => 'sales.customer_name', 'amount' => 'sales.total_toman'];
        if ($column === 'seller') {
            $query->orderBy(User::query()->select('name')->whereColumn('users.id', 'sales.user_id')->limit(1), $direction);
        } else {
            $query->orderBy($columns[$column], $direction);
        }

        return $column === 'number' ? $query : $query->orderBy('sales.id', $direction);
    }

    public function apply(Builder $query, array $filters): Builder
    {
        foreach (['invoiceFrom', 'invoiceTo', 'invoiceCustomerId', 'invoiceSellerId'] as $field) {
            if (isset($filters[$field]) && is_string($filters[$field])) {
                $filters[$field] = WorkspaceAccess::digits($filters[$field]);
            }
        }
        validator($filters, [
            'invoiceFrom' => ['nullable', 'string', 'regex:/^1[34][0-9]{2}\/[0-9]{2}\/[0-9]{2}$/'],
            'invoiceTo' => ['nullable', 'string', 'regex:/^1[34][0-9]{2}\/[0-9]{2}\/[0-9]{2}$/'],
            'invoiceCustomerId' => 'nullable|integer|min:1', 'invoiceSellerId' => 'nullable|integer|min:1',
        ], [
            'invoiceFrom.*' => 'تاریخ شروع شمسی معتبر مانند ۱۴۰۵/۰۹/۰۱ وارد کنید.',
            'invoiceTo.*' => 'تاریخ پایان شمسی معتبر مانند ۱۴۰۵/۰۹/۳۰ وارد کنید.',
            'invoiceCustomerId.*' => 'مشتری معتبر انتخاب کنید.', 'invoiceSellerId.*' => 'فروشنده معتبر انتخاب کنید.',
        ])->validate();
        $from = ! empty($filters['invoiceFrom']) ? $this->date($filters['invoiceFrom'], 'invoiceFrom') : null;
        $to = ! empty($filters['invoiceTo']) ? $this->date($filters['invoiceTo'], 'invoiceTo') : null;
        if ($from && $to && $to->lt($from)) {
            throw ValidationException::withMessages(['invoiceTo' => 'تاریخ پایان نباید پیش از تاریخ شروع باشد.']);
        }
        if ($from) {
            $query->where('created_at', '>=', $from->copy()->utc());
        }
        if ($to) {
            $query->where('created_at', '<', $to->copy()->addDay()->startOfDay()->utc());
        }
        foreach (['invoiceCustomerId' => 'customer_id', 'invoiceSellerId' => 'user_id'] as $field => $column) {
            if (! empty($filters[$field])) {
                $query->where($column, $filters[$field]);
            }
        }
        $term = trim(mb_substr((string) ($filters['invoiceSearch'] ?? ''), 0, 160));
        if ($term !== '') {
            $number = WorkspaceAccess::digits(ltrim($term, '#'));
            $query->where(function (Builder $query) use ($term, $number): void {
                $query->where('customer_name', 'like', '%'.$term.'%');
                if (ctype_digit($number) && strlen($number) <= 15) {
                    $query->orWhere('id', Sale::idForInvoiceNumber($number));
                }
            });
        }
        foreach (['invoiceChannel' => ['channel', ['direct', 'pos']], 'invoicePayment' => ['payment_method', ['cash', 'card']]] as $key => [$column, $allowed]) {
            $value = (string) ($filters[$key] ?? '');
            if ($value !== '') {
                $query->where($column, in_array($value, $allowed, true) ? $value : '__invalid__');
            }
        }
        $returns = (string) ($filters['invoiceReturns'] ?? '');
        if ($returns === 'with') {
            $query->whereHas('items', fn ($items) => $items->where('returned_quantity', '>', 0));
        } elseif ($returns === 'none') {
            $query->whereDoesntHave('items', fn ($items) => $items->where('returned_quantity', '>', 0));
        } elseif ($returns !== '') {
            $query->whereRaw('1 = 0');
        }
        $period = (string) ($filters['invoicePeriod'] ?? '');
        if (in_array($period, ['7', '30'], true)) {
            $query->where('created_at', '>=', now('Asia/Tehran')->startOfDay()->subDays((int) $period - 1)->utc())
                ->where('created_at', '<', now('Asia/Tehran')->addDay()->startOfDay()->utc());
        } elseif ($period !== '') {
            $query->whereRaw('1 = 0');
        }

        return $query;
    }

    public function filters(array $input): array
    {
        return array_intersect_key($input, array_flip(['invoiceSearch', 'invoiceChannel', 'invoicePayment', 'invoiceReturns', 'invoicePeriod', 'invoiceSort', 'invoiceFrom', 'invoiceTo', 'invoiceCustomerId', 'invoiceSellerId']));
    }

    private function date(string $value, string $field): Carbon
    {
        try {
            $date = Jalalian::fromFormat('Y/m/d', $value);
            if ($date->format('Y/m/d') !== $value) {
                throw new \InvalidArgumentException;
            }

            return Carbon::createFromFormat('!Y-m-d', $date->toCarbon()->format('Y-m-d'), 'Asia/Tehran');
        } catch (\InvalidArgumentException|\OutOfRangeException $exception) {
            throw ValidationException::withMessages([$field => 'تاریخ شمسی معتبر وارد کنید.']);
        }
    }
}
