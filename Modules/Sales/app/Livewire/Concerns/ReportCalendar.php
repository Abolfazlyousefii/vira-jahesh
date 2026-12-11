<?php

namespace Modules\Sales\Livewire\Concerns;

use Livewire\Attributes\Locked;
use Modules\Core\Support\WorkspaceAccess;
use Morilog\Jalali\Jalalian;

/** Reuses the existing invoice calendar UI for a draft report range. */
trait ReportCalendar
{
    #[Locked]
    public string $invoiceCalendarField = '';

    #[Locked]
    public int $invoiceCalendarYear = 0;

    #[Locked]
    public int $invoiceCalendarMonth = 0;

    public function openInvoiceCalendar(string $field): void
    {
        $this->guard();
        abort_unless(in_array($field, ['from', 'to'], true), 422);
        $date = WorkspaceAccess::digits($this->{$field});
        $today = Jalalian::fromCarbon(now('Asia/Tehran'));
        $this->invoiceCalendarYear = $today->getYear();
        $this->invoiceCalendarMonth = $today->getMonth();
        if (preg_match('/^(1[34][0-9]{2})\/(0[1-9]|1[0-2])\/[0-9]{2}$/', $date, $matches)) {
            $this->invoiceCalendarYear = (int) $matches[1];
            $this->invoiceCalendarMonth = (int) $matches[2];
        }
        $this->invoiceCalendarField = $field;
    }

    public function closeInvoiceCalendar(): void
    {
        $this->guard();
        $field = $this->invoiceCalendarField;
        $this->invoiceCalendarField = '';
        $this->dispatch('invoice-date-picked', field: $field);
    }

    public function changeInvoiceCalendar(int $year, int $month): void
    {
        $this->guard();
        abort_unless($this->invoiceCalendarField !== '' && $year >= 1300 && $year <= 1499 && $month >= 1 && $month <= 12, 422);
        $this->invoiceCalendarYear = $year;
        $this->invoiceCalendarMonth = $month;
    }

    public function moveInvoiceCalendar(int $direction): void
    {
        $this->guard();
        abort_unless(in_array($direction, [-1, 1], true) && in_array($this->invoiceCalendarField, ['from', 'to'], true), 422);
        $date = new Jalalian($this->invoiceCalendarYear, $this->invoiceCalendarMonth, 1);
        $date = $direction === 1 ? $date->addMonths() : $date->subMonths();
        $this->changeInvoiceCalendar($date->getYear(), $date->getMonth());
    }

    public function chooseInvoiceDate(int $day): void
    {
        $this->guard();
        abort_unless(in_array($this->invoiceCalendarField, ['from', 'to'], true), 422);
        $date = new Jalalian($this->invoiceCalendarYear, $this->invoiceCalendarMonth, 1);
        abort_unless($day >= 1 && $day <= $date->getMonthDays(), 422);
        $this->{$this->invoiceCalendarField} = sprintf('%04d/%02d/%02d', $this->invoiceCalendarYear, $this->invoiceCalendarMonth, $day);
        $this->closeInvoiceCalendar();
    }

    public function chooseInvoiceToday(): void
    {
        $this->guard();
        $today = Jalalian::fromCarbon(now('Asia/Tehran'));
        $this->changeInvoiceCalendar($today->getYear(), $today->getMonth());
        $this->chooseInvoiceDate($today->getDay());
    }

    public function clearInvoiceDate(): void
    {
        $this->guard();
        abort_unless(in_array($this->invoiceCalendarField, ['from', 'to'], true), 422);
        $this->{$this->invoiceCalendarField} = '';
        $this->closeInvoiceCalendar();
    }

    private function calendarData(): ?array
    {
        return $this->invoiceCalendarField !== '' ? ['year' => $this->invoiceCalendarYear, 'month' => $this->invoiceCalendarMonth, 'days' => (new Jalalian($this->invoiceCalendarYear, $this->invoiceCalendarMonth, 1))->getMonthDays(), 'offset' => (new Jalalian($this->invoiceCalendarYear, $this->invoiceCalendarMonth, 1))->getDayOfWeek(), 'today' => Jalalian::fromCarbon(now('Asia/Tehran'))->format('Y/m/d')] : null;
    }
}
