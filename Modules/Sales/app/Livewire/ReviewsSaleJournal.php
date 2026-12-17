<?php

namespace Modules\Sales\Livewire;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Livewire\Attributes\Locked;
use Modules\Sales\Actions\InvoiceAccounting;
use Modules\Sales\Models\Proforma;
use Modules\Sales\Models\Sale;
use Modules\Sales\Support\FulfillmentAccess;

trait ReviewsSaleJournal
{
    #[Locked]
    public ?array $postingPreview = null;

    public string $terminal = '';

    abstract protected function pendingSource(): Proforma|Sale;

    private function postingOptions(Proforma|Sale|null $source): ?array
    {
        $options = InvoiceAccounting::options($source);
        if (! ($options['can'] ?? false)) {
            $this->reset('postingPreview', 'terminal');
        }

        return $options;
    }

    public function previewPosting(): void
    {
        FulfillmentAccess::check('finance', write: true);
        $this->resetValidation();
        $this->reset('postingPreview');
        try {
            $source = $this->pendingSource();
        } catch (ModelNotFoundException) {
            $this->addError('posting', 'وضعیت فاکتور تغییر کرده است. صف را دوباره بررسی کنید.');

            return;
        }
        $this->postingPreview = InvoiceAccounting::preview($source, $this->reference, $this->terminalId());
        $this->dispatch('sale-journal-preview');
    }

    public function updatedTerminal(): void
    {
        $this->reset('postingPreview');
    }

    public function updatedReference(): void
    {
        $this->reset('postingPreview');
    }

    private function terminalId(): ?int
    {
        return ctype_digit($this->terminal) ? (int) $this->terminal : null;
    }
}
