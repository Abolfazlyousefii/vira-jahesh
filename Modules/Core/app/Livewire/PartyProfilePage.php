<?php

namespace Modules\Core\Livewire;

use App\Support\ModuleAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Modules\Core\Actions\AttachPartySupplier;
use Modules\Core\Actions\PartyDirectory;
use Modules\Core\Actions\PartyWorkspaceAccess;
use Modules\Core\Actions\SavePartyProfile;
use Modules\Core\Models\PartyProfile;
use Modules\Core\Support\SalesResponsibilityAccess;
use Modules\Crm\Actions\CustomerFollowUps;
use Modules\Customers\Actions\CustomerDirectory;
use Modules\Inventory\Actions\WarehouseDocumentDirectory;
use Modules\Sales\Actions\CustomerSalesHistory;
use Modules\Sales\Actions\TransferDocumentDirectory;

class PartyProfilePage extends WorkspacePage
{
    protected string $module = 'Core';

    protected string $permission = 'panel.access';

    #[Locked]
    public int $partyId;

    #[Url]
    public string $tab = 'overview';

    public string $archiveReason = '';

    public function mount(int $partyId = 0): void
    {
        parent::mount();
        $this->partyId = $partyId;
    }

    public function addSupplier(AttachPartySupplier $attach, PartyWorkspaceAccess $access, SavePartyProfile $save): void
    {
        $this->guard();
        DB::transaction(function () use ($attach, $access, $save): void {
            $supplier = $attach->handle($this->partyId);
            if ($access->ready() && $supplier->wasRecentlyCreated) {
                $save->record($this->partyId, 'role_added');
            }
        });
        $this->notice = 'نقش تأمین‌کننده به همین پرونده اضافه شد.';
    }

    public function archive(SavePartyProfile $save): void
    {
        $this->guard();
        $save->archive($this->partyId, $this->archiveReason, false);
        $this->reset('archiveReason');
        $this->dispatch('party-archive-complete');
        $this->notice = 'پرونده بایگانی شد.';
    }

    public function restore(SavePartyProfile $save): void
    {
        $this->guard();
        $save->archive($this->partyId, $this->archiveReason, true);
        $this->reset('archiveReason');
        $this->dispatch('party-archive-complete');
        $this->notice = 'پرونده دوباره فعال شد.';
    }

    public function archiveFile(int $id, PartyDirectory $directory, PartyWorkspaceAccess $access, SavePartyProfile $save): void
    {
        $this->guard();
        $party = $directory->query()->findOrFail($this->partyId);
        abort_unless($access->ready() && $access->canEdit($party) && $access->canUsePrivate('notes', true), 403);
        DB::transaction(function () use ($id, $save): void {
            $count = DB::table('party_files')->where('party_id', $this->partyId)->where('id', $id)->where('kind', 'document')
                ->whereNull('archived_at')->update(['archived_at' => now()]);
            abort_unless($count, 404);
            $save->record($this->partyId, 'file_archived', (string) $id);
        });
    }

    public function render(PartyDirectory $directory, PartyWorkspaceAccess $access)
    {
        $party = $directory->query()->findOrFail($this->partyId);
        $modules = app(ModuleAccess::class);
        $user = auth()->user();
        $ready = $access->ready();
        $shared = $ready && $access->allRolesVisible($party);
        $sales = $party->customer_id && $modules->available('Sales') && $user->can('sales.view');
        $crm = $party->customer_id && $modules->available('Crm') && $user->can('crm.view');
        $buy = (bool) $party->supplier_id;
        $canEdit = $access->canEdit($party);
        $canTransfer = $party->customer_id && app(TransferDocumentDirectory::class)->canBrowse() && app(SalesResponsibilityAccess::class)->canTransfer('customers');
        $tabs = array_filter([
            'overview' => ['خلاصه پرونده', 'user-round'],
            'details' => ['مشخصات کامل', 'file-text'],
            'sales' => $sales ? ['فروش', 'shopping-bag'] : null,
            'purchases' => $buy ? ['خرید', 'truck'] : null,
            'followups' => $crm ? ['ارتباطات و پیگیری', 'calendar-days'] : null,
            'bank' => $shared && $access->canUsePrivate('bank') ? ['بانک و مالی', 'wallet-cards'] : null,
            'documents' => $shared && $access->canUsePrivate('notes') ? ['اسناد و فایل‌ها', 'files'] : null,
            'history' => $shared ? ['تاریخچه', 'history'] : null,
        ]);
        $current = isset($tabs[$this->tab]) ? $this->tab : 'overview';
        $fields = match ($current) {
            'overview' => $shared ? ['identity', 'contacts'] : [],
            'details' => [
                ...($shared ? ['identity', 'contacts', 'addresses', 'related'] : []),
                ...($party->customer_id ? ['customer'] : []),
                ...($buy ? ['supplier'] : []),
                ...($shared && $access->canUsePrivate('official') ? ['official'] : []),
            ],
            'bank' => ['bank'],
            'documents' => ['notes'],
            default => [],
        };
        $profile = $ready && $fields !== [] ? PartyProfile::select(['party_id', ...$fields])->find($party->id) : null;

        $summary = null;
        $salesWarning = null;
        if ($sales && $current === 'overview') {
            try {
                $summary = app(CustomerSalesHistory::class)->summary($party->customer_id);
            } catch (ValidationException $e) {
                $salesWarning = $e->errors()['profileTotals'][0] ?? 'جمع فروش در این نما در دسترس نیست.';
            }
        }
        $purchaseCount = $buy && $current === 'overview' ? app(WarehouseDocumentDirectory::class)->query([
            'kind' => 'purchase', 'supplier' => $party->supplier_id, 'status' => 'final',
        ])->count() : null;
        $nextAction = $crm && $current === 'overview' ? app(CustomerFollowUps::class)->directoryQuery()->where('customer_id', $party->customer_id)
            ->where('status', 'open')->orderBy('due_at')->orderBy('id')->first() : null;
        $records = match ($current) {
            'sales' => app(CustomerSalesHistory::class)->purchases($party->customer_id),
            'purchases' => app(WarehouseDocumentDirectory::class)->query(['kind' => 'purchase', 'supplier' => $party->supplier_id])
                ->orderByDesc('created_at')->orderBy('source')->orderByDesc('id')->paginate(10, ['*'], 'partyPurchasePage'),
            'followups' => app(CustomerFollowUps::class)->paginate($party->customer_id, 'all'),
            'documents' => DB::table('party_files')->where('party_id', $party->id)->where('kind', 'document')->whereNull('archived_at')
                ->leftJoin('users', 'users.id', '=', 'party_files.user_id')->orderByDesc('party_files.id')
                ->paginate(10, ['party_files.id', 'party_files.name', 'party_files.created_at', 'users.name as actor'], 'partyFilesPage'),
            'history' => DB::table('party_changes')->where('party_id', $party->id)->leftJoin('users', 'users.id', '=', 'party_changes.user_id')
                ->when(! $access->canUsePrivate('notes'), fn ($q) => $q->whereNotIn('event', ['file_downloaded', 'file_archived']))
                ->orderByDesc('party_changes.id')->paginate(10, ['event', 'reason', 'party_changes.created_at', 'users.name as actor'], 'partyHistoryPage'),
            default => null,
        };

        return view('core::livewire.party-profile', [
            'party' => $party, 'avatar' => $ready && DB::table('party_files')->where('party_id', $party->id)->where('kind', 'avatar')->whereNull('archived_at')->exists(),
            'tabs' => $tabs, 'current' => $current, 'profile' => $profile, 'summary' => $summary, 'salesWarning' => $salesWarning,
            'records' => $records, 'purchaseCount' => $purchaseCount, 'nextAction' => $nextAction,
            'legacyCustomer' => $party->customer_id && $current === 'details' ? app(CustomerDirectory::class)->find($party->customer_id) : null,
            'canAddRole' => $canEdit && $directory->canManage('customer') && $directory->canManage('supplier')
                && ($party->customer_id || app(SalesResponsibilityAccess::class)->employeeIds() === null),
            'canEdit' => $canEdit, 'canArchive' => $canEdit && $ready, 'canArchiveFile' => $canEdit && $access->canUsePrivate('notes', true),
            'canPurchase' => $buy && $directory->canManage('supplier') && ! $party->archived_at,
            'canSell' => $sales && $user->can('sales.manage') && ! $party->archived_at,
            'canFollowUp' => $crm && $user->can('crm.manage') && ! $party->archived_at,
            'canTransfer' => $canTransfer && ! $party->archived_at,
        ])->layoutData(['title' => 'پرونده '.$party->name]);
    }
}
