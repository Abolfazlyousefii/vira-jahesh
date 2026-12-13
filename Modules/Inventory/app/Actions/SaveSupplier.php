<?php

namespace Modules\Inventory\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Modules\Core\Models\Party;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Customers\Actions\CustomerDirectory;
use Modules\Customers\Models\Customer;
use Modules\Inventory\Models\Supplier;

final class SaveSupplier
{
    public function handle(string $name, string $phone = '', ?string $kind = null): Supplier
    {
        WorkspaceAccess::check('Inventory', 'inventory.manage');
        $data = Validator::make(['name' => trim($name), 'phone' => WorkspaceAccess::digits($phone) ?: null, 'kind' => $kind], [
            'name' => 'required|string|max:120',
            'phone' => ['nullable', 'regex:/^(?=.*[0-9])[0-9+() -]{5,20}$/'],
            'kind' => 'nullable|in:person,business',
        ], [], ['name' => 'نام تأمین‌کننده', 'phone' => 'شماره تماس تأمین‌کننده', 'kind' => 'نوع شخصیت'])->validate();

        if (! Party::supportsProfile('suppliers')) {
            return Supplier::create(['name' => $data['name'], 'phone' => $data['phone']]);
        }

        return DB::transaction(function () use ($data): Supplier {
            $party = Party::create(['name' => $data['name'], 'kind' => $data['kind']]);
            $supplier = new Supplier(['name' => $party->name, 'phone' => $data['phone']]);
            $supplier->party_id = $party->id;
            $supplier->save();

            return $supplier;
        }, 3);
    }

    /** Called with the Party locked by the role-attachment transaction. */
    public function attach(Party $party): Supplier
    {
        WorkspaceAccess::check('Inventory', 'inventory.manage');
        WorkspaceAccess::check('Customers', 'customers.manage');
        abort_unless(Party::supportsProfile('customers') && Party::supportsProfile('suppliers'), 404);
        abort_unless(app(CustomerDirectory::class)->visible()->where('party_id', $party->id)->exists(), 404);

        $existing = Supplier::where('party_id', $party->id)->first();
        if ($existing) {
            return $existing;
        }

        $supplier = new Supplier(['name' => $party->name]);
        $supplier->party_id = $party->id;
        $supplier->save();

        return $supplier;
    }

    public function updateForParty(int $id, string $name, string $phone, string $kind): Supplier
    {
        WorkspaceAccess::check('Inventory', 'inventory.manage');
        $data = Validator::make(['name' => trim($name), 'phone' => WorkspaceAccess::digits($phone) ?: null, 'kind' => $kind], [
            'name' => 'required|string|max:120',
            'phone' => ['nullable', 'regex:/^(?=.*[0-9])[0-9+() -]{5,20}$/'],
            'kind' => 'required|in:person,business',
        ], [], ['name' => 'نام تأمین‌کننده', 'phone' => 'شماره تماس تأمین‌کننده', 'kind' => 'نوع شخصیت'])->validate();

        return DB::transaction(function () use ($id, $data): Supplier {
            $supplier = app(SupplierDirectory::class)->visible()->findOrFail($id);
            $party = Party::lockForUpdate()->findOrFail($supplier->party_id);
            abort_if(Party::supportsProfile('customers') && Customer::where('party_id', $party->id)->exists(), 403);
            $party->update(['name' => $data['name'], 'kind' => $data['kind']]);
            $supplier->update(['name' => $data['name'], 'phone' => $data['phone']]);

            return $supplier;
        });
    }
}
