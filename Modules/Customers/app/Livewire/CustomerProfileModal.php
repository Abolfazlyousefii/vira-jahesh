<?php

namespace Modules\Customers\Livewire;

use App\Support\ModuleAccess;
use Illuminate\Validation\ValidationException;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Crm\Actions\CustomerFollowUps;
use Modules\Customers\Actions\CustomerDirectory;
use Modules\Sales\Actions\CustomerSalesHistory;
use Morilog\Jalali\Jalalian;

class CustomerProfileModal extends CustomerProfilePage
{
    public int $calendarYear = 1405;

    public int $calendarMonth = 1;

    public int $calendarDay = 1;

    public function mount(int $customerId = 0): void
    {
        parent::mount($customerId);
        $today = Jalalian::fromCarbon(now('Asia/Tehran'));
        $this->calendarYear = $today->getYear();
        $this->calendarMonth = $today->getMonth();
        $this->calendarDay = $today->getDay();
    }

    public function setTab(string $tab): void
    {
        if ($tab === 'returns') {
            $this->guard();
            WorkspaceAccess::check('Sales', 'sales.view');
            $this->activeTab = $tab;

            return;
        }
        parent::setTab($tab);
    }

    public function changeMonth(int $direction): void
    {
        $this->guard();
        WorkspaceAccess::check('Crm', 'crm.view');
        abort_unless(in_array($direction, [-1, 1], true), 422);
        $this->validateCalendar();
        $index = $this->calendarYear * 12 + $this->calendarMonth - 1 + $direction;
        abort_unless(intdiv($index, 12) >= 1300 && intdiv($index, 12) <= 1499, 422);
        $this->calendarYear = intdiv($index, 12);
        $this->calendarMonth = $index % 12 + 1;
        $this->selectDay(1);
    }

    private function validateCalendar(): void
    {
        $this->validate(['calendarYear' => 'integer|between:1300,1499', 'calendarMonth' => 'integer|between:1,12', 'calendarDay' => 'integer|between:1,31']);
    }

    public function selectDay(int $day): void
    {
        $this->guard();
        WorkspaceAccess::check('Crm', 'crm.view');
        abort_unless($day >= 1 && $day <= 31, 422);
        $this->calendarDay = $day;
        $this->validateCalendar();
        $calendar = app(CustomerFollowUps::class)->calendar($this->customerId, $this->calendarYear, $this->calendarMonth, $day, 'all');
        $this->calendarDay = $calendar['day'];
        $this->followUpForm['due_date'] = sprintf('%04d/%02d/%02d', $this->calendarYear, $this->calendarMonth, $this->calendarDay);
        $this->resetPage('calendarPage');
    }

    public function updatedFollowUpFilter(): void
    {
        parent::updatedFollowUpFilter();
        $this->resetPage('calendarPage');
    }

    public function render()
    {
        $this->guard();
        $customer = app(CustomerDirectory::class)->find($this->customerId)->load('phoneNumbers');
        $access = app(ModuleAccess::class);
        $canSales = $access->available('Sales') && auth()->user()->can('sales.view');
        $canCrm = $access->available('Crm') && auth()->user()->can('crm.view');
        $summary = null;
        $summaryError = '';
        if ($canSales) {
            try {
                $summary = app(CustomerSalesHistory::class)->summary($this->customerId);
            } catch (ValidationException $e) {
                $summaryError = $e->errors()['profileTotals'][0] ?? throw $e;
            }
        }
        $calendar = null;
        if ($canCrm && $this->activeTab === 'followups') {
            $this->validateCalendar();
            $calendar = app(CustomerFollowUps::class)->calendar($this->customerId, $this->calendarYear, $this->calendarMonth, $this->calendarDay, in_array($this->followUpFilter, ['open', 'done', 'all'], true) ? $this->followUpFilter : 'open');
        }

        return view('customers::livewire.customer-profile-modal', [
            'canCreateSales' => $canSales && auth()->user()->can('sales.manage'),
            'customer' => $customer, 'canSales' => $canSales, 'canCrm' => $canCrm, 'summary' => $summary, 'summaryError' => $summaryError,
            'purchases' => $canSales && $this->activeTab === 'purchases' ? app(CustomerSalesHistory::class)->purchases($this->customerId) : null,
            'refunds' => $canSales && $this->activeTab === 'returns' ? app(CustomerSalesHistory::class)->refunds($this->customerId) : null,
            'selectedSale' => $canSales && $this->selectedSaleId ? app(CustomerSalesHistory::class)->receipt($this->customerId, $this->selectedSaleId) : null,
            'followUpSummary' => $canCrm ? app(CustomerFollowUps::class)->summary($this->customerId) : null,
            'calendar' => $calendar,
        ]);
    }
}
