<?php

namespace Modules\Customers\Actions;

use App\Support\ModuleAccess;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Core\Models\Party;
use Modules\Core\Support\IranianMobile;
use Modules\Core\Support\SalesResponsibilityAccess;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Customers\Models\Customer;
use Modules\Customers\Support\IranProvinces;
use Modules\Inventory\Actions\SupplierDirectory;

/** Shared identity write path; never disclose a hidden duplicate. */
final class SaveCustomer
{
    public function handle(array $form, ?int $id = null, bool $selectExisting = false, ?int $partyId = null, ?int $initialEmployeeId = null): Customer
    {
        WorkspaceAccess::check('Customers', 'customers.manage');
        if ($partyId !== null) {
            abort_if($id !== null || $selectExisting || ! Party::supportsProfile('customers') || ! Party::supportsProfile('suppliers'), 422);
            WorkspaceAccess::check('Customers', 'customers.view');
            WorkspaceAccess::check('Inventory', 'inventory.manage');
            // A restricted customer scope cannot determine whether a supplier has a hidden customer role.
            abort_unless(app(SalesResponsibilityAccess::class)->employeeIds() === null, 403);
            abort_unless(app(SupplierDirectory::class)->visible()->where('party_id', $partyId)->exists(), 404);
        }
        $customer = $id !== null ? app(CustomerDirectory::class)->find($id) : new Customer;
        foreach (['name', 'mobile', 'email', 'province', 'city', 'address', 'note'] as $field) {
            if (isset($form[$field]) && is_string($form[$field])) {
                $form[$field] = trim($form[$field]);
            }
        }
        if (is_string($form['mobile'] ?? null)) {
            $form['mobile'] = IranianMobile::normalize($form['mobile']);
        }
        $form['customer_type'] ??= $customer->customer_type ?? 'person';
        $data = Validator::make($form, [
            'name' => 'required|string|max:120', 'mobile' => ['required', 'regex:/^09[0-9]{9}$/'],
            'customer_type' => 'required|in:person,business', 'email' => 'nullable|email|max:190',
            'province' => ['nullable', Rule::in(IranProvinces::all())],
            'city' => 'nullable|string|max:100', 'address' => 'nullable|string|max:1000', 'note' => 'nullable|string|max:2000',
        ], [], ['name' => 'نام مشتری', 'mobile' => 'شماره تماس', 'customer_type' => 'نوع مشتری', 'email' => 'ایمیل', 'province' => 'استان', 'city' => 'شهر', 'address' => 'نشانی', 'note' => 'یادداشت'])->validate();
        $duplicate = Customer::where('mobile', $data['mobile'])->when($id !== null, fn ($q) => $q->whereKeyNot($id))->first();
        if ($duplicate) {
            return $this->duplicate($duplicate, $selectExisting && $id === null);
        }
        try {
            return DB::transaction(function () use ($id, $data, $partyId, $initialEmployeeId): Customer {
                $customer = $id === null ? new Customer : app(CustomerDirectory::class)->visible()->lockForUpdate()->findOrFail($id);
                if (! $customer->exists) {
                    $scope = app(SalesResponsibilityAccess::class);
                    if ($initialEmployeeId !== null) {
                        abort_unless($scope->assignmentCandidates()->contains('id', $initialEmployeeId), 403);
                    }
                    $customer->assigned_employee_id = $initialEmployeeId ?? $scope->initialAssigneeId();
                }
                if (! Party::supportsProfile('customers')) {
                    $customer->fill($data)->save();

                    return $customer;
                }

                $identityId = $partyId ?? $customer->party_id;
                $party = $identityId ? Party::lockForUpdate()->findOrFail($identityId) : new Party;
                if ($partyId !== null) {
                    abort_if(Customer::where('party_id', $partyId)->exists(), 409);
                    $data['name'] = $party->name;
                    $data['customer_type'] = $party->kind ?? $data['customer_type'];
                }
                $party->fill(['name' => $data['name'], 'kind' => $data['customer_type']]);
                $suppliers = app(SupplierDirectory::class);
                if ($party->exists && $party->isDirty() && $suppliers->hasPartyRole($party->id)) {
                    if (! app(ModuleAccess::class)->available('Inventory') || ! auth()->user()->can('inventory.view') || ! auth()->user()->can('inventory.manage')) {
                        throw ValidationException::withMessages(['name' => 'امکان تغییر مشخصات هویتی این پرونده با دسترسی فعلی وجود ندارد.']);
                    }
                    $suppliers->syncPartyName($party->id, $party->name);
                }
                $party->save();
                $customer->party_id = $party->id;
                $customer->fill($data)->save();

                return $customer;
            }, 3);
        } catch (UniqueConstraintViolationException $e) {
            $duplicate = Customer::where('mobile', $data['mobile'])->when($id !== null, fn ($q) => $q->whereKeyNot($id))->first();
            if ($duplicate) {
                return $this->duplicate($duplicate, $selectExisting && $id === null);
            }
            // Some engines report the constraint even when the conflicting write is gone by retry time.
            if (preg_match('/\bcustomers\.mobile\b|\bcustomers_mobile_unique\b/i', (string) ($e->errorInfo[2] ?? ''))) {
                throw $this->duplicateError();
            }
            throw $e;
        }
    }

    private function duplicate(Customer $customer, bool $select): Customer
    {
        if ($select && app(CustomerDirectory::class)->visible()->whereKey($customer->id)->exists()) {
            return $customer;
        }
        throw $this->duplicateError();
    }

    private function duplicateError(): ValidationException
    {
        return ValidationException::withMessages(['mobile' => 'این شماره قابل ثبت نیست؛ شماره را بررسی کنید یا با مسئول مجموعه هماهنگ کنید.']);
    }
}
