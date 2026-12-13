<?php

namespace Modules\Inventory\Livewire;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Modules\Core\Livewire\WorkspacePage;
use Modules\Inventory\Actions\CreateWarehouse;
use Modules\Inventory\Actions\SetCentralWarehouse;
use Modules\Inventory\Models\StockBalance;
use Modules\Inventory\Models\Warehouse;
use Modules\Inventory\Models\WarehouseTransferShortcut;

class WarehouseSettingsPage extends WorkspacePage
{
    protected string $module = 'Inventory';

    protected string $permission = 'settings.manage';

    #[Locked]
    public bool $editor = false;

    #[Locked]
    public ?int $warehouseId = null;

    #[Locked]
    public ?int $shortcutId = null;

    public array $form = ['name' => '', 'location' => '', 'custodian' => '', 'purpose' => ''];

    public array $shortcut = ['name' => '', 'warehouse_id' => '', 'target_warehouse_id' => ''];

    public string $centralWarehouseId = '';

    public function mount(bool $editor = false, ?int $warehouseId = null): void
    {
        $this->authorizeSettings();
        $this->editor = $editor;
        $this->warehouseId = $warehouseId;
        $this->centralWarehouseId = (string) Warehouse::central()->value('id');
        if ($warehouseId) {
            $warehouse = Warehouse::findOrFail($warehouseId);
            foreach (array_keys($this->form) as $field) {
                $this->form[$field] = (string) $warehouse->$field;
            }
        }
    }

    public function saveWarehouse(): void
    {
        $this->authorizeSettings();
        abort_unless($this->editor, 404);
        try {
            app(CreateWarehouse::class)->handle($this->form, $this->warehouseId);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(collect($exception->errors())->mapWithKeys(fn ($errors, $field) => ['form.'.$field => $errors])->all());
        }
        session()->flash('notice', $this->warehouseId ? 'مشخصات انبار ذخیره شد.' : 'انبار جدید با موجودی صفر تعریف شد.');
        $this->redirectRoute('panel.warehouse-settings');
    }

    public function setCentralWarehouse(): void
    {
        $this->authorizeSettings();
        $this->validate(['centralWarehouseId' => 'required|integer|exists:warehouses,id'], [], ['centralWarehouseId' => 'انبار مرکزی']);
        app(SetCentralWarehouse::class)->handle((int) $this->centralWarehouseId);
        $this->notice = 'انبار مرکزی دریافت خرید تعیین شد.';
    }

    public function editShortcut(?int $id = null): void
    {
        $this->authorizeSettings();
        $this->resetValidation();
        $this->reset('shortcut');
        $this->shortcutId = $id;
        if ($id) {
            $model = WarehouseTransferShortcut::findOrFail($id);
            $this->shortcut = collect($model->only(array_keys($this->shortcut)))->map(fn ($value) => (string) $value)->all();
        }
        $this->dispatch('warehouse-shortcut-open');
    }

    public function saveShortcut(): void
    {
        $this->authorizeSettings();
        $model = $this->shortcutId ? WarehouseTransferShortcut::findOrFail($this->shortcutId) : new WarehouseTransferShortcut;
        $this->shortcut['name'] = trim($this->shortcut['name']);
        $data = $this->validate([
            'shortcut.name' => ['required', 'string', 'max:100', Rule::unique('warehouse_transfer_shortcuts', 'name')->ignore($model)],
            'shortcut.warehouse_id' => 'required|integer|exists:warehouses,id',
            'shortcut.target_warehouse_id' => 'required|integer|different:shortcut.warehouse_id|exists:warehouses,id',
        ], ['shortcut.target_warehouse_id.different' => 'مبدأ و مقصد باید متفاوت باشند.'], ['shortcut.name' => 'نام میان‌بر', 'shortcut.warehouse_id' => 'مبدأ', 'shortcut.target_warehouse_id' => 'مقصد'])['shortcut'];
        DB::transaction(function () use ($model, $data): void {
            $model->fill($data)->save();
            activity('inventory')->performedOn($model)->withProperties($data)->log('warehouse.shortcut.saved');
        });
        $this->notice = 'میان‌بر انتقال ذخیره شد.';
        $this->dispatch('warehouse-shortcut-close');
    }

    public function render()
    {
        $this->authorizeSettings();
        $warehouses = Warehouse::orderByRaw("CASE purpose WHEN 'central' THEN 0 WHEN 'returns' THEN 1 WHEN 'waste' THEN 2 ELSE 3 END")->orderBy('name')->get();

        return view($this->editor ? 'inventory::livewire.warehouse-settings-editor' : 'inventory::livewire.warehouse-settings', [
            'warehouses' => $warehouses,
            'stockCounts' => $this->editor ? [] : StockBalance::where('quantity', '>', 0)->selectRaw('warehouse_id, COUNT(*) as n')->groupBy('warehouse_id')->pluck('n', 'warehouse_id'),
            'shortcuts' => $this->editor ? collect() : WarehouseTransferShortcut::with(['warehouse', 'target'])->orderBy('name')->get(),
        ])->layoutData(['title' => 'تنظیمات انبار و لجستیک']);
    }

    private function authorizeSettings(): void
    {
        $this->guard();
        $this->guard('inventory.view');
        $this->guard('inventory.manage');
    }
}
