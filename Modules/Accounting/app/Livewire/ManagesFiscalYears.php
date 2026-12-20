<?php

namespace Modules\Accounting\Livewire;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Modules\Accounting\Actions\FiscalClosing;
use Modules\Accounting\Actions\Ledger;
use Modules\Accounting\Support\AccountingAccess;
use Morilog\Jalali\Jalalian;

trait ManagesFiscalYears
{
    #[Locked]
    public ?string $reviewDigest = null;

    public ?int $equityId = null;

    public bool $accepted = false;

    public bool $valuationAccepted = false;

    public bool $creatingYear = false;

    public string $proposal = 'opening';

    public int $visibleLines = 15;

    public function showYearForm(): void
    {
        AccountingAccess::check('accounting-settings.manage');
        $this->cancelRollover();
        $this->creatingYear = ! $this->creatingYear;
        if ($this->creatingYear) {
            $this->dispatch('fiscal-create');
            $latest = DB::table('accounting_years')->where('book_id', 1)->max('ends_on');
            if ($latest) {
                $start = CarbonImmutable::parse($latest)->addDay();
                $jalali = Jalalian::fromDateTime($start);
                $this->yearName = 'سال مالی '.$jalali->getYear();
                $this->yearStart = $jalali->format('Y/m/d');
                $this->yearEnd = $jalali->getYear().'/12/'.($jalali->isLeapYear() ? '30' : '29');
            }
        }
    }

    public function openYear(Ledger $ledger): void
    {
        $id = $ledger->openYear($this->yearName, $this->yearStart, $this->yearEnd);
        if ($this->tab !== 'years' || ! $this->yearId) {
            $this->yearId = $id;
        }
        $this->cancelRollover();
        $this->creatingYear = false;
        $this->notice = 'سال مالی ایجاد شد. برای انتقال مانده، سال مبدأ را بررسی کنید.';
        $this->resetPage();
    }

    public function closeYear(Ledger $ledger): void
    {
        $ledger->closeYear($this->yearId ?? 0, $this->closingReason);
        $this->closingReason = '';
        $this->notice = 'ثبت در این سال مالی قفل شد.';
    }

    public function cancelRollover(): void
    {
        AccountingAccess::check();
        $this->reset('reviewDigest', 'accepted', 'valuationAccepted', 'closingReason');
        $this->resetValidation();
    }

    public function showProposal(string $kind): void
    {
        AccountingAccess::check();
        abort_unless(isset(FiscalClosing::LABELS[$kind]), 404);
        $this->proposal = $kind;
        $this->reset('visibleLines');
    }

    public function reviewRollover(FiscalClosing $closing): void
    {
        FiscalClosing::authorize();
        abort_unless($this->tab === 'years', 404);
        $this->cancelRollover();
        $plan = $closing->inspect($this->yearId ?? 0, $this->equityId);
        if ($plan->blocks) {
            $this->addError('rollover', collect($plan->blocks)->first());

            return;
        }
        $this->creatingYear = false;
        $this->equityId = $plan->equityId;
        $this->reviewDigest = $plan->digest;
        $this->dispatch('fiscal-review');
    }

    public function confirmRollover(Ledger $ledger): void
    {
        FiscalClosing::authorize();
        abort_unless($this->tab === 'years', 404);
        if (! $this->reviewDigest || ! $this->equityId) {
            $this->addError('rollover', 'ابتدا پیشنهادهای انتقال را بازبینی کنید.');

            return;
        }
        $this->validate(['accepted' => 'accepted', 'closingReason' => 'required|string|max:500'], ['accepted.accepted' => 'تأیید بررسی مانده‌ها الزامی است.'], ['closingReason' => 'علت بستن سال', 'accepted' => 'تأیید مانده‌ها']);
        $ledger->rollover($this->yearId ?? 0, $this->equityId, $this->reviewDigest, $this->closingReason, $this->valuationAccepted);
        $this->cancelRollover();
        $this->notice = 'سال مبدأ بسته شد. سوابق انتقال در همین صفحه در دسترس است.';
    }
}
