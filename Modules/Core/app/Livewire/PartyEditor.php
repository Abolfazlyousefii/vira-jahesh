<?php

namespace Modules\Core\Livewire;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\WithFileUploads;
use Modules\Core\Actions\PartyDirectory;
use Modules\Core\Actions\PartyWorkspaceAccess;
use Modules\Core\Actions\SavePartyProfile;
use Modules\Core\Models\PartyProfile;
use Modules\Core\Support\PartyFields;
use Modules\Core\Support\SalesResponsibilityAccess;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Customers\Actions\CustomerDirectory;
use Modules\Customers\Support\IranProvinces;
use Morilog\Jalali\Jalalian;

class PartyEditor extends WorkspacePage
{
    use WithFileUploads;

    protected string $module = 'Core';

    protected string $permission = 'panel.access';

    #[Locked]
    public ?int $partyId = null;

    #[Locked]
    public bool $editing = false;

    #[Locked]
    public int $version = 0;

    #[Locked]
    public string $token;

    #[Locked]
    public array $existingRoles = [];

    public string $name = '';

    public string $phone = '';

    public string $kind = 'person';

    public string $role = 'customer';

    public ?int $seller = null;

    public array $data = [
        'identity' => [], 'contacts' => [], 'addresses' => [], 'related' => [],
        'customer' => [], 'supplier' => [], 'bank' => [], 'official' => [], 'notes' => [],
    ];

    public $avatar;

    public $document;

    public string $documentTitle = '';

    public string $mode = 'complete';

    public string $section = 'identity';

    public function mount(?int $partyId = null, bool $editing = false): void
    {
        parent::mount();
        $this->partyId = $partyId;
        $this->editing = $editing;
        $this->token = (string) Str::uuid();
        $directory = app(PartyDirectory::class);
        $access = app(PartyWorkspaceAccess::class);
        $this->role = array_key_first($this->allowedRoles($directory));
        if ($partyId === null) {
            if (request()->query('role') === 'supplier' && isset($this->allowedRoles($directory)['supplier'])) {
                $this->role = 'supplier';
            }

            return;
        }

        $party = $directory->query('', $editing ? '' : 'supplier')->findOrFail($partyId);
        abort_if($editing && ! $access->canEdit($party), 403);
        $this->name = $party->name;
        $this->kind = $party->kind ?? 'person';
        if (! $editing) {
            return;
        }

        $this->phone = $party->customer_phone ?: ($party->supplier_phone ?? '');
        $this->existingRoles = array_keys(array_filter(['customer' => $party->customer_id, 'supplier' => $party->supplier_id]));
        $this->role = count($this->existingRoles) === 2 ? 'both' : $this->existingRoles[0];
        $profile = $access->ready() ? PartyProfile::find($partyId) : null;
        $this->version = (int) $profile?->version;
        foreach (array_keys($this->data) as $key) {
            if ($profile && (! in_array($key, PartyWorkspaceAccess::PRIVATE_SECTIONS, true) || $access->canUsePrivate($key, true))) {
                $this->data[$key] = $profile->{$key} ?? [];
            }
        }
        if (filled($this->data['identity']['date'] ?? null)) {
            $this->data['identity']['jalali_date'] = Jalalian::fromCarbon(Carbon::parse($this->data['identity']['date'], 'Asia/Tehran'))->format('Y/m/d');
            unset($this->data['identity']['date']);
        }
        if ($this->data['addresses'] === [] && ($party->province || $party->city || $party->customer_id)) {
            $customer = $party->customer_id ? app(CustomerDirectory::class)->find($party->customer_id) : null;
            if ($customer?->address) {
                $this->data['addresses'][] = ['country' => 'ایران', 'province' => $party->province, 'city' => $party->city, 'address' => $customer->address];
            }
        }
    }

    public function setRole(string $role): void
    {
        abort_unless(isset($this->allowedRoles(app(PartyDirectory::class))[$role]), 403);
        $this->role = $role;
    }

    #[Locked]
    public ?string $calendarMonth = null;

    public function openCalendar(): void
    {
        $this->guard();
        $date = WorkspaceAccess::digits((string) ($this->data['identity']['jalali_date'] ?? ''));
        $this->calendarMonth = preg_match('/^(1[34][0-9]{2})\/(0[1-9]|1[0-2])\/[0-9]{2}$/D', $date)
            ? substr($date, 0, 7) : Jalalian::fromCarbon(now('Asia/Tehran'))->format('Y/m');
    }

    public function setCalendarMonth(int $year, int $month): void
    {
        $this->guard();
        abort_unless($this->calendarMonth !== null && $year >= 1300 && $year <= 1499 && $month >= 1 && $month <= 12, 422);
        $this->calendarMonth = sprintf('%04d/%02d', $year, $month);
    }

    public function pickCalendarDay(int $day): void
    {
        $this->guard();
        abort_unless($this->calendarMonth !== null, 422);
        $month = Jalalian::fromFormat('Y/m/d', $this->calendarMonth.'/01');
        abort_unless($day >= 0 && $day <= $month->getMonthDays(), 422);
        $this->data['identity']['jalali_date'] = $day ? $this->calendarMonth.'/'.sprintf('%02d', $day) : '';
        $this->calendarMonth = null;
        $this->dispatch('party-date-picked');
    }

    public function addRow(string $section): void
    {
        $this->guard();
        abort_unless(in_array($section, PartyFields::REPEATED, true) && isset($this->sections()[$section]), 403);
        if (count($this->data[$section]) < 12) {
            $this->data[$section][] = match ($section) {
                'contacts' => ['type' => 'mobile'],
                'addresses' => ['country' => 'ایران'],
                default => [],
            };
        }
    }

    public function removeRow(string $section, int $index): void
    {
        $this->guard();
        abort_unless(in_array($section, PartyFields::REPEATED, true) && isset($this->sections()[$section]), 403);
        unset($this->data[$section][$index]);
        $this->data[$section] = array_values($this->data[$section]);
        $this->resetValidation();
    }

    public function updatedData(mixed $value, string $path): void
    {
        if (! $value || ! preg_match('/^(contacts|addresses|bank)\.([0-9]+)\.(primary|shipping|billing)$/D', $path, $parts)) {
            return;
        }
        [, $section, $index, $key] = $parts;
        foreach ($this->data[$section] as $i => $row) {
            if ($i !== (int) $index) {
                $this->data[$section][$i][$key] = false;
            }
        }
    }

    public function save(PartyDirectory $directory, SavePartyProfile $save): void
    {
        $this->guard();
        abort_unless(isset($this->allowedRoles($directory)[$this->role]), 403);
        $this->resetErrorBag();
        try {
            $this->name = trim($this->name);
            if ($this->name === '') {
                $identity = $this->data['identity'] ?? [];
                $candidate = $this->kind === 'business'
                    ? ($identity['legal_name'] ?? '')
                    : implode(' ', array_filter([$identity['first_name'] ?? '', $identity['last_name'] ?? ''], 'is_string'));
                $this->name = is_string($candidate) ? trim($candidate) : '';
            }
            $data = $this->validate([
                'name' => 'required|string|max:120', 'kind' => 'required|in:person,business', 'phone' => 'nullable|string|max:32',
                'seller' => 'nullable|integer', 'avatar' => 'nullable|image|mimes:jpeg,png,webp|max:2048',
                'document' => 'nullable|file|mimes:pdf,jpeg,png,webp|max:5120',
                'documentTitle' => 'required_with:document|nullable|string|max:160',
            ], [], ['name' => 'نام شخص', 'kind' => 'نوع شخصیت', 'phone' => 'شماره تماس', 'seller' => 'مسئول فروش', 'avatar' => 'تصویر شخص', 'document' => 'مدرک', 'documentTitle' => 'عنوان مدرک']);
            $id = $save->handle([
                'name' => trim($data['name']), 'kind' => $data['kind'], 'phone' => $data['phone'] ?? '',
                'seller' => $data['seller'], 'role' => $this->role, 'data' => $this->data, 'document_title' => trim($data['documentTitle'] ?? ''),
            ], $this->token, $this->partyId, $this->version, $this->editing, array_filter(['avatar' => $this->avatar, 'document' => $this->document]));
        } catch (ValidationException $e) {
            $this->dispatch('party-invalid');
            $key = array_key_first($e->errors());
            $section = explode('.', $key)[1] ?? match ($key) {
                'phone' => $this->mode === 'quick' ? 'identity' : 'contacts',
                'document', 'documentTitle' => 'notes',
                default => 'identity',
            };
            $this->section = in_array($section, ['customer', 'supplier'], true) ? 'trade' : $section;
            if ($this->section !== 'identity') {
                $this->mode = 'complete';
            }
            throw $e;
        }

        if ($this->partyId !== null) {
            session()->flash('party_status', 'پرونده ذخیره شد.');
            $this->redirectRoute('panel.parties.show', $id);

            return;
        }

        session()->flash('party_status', 'شخص جدید ثبت شد.');
        $this->redirectRoute('panel.parties');
    }

    public function render(PartyDirectory $directory)
    {
        $this->guard();
        $roles = $this->allowedRoles($directory);
        if ($this->editing) {
            abort_unless(app(PartyWorkspaceAccess::class)->canEdit($directory->query()->findOrFail($this->partyId)), 403);
        }
        $sections = $this->sections();
        $current = isset($sections[$this->section]) && $this->mode === 'complete' ? $this->section : 'identity';
        $scope = app(SalesResponsibilityAccess::class);
        $sellers = ! $this->editing ? $scope->assignmentCandidates()->pluck('name', 'id') : collect();

        return view('core::livewire.party-editor', [
            'roles' => $roles, 'sections' => $sections, 'current' => $current,
            'provinces' => IranProvinces::all(), 'sellers' => $sellers,
            'calendar' => $this->calendarMonth ? Jalalian::fromFormat('Y/m/d', $this->calendarMonth.'/01') : null,
            'hasAvatar' => $this->editing && app(PartyWorkspaceAccess::class)->ready() && DB::table('party_files')->where('party_id', $this->partyId)->where('kind', 'avatar')->whereNull('archived_at')->exists(),
        ])->layoutData(['title' => $this->editing ? 'ویرایش شخص' : 'افزودن شخص']);
    }

    private function sections(): array
    {
        $access = app(PartyWorkspaceAccess::class);

        return array_filter(PartyFields::SECTIONS, fn (string $section) => $section === 'identity'
            || ($access->ready() && ($this->partyId === null || $this->editing)
                && (! in_array($section, PartyWorkspaceAccess::PRIVATE_SECTIONS, true) || $access->canUsePrivate($section, true))), ARRAY_FILTER_USE_KEY);
    }

    private function allowedRoles(PartyDirectory $directory): array
    {
        $customer = $directory->canManage('customer');
        $supplier = $directory->canManage('supplier');
        abort_unless($customer || $supplier, 403);
        $global = app(SalesResponsibilityAccess::class)->employeeIds() === null;
        if ($this->partyId !== null && ! $this->editing) {
            abort_unless($customer && $supplier && $global, 403);

            return ['customer' => 'مشتری'];
        }

        return array_filter([
            'customer' => $customer ? 'مشتری' : null,
            'supplier' => $supplier ? 'تأمین‌کننده' : null,
            'both' => $customer && $supplier && (! $this->editing || $global || in_array('customer', $this->existingRoles, true)) ? 'مشتری و تأمین‌کننده' : null,
        ]);
    }
}
