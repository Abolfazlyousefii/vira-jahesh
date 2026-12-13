<?php

namespace Modules\Inventory\Livewire;

use Livewire\Attributes\Url;
use Modules\Core\Livewire\WorkspacePage;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Inventory\Actions\ReservationDirectory;
use Modules\Inventory\Models\Warehouse;
use Modules\Sales\Actions\ReservationDocumentReferences;

final class WarehouseReservationsPage extends WorkspacePage
{
    protected string $module = 'Inventory';

    protected string $permission = 'inventory.view';

    #[Url]
    public string $warehouse = '';

    #[Url(except: 'active')]
    public string $status = 'active';

    public function updatedWarehouse(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function showStatus(string $status): void
    {
        $this->guard();
        abort_unless(isset(ReservationDirectory::FILTERS[$status]), 422);
        $this->status = $status;
        $this->resetPage();
    }

    public function render()
    {
        $status = isset(ReservationDirectory::FILTERS[$this->status]) ? $this->status : 'active';
        $warehouse = WorkspaceAccess::digits($this->warehouse);
        $data = app(ReservationDirectory::class)->view($this->search, ctype_digit($warehouse) ? $warehouse : '', $status);
        $sources = $data['rows']->getCollection()->pluck('source')->unique()->all();

        return view('inventory::livewire.warehouse-reservations', [
            ...$data, 'warehouses' => Warehouse::orderBy('name')->get(['id', 'name']),
            'statusFilter' => $status, 'filters' => ReservationDirectory::FILTERS, 'outcomes' => ReservationDirectory::OUTCOMES,
            'references' => app(ReservationDocumentReferences::class)->visibleFor($sources),
        ])->layoutData(['title' => 'رزرو موجودی']);
    }
}
