<?php

namespace Modules\Core\Livewire;

use App\Support\ModuleAccess;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Modules\Core\Actions\PartyDirectory;
use Modules\Core\Actions\PartyWorkspaceAccess;
use Modules\Core\Support\PartyFields;
use Modules\Core\Support\SalesResponsibilityAccess;
use Modules\Customers\Support\IranProvinces;
use Modules\Sales\Actions\TransferDocumentDirectory;

class PartiesPage extends WorkspacePage
{
    protected string $module = 'Core';

    protected string $permission = 'panel.access';

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $role = '';

    #[Url]
    public string $kind = '';

    #[Url]
    public string $province = '';

    #[Url]
    public string $seller = '';

    #[Url]
    public string $group = '';

    #[Url]
    public string $status = 'active';

    #[Url]
    public string $sort = 'newest';

    #[Locked]
    public int $limit = 24;

    public array $selected = [];

    public bool $allResults = false;

    public function updated($name): void
    {
        if (in_array($name, ['search', 'role', 'kind', 'province', 'seller', 'group', 'status', 'sort'], true)) {
            $this->resetDirectory();
        }
    }

    public function updatedSearch(): void
    {
        $this->resetDirectory();
    }

    public function resetFilters(): void
    {
        $this->reset('search', 'role', 'kind', 'province', 'seller', 'group', 'status', 'sort');
        $this->resetDirectory();
    }

    public function filterRole(string $role): void
    {
        $this->role = $role;
        $this->status = 'active';
        $this->resetDirectory();
    }

    public function restoreRows(int $limit): void
    {
        $this->guard();
        $this->limit = min(240, max(24, $limit));
    }

    public function more(): void
    {
        $this->guard();
        $this->limit += 24;
    }

    public function selectVisible(PartyDirectory $directory): void
    {
        $visible = $this->records($directory)->limit($this->limit)->pluck('parties.id')->map(fn ($id) => (string) $id)->all();
        $selection = $this->safeSelected();
        $this->selected = array_diff($visible, $selection) === [] ? array_values(array_diff($selection, $visible)) : array_values(array_unique([...$selection, ...$visible]));
        $this->allResults = false;
    }

    public function selectAll(): void
    {
        $this->selected = [];
        $this->allResults = ! $this->allResults;
    }

    public function output(string $format): void
    {
        $this->guard();
        abort_unless(in_array($format, ['print', 'export'], true), 404);
        $selected = $this->safeSelected();
        $filters = $this->filters();
        if (! $this->allResults && $selected !== []) {
            if (count($selected) > 500) {
                $this->notice = 'حداکثر ۵۰۰ ردیف انتخابی در هر خروجی مجاز است. برای خروجی همه نتایج از گزینهٔ انتخاب همه استفاده کنید.';

                return;
            }
            $filters['ids'] = implode(',', $selected);
        }
        $this->redirectRoute('panel.parties.'.$format, ['q' => $this->search, 'role' => $this->role, 'sort' => $this->sort, ...$filters]);
    }

    private function safeSelected(): array
    {
        return array_values(array_filter(array_slice($this->selected, 0, 501), fn ($id) => is_scalar($id) && preg_match('/^[0-9]{1,18}$/D', (string) $id)));
    }

    private function resetDirectory(): void
    {
        $this->reset('limit', 'selected', 'allResults', 'notice');
    }

    private function filters(): array
    {
        return [
            'kind' => $this->kind, 'province' => mb_substr($this->province, 0, 190),
            'seller' => ctype_digit($this->seller) ? $this->seller : '', 'group' => mb_substr($this->group, 0, 190),
            'status' => array_key_exists($this->status, PartyDirectory::STATUS_LABELS) ? $this->status : 'active',
        ];
    }

    private function records(PartyDirectory $directory)
    {
        return $directory->ordered($directory->query($this->search, $this->role, $this->filters()), $this->sort, $this->search);
    }

    public function render(PartyDirectory $directory, PartyWorkspaceAccess $access)
    {
        $query = $directory->query($this->search, $this->role, $this->filters());
        $customer = $directory->canView('customer');
        $supplier = $directory->canView('supplier');
        $cards = ['' => ['همه اشخاص فعال', 'users-round', 'teal']];
        if ($customer) {
            $cards['customer-only'] = ['فقط مشتری', 'shopping-bag', 'blue'];
        }
        if ($supplier) {
            $cards['supplier-only'] = ['فقط تأمین‌کننده', 'truck', 'green'];
        }
        if ($customer && $supplier) {
            $cards['both'] = ['دارای هر دو نقش', 'layers', 'violet'];
        }
        $metrics = $directory->query('', '', ['status' => 'active'])->toBase()->select([])->selectRaw(
            'count(*) as total, '.($customer && $supplier
                ? 'sum(case when visible_supplier.id is null then 1 else 0 end) as only_customers, sum(case when visible_customer.id is null then 1 else 0 end) as only_suppliers, sum(case when visible_customer.id is not null and visible_supplier.id is not null then 1 else 0 end) as both_roles'
                : ($customer ? 'count(*) as only_customers, 0 as only_suppliers, 0 as both_roles' : '0 as only_customers, count(*) as only_suppliers, 0 as both_roles'))
        )->first();
        $counts = ['' => $metrics->total, 'customer-only' => $metrics->only_customers, 'supplier-only' => $metrics->only_suppliers, 'both' => $metrics->both_roles];
        $parties = $this->records($directory)->limit($this->limit)->get();
        $modules = app(ModuleAccess::class);
        $flags = [
            'sell' => $customer && $modules->available('Sales') && auth()->user()->can('sales.view') && auth()->user()->can('sales.manage'),
            'buy' => $directory->canManage('supplier'),
            'followup' => $customer && $modules->available('Crm') && auth()->user()->can('crm.view') && auth()->user()->can('crm.manage'),
            'transfer' => $customer && app(TransferDocumentDirectory::class)->canBrowse() && app(SalesResponsibilityAccess::class)->canTransfer('customers'),
        ];
        $avatars = $access->ready() ? DB::table('party_files')->where('kind', 'avatar')->whereNull('archived_at')
            ->whereIn('party_id', $parties->modelKeys())->pluck('party_id')->flip() : collect();
        $sellers = $customer ? app(SalesResponsibilityAccess::class)->employees()->orderBy('name')->pluck('name', 'id') : collect();

        return view('core::livewire.parties', [
            'parties' => $parties, 'total' => $query->count(), 'roles' => $directory->roles(),
            'cards' => $cards, 'counts' => $counts, 'customerAccess' => $customer,
            'canCreate' => $directory->canManage('customer') || $directory->canManage('supplier'),
            'manageCustomer' => $directory->canManage('customer'),
            'flags' => $flags, 'avatars' => $avatars, 'sellers' => $sellers,
            'provinces' => IranProvinces::all(), 'groups' => $directory->groups(),
            'term' => PartyFields::normalize($this->search),
        ])->layoutData(['title' => 'اشخاص و طرف‌حساب‌ها']);
    }
}
