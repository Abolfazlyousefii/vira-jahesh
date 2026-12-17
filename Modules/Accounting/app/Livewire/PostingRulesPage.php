<?php

namespace Modules\Accounting\Livewire;

use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Modules\Accounting\Actions\PostingRules;

#[Layout('components.layouts.panel')]
final class PostingRulesPage extends Component
{
    #[Locked]
    public string $operation = 'receipt';

    #[Locked]
    public int $version = 0;

    #[Locked]
    public int $chart = 0;

    #[Locked]
    public ?array $sample = null;

    #[Locked]
    public bool $restoring = false;

    #[Locked]
    public ?int $historyVersion = null;

    #[Locked]
    public string $notice = '';

    public array $accounts = [];

    public string $prefix = '';

    public string $amount = '1,000,000';

    public string $method = '';

    public string $category = '';

    public function mount(): void
    {
        $op = request()->query('operation');
        $this->loadRule(is_string($op) && isset(PostingRules::OPERATIONS[$op]) ? $op : 'receipt');
        $this->historyVersion = request()->integer('history') ?: null;
    }

    public function choose(string $operation): void
    {
        $this->loadRule($operation);
        $this->dispatch('rule-loaded');
    }

    private function loadRule(string $operation): void
    {
        $state = app(PostingRules::class)->workspace($operation);
        $this->resetValidation();
        $this->reset('accounts', 'prefix', 'sample', 'notice', 'historyVersion', 'restoring', 'amount');
        $this->operation = $operation;
        $this->method = array_key_first(PostingRules::OPERATIONS[$operation][2]);
        $this->category = $state['accounts']->firstWhere('kind', 'expense')['code'] ?? '';
        $this->chart = $state['revision'];
        $this->version = $state['current']?->revision ?? 0;
        $map = [];
        if ($state['current']?->enabled) {
            $map = json_decode($state['current']->accounts, true, flags: JSON_THROW_ON_ERROR);
            $this->prefix = $state['current']->prefix ?? '';
        }
        $this->accounts = array_intersect_key($map + $state['defaults'], $state['choices']);
    }

    public function updated(): void
    {
        $this->reset('sample', 'notice');
        $this->resetValidation();
    }

    public function restore(): void
    {
        $this->choose($this->operation);
        $state = app(PostingRules::class)->workspace($this->operation);
        $this->accounts = array_intersect_key($state['defaults'], $state['choices']);
        $this->prefix = '';
        $this->restoring = true;
    }

    private function input(): array
    {
        return ['operation' => $this->operation, 'version' => $this->version, 'chart' => $this->chart, 'accounts' => $this->accounts,
            'prefix' => $this->prefix, 'restore' => $this->restoring, 'method' => $this->method, 'amount' => $this->amount, 'category' => $this->category];
    }

    public function preview(PostingRules $rules): void
    {
        PostingRules::check();
        $this->resetValidation();
        $this->reset('sample', 'notice');
        $this->sample = $rules->preview(...$this->input());
        $this->dispatch('rule-previewed');
    }

    public function publish(PostingRules $rules): void
    {
        PostingRules::check();
        $this->resetValidation();
        if (! $this->sample) {
            $this->addError('rule', 'ابتدا پیش‌نمایش سند را بررسی کنید.');

            return;
        }
        $digest = $this->sample['digest'];
        $this->reset('sample');
        $rules->publish($digest, $this->input());
        $this->choose($this->operation);
        $this->notice = 'نسخهٔ '.$this->version.' ذخیره شد. اسناد قبلی تغییری نکردند.';
    }

    public function render(PostingRules $rules)
    {
        $state = $rules->workspace($this->operation);
        $state['catalog'] = $state['accounts'];
        unset($state['accounts']);

        return view('accounting::posting-rules', $state)
            ->layoutData(['title' => 'قواعد صدور سند']);
    }
}
