<?php

namespace Modules\Customers\Actions;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Core\Support\IranianMobile;
use Modules\Core\Support\SalesResponsibilityAccess;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Customers\Models\Customer;
use Modules\Customers\Support\IranProvinces;

/** Shared identity write path; never disclose a hidden duplicate. */
final class SaveCustomer
{
    public function handle(array $form, ?int $id = null, bool $selectExisting = false): Customer
    {
        WorkspaceAccess::check('Customers', 'customers.manage');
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
            if (! $customer->exists) {
                $customer->assigned_employee_id = app(SalesResponsibilityAccess::class)->initialAssigneeId();
            }
            $customer->fill($data)->save();

            return $customer;
        } catch (UniqueConstraintViolationException $e) {
            $duplicate = Customer::where('mobile', $data['mobile'])->when($id !== null, fn ($q) => $q->whereKeyNot($id))->first();
            if (! $duplicate) {
                throw $e;
            }

            return $this->duplicate($duplicate, $selectExisting && $id === null);
        }
    }

    private function duplicate(Customer $customer, bool $select): Customer
    {
        if ($select && app(CustomerDirectory::class)->visible()->whereKey($customer->id)->exists()) {
            return $customer;
        }
        throw ValidationException::withMessages(['mobile' => 'این شماره قابل ثبت نیست؛ شماره را بررسی کنید یا با مسئول مجموعه هماهنگ کنید.']);
    }
}
