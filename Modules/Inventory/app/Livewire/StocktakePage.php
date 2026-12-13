<?php

namespace Modules\Inventory\Livewire;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Catalog\Models\Product;
use Modules\Catalog\Models\ProductGroup;
use Modules\Core\Support\WorkspaceAccess;
use Modules\Inventory\Actions\RunStocktake;
use Modules\Inventory\Models\StocktakeLine;
use Modules\Inventory\Models\StocktakeSession;
use Modules\Inventory\Models\Warehouse;
use Modules\Inventory\Support\StocktakeAccess;
use Modules\Inventory\Support\StocktakeScope;

#[Layout('components.layouts.panel')]
class StocktakePage extends Component
{
    use WithPagination;

    #[Locked]
    public ?int $sessionId = null;

    #[Locked]
    public bool $editor = false;

    #[Locked]
    public string $token = '';

    #[Locked]
    public ?int $lastLineId = null;

    #[Locked]
    public ?int $auditLineId = null;

    #[Locked]
    public string $feedback = '';

    #[Locked]
    public bool $scanFailed = false;

    #[Locked]
    public string $scopeMode = 'warehouse';

    public string $lookup = '';

    public string $search = '';

    public string $filter = '';

    public array $form = ['title' => '', 'warehouse' => '', 'scope' => 'warehouse', 'selector' => '', 'counter' => '', 'cutoff' => '', 'ready' => false];

    public string $barcode = '';

    public string $exceptionCode = '';

    public string $exceptionNote = '';

    public string $recountCounter = '';

    public string $bulkReason = '';

    public string $cancelReason = '';

    public function mount(?int $stocktake = null, bool $editor = false): void
    {
        StocktakeAccess::check($editor ? 'session' : null, $editor);
        $this->editor = $editor;
        $this->sessionId = $stocktake;
        $this->token = (string) Str::uuid();
    }

    public function updatedSearch(): void
    {
        $this->resetPage($this->editor ? 'preview' : 'page');
    }

    public function updatedFilter(): void
    {
        $this->resetPage();
    }

    public function updatedFormWarehouse(): void
    {
        $this->resetPage('preview');
    }

    public function updatedFormSelector(): void
    {
        $this->reset('search');
        $this->resetPage('preview');
    }

    public function chooseScope(string $scope): void
    {
        $this->checkEditor();
        abort_unless(in_array($scope, ['warehouse', 'category', 'product'], true), 422);
        $this->scopeMode = $scope;
        $this->form['scope'] = $scope === 'product' ? 'sku' : $scope;
        $this->form['selector'] = '';
        $this->reset('search', 'lookup');
        $this->resetErrorBag();
        $this->resetPage('preview');
        if ($scope === 'product') {
            $this->dispatch('stocktake-lookup-focus');
        }
    }

    public function chooseProduct(string $scope, int $id): void
    {
        $this->checkEditor();
        abort_unless($this->scopeMode === 'product' && in_array($scope, ['group', 'sku'], true), 422);
        $product = $scope === 'group' ? ProductGroup::whereHas('variants')->findOrFail($id) : Product::findOrFail($id);
        $this->form['scope'] = $scope;
        $this->form['selector'] = $product->sku;
        $this->reset('search', 'lookup');
        $this->resetPage('preview');
        $this->resetErrorBag();
        $this->dispatch('stocktake-selection-focus');
    }

    public function start(RunStocktake $action): void
    {
        $this->checkEditor();
        $session = $action->start($this->token, $this->form);
        $this->redirectRoute('panel.inventory.stocktakes.show', $session);
    }

    public function scan(RunStocktake $action): void
    {
        $this->resetErrorBag();
        $this->feedback = '';
        $this->scanFailed = false;
        try {
            $line = $action->scan($this->session()->id, $this->barcode);
        } catch (ValidationException $exception) {
            $this->scanFailed = true;
            $this->exceptionCode = mb_substr($this->barcode, 0, 64);
            throw $exception;
        }
        $this->barcode = '';
        $this->recorded($line);
        $this->dispatch('stocktake-scan-saved');
    }

    public function record(int $line, string $quantity, int $version, RunStocktake $action): void
    {
        $this->resetErrorBag();
        $quantity = WorkspaceAccess::digits($quantity);
        if (! preg_match('/^[0-9]{1,10}$/D', $quantity)) {
            throw ValidationException::withMessages(['stocktake' => 'مقدار شمارش را به‌صورت عدد صحیح وارد کنید.']);
        }
        $this->recorded($action->saveCount($this->session()->id, $line, (int) $quantity, $version));
    }

    public function reportException(RunStocktake $action): void
    {
        $this->resetErrorBag();
        $action->reportException($this->session()->id, $this->exceptionCode, $this->exceptionNote);
        $this->reset('exceptionCode', 'exceptionNote', 'scanFailed', 'barcode');
        $this->feedback = 'مورد برای بررسی سرپرست ثبت شد.';
    }

    public function submit(RunStocktake $action): void
    {
        $this->resetErrorBag();
        $action->submit($this->session()->id);
        $this->feedback = 'نتیجهٔ شمارش به سرپرست ارسال شد.';
        $this->reset('search', 'filter', 'lastLineId');
        $this->resetPage();
    }

    public function zeroCounts(bool $overwrite, RunStocktake $action): void
    {
        $this->resetErrorBag();
        $count = $action->zeroCounts($this->session()->id, $overwrite);
        $this->reset('lastLineId');
        $this->resetPage();
        $this->feedback = $count ? number_format($count).' ردیف در برگهٔ شمارش صفر شد.' : 'ردیفی برای ثبت صفر باقی نمانده است.';
    }

    public function requestRecount(RunStocktake $action): void
    {
        $this->resetErrorBag();
        $action->requestRecount($this->session()->id, (int) $this->recountCounter);
        $this->feedback = 'ردیف‌های مغایر به شمارشگر دوم ارجاع شد.';
    }

    public function resolve(int $line, string $quantity, string $reason, RunStocktake $action): void
    {
        $this->resetErrorBag();
        if ($quantity !== 'basis' && ! preg_match('/^[0-9]{1,10}$/D', $quantity)) {
            throw ValidationException::withMessages(['stocktake' => 'نتیجهٔ شمارش را انتخاب کنید.']);
        }
        $action->resolve($this->session()->id, $line, $quantity === 'basis' ? null : (int) $quantity, $reason);
        $this->feedback = 'نتیجهٔ ردیف تأیید شد.';
    }

    public function resolveMatching(RunStocktake $action): void
    {
        $this->resetErrorBag();
        $count = $action->resolveMatching($this->session()->id, $this->bulkReason);
        $this->reset('bulkReason');
        $this->feedback = $count ? number_format($count).' ردیف با شمارش‌های یکسان تأیید شد.' : 'ردیف دیگری برای تأیید گروهی باقی نمانده است.';
    }

    public function resolveException(int $entry, string $reason, RunStocktake $action): void
    {
        $this->resetErrorBag();
        $action->resolveException($this->session()->id, $entry, $reason);
        $this->feedback = 'نتیجهٔ بررسی ثبت شد.';
    }

    public function close(RunStocktake $action): void
    {
        $this->resetErrorBag();
        $action->close($this->session()->id);
        $this->feedback = 'انبارگردانی قطعی شد و محدوده آزاد است.';
    }

    public function cancel(RunStocktake $action): void
    {
        $this->resetErrorBag();
        $action->cancel($this->session()->id, $this->cancelReason);
        $this->feedback = 'جلسه لغو شد و محدوده آزاد است.';
    }

    public function showAudit(int $line): void
    {
        $session = $this->session();
        abort_unless(StocktakeAccess::mayReview($session), 403);
        $this->auditLineId = $this->auditLineId === $line ? null : $session->lines()->findOrFail($line)->id;
        $this->resetPage('line-history');
    }

    public function render()
    {
        StocktakeAccess::check();
        $view = view('inventory::livewire.stocktake')->title('انبارگردانی');
        if ($this->editor) {
            return $view->with($this->editorData());
        }
        if ($this->sessionId) {
            return $view->with($this->workspace($this->session()));
        }
        $sessions = StocktakeAccess::sessions();
        $filtered = (clone $sessions)->with('counter:id,name')->withCount('lines')
            ->when(array_key_exists($this->filter, StocktakeSession::STATUSES), fn ($query) => $query->where('status', $this->filter));
        $search = $this->searchTerm();
        if ($search !== '') {
            $filtered->where(function (Builder $query) use ($search): void {
                if (preg_match('/^(?:IC-)?0*(\d{1,15})$/iD', $search, $number)) {
                    $query->orWhereKey((int) $number[1]);
                }
                $query->orWhereLike('title', '%'.$search.'%')->orWhereLike('warehouse_name', '%'.$search.'%');
            });
        }

        return $view->with([
            'sessions' => $filtered->latest('id')->paginate(14),
            'activeCount' => (clone $sessions)->active()->count(),
            'reviewCount' => (clone $sessions)->where('status', 'review')->count(),
            'closedCount' => $sessions->where('status', 'closed')->count(),
        ]);
    }

    private function editorData(): array
    {
        $this->checkEditor();
        $warehouses = Warehouse::orderBy('name')->get(['id', 'name']);
        $warehouse = $warehouses->find(filter_var($this->form['warehouse'] ?? null, FILTER_VALIDATE_INT) ?: 0);
        $scope = $this->form['scope'] ?? '';
        $selector = is_string($this->form['selector'] ?? null) ? $this->form['selector'] : '';
        $preview = null;
        $total = null;
        $selection = match ($scope) {
            'group' => ProductGroup::where('sku', $selector)->first(['name', 'sku']),
            'sku' => Product::where('sku', $selector)->first(['name', 'sku']),
            default => null,
        };
        if ($warehouse && is_string($scope) && isset(StocktakeSession::SCOPES[$scope]) && ($scope === 'warehouse' || $selector !== '')) {
            $products = StocktakeScope::products($warehouse->id, $scope, $selector);
            $total = (clone $products)->count();
            $preview = StocktakeScope::filterPreview($products, $this->search)
                ->with('media', 'group.media')->orderBy('products.id')->paginate(12, [
                    'products.id', 'products.name', 'products.sku', 'products.unit', 'products.group_id', 'products.color', 'products.size', 'products.options',
                ], 'preview');
        }

        return [
            'warehouses' => $warehouses, 'warehouse' => $warehouse, 'preview' => $preview, 'previewTotal' => $total,
            'selection' => $selection, 'options' => $this->scopeMode === 'product' ? StocktakeScope::findProducts($this->lookup) : collect(),
            'categories' => $this->scopeMode === 'category' ? StocktakeScope::categories() : collect(),
            'counters' => StocktakeAccess::counters()->orderBy('name')->get(['id', 'name']),
        ];
    }

    private function checkEditor(): void
    {
        StocktakeAccess::check('session', true);
        abort_unless($this->editor, 403);
    }

    private function workspace(StocktakeSession $session): array
    {
        $review = StocktakeAccess::mayReview($session);
        $round = StocktakeAccess::round($session);
        $canCount = $round !== null && StocktakeAccess::allows('count', true);
        $lines = $session->lines()->getQuery();
        if ($round === 2) {
            $lines->disputed();
        }
        $doneField = $round === 2 ? 'second_count' : 'first_count';
        $total = (clone $lines)->count();
        $done = (clone $lines)->whereNotNull($doneField)->count();
        $disputes = $review ? $session->lines()->disputed()->count() : null;
        $pending = $review ? $session->lines()->disputed()->whereNull('resolved_count')->count() : null;
        $exceptions = $review ? $session->exceptions()->latest('id')->paginate(8, pageName: 'exceptions') : null;
        $unresolvedExceptions = $review ? $session->exceptions()->whereNull('resolution')->count() : null;
        $filtered = (clone $lines)->when($review && $this->filter !== 'all' && $session->status !== 'counting', fn ($query) => $query->disputed())
            ->when($canCount && $this->filter === 'remaining', fn ($query) => $query->whereNull($doneField));
        if ($search = $this->searchTerm()) {
            $filtered->where(fn ($query) => $query->whereLike('name', '%'.$search.'%')->orWhereLike('variant', '%'.$search.'%')
                ->orWhere('sku', $search)->orWhere('barcode', $search));
        }
        $lastLine = $canCount && $this->lastLineId ? (clone $lines)->with('product.media', 'product.group.media')->find($this->lastLineId) : null;
        $events = $session->events()->whereNull('stocktake_line_id')
            ->when(! $review, fn ($query) => $query->whereIn('kind', ['started', 'submitted', 'recount', 'closed', 'canceled']))
            ->latest('id')->paginate(12, pageName: 'history');
        $lineEvents = $review && $this->auditLineId
            ? $session->events()->where('stocktake_line_id', $this->auditLineId)->latest('id')->paginate(10, pageName: 'line-history') : null;

        return [
            'session' => $session->load(['counter:id,name', 'recountCounter:id,name']),
            'review' => $review, 'canReview' => $review && $session->status === 'review' && StocktakeAccess::allows('review', true),
            'canCount' => $canCount, 'round' => $round, 'total' => $total, 'done' => $done, 'doneField' => $doneField,
            'disputes' => $disputes, 'pending' => $pending, 'exceptions' => $exceptions, 'unresolvedExceptions' => $unresolvedExceptions,
            'zeroable' => $canCount && (clone $lines)->where($doneField, '>', 0)->exists(),
            'matchable' => $review && $session->status === 'review' && StocktakeAccess::allows('review', true)
                ? $session->lines()->readyForBulkReview()->count() : 0,
            'lines' => ($review || $canCount) ? $filtered->with('product.media', 'product.group.media')->orderBy('id')->paginate(20) : null,
            'lastLine' => $lastLine, 'events' => $events, 'lineEvents' => $lineEvents,
            'counters' => $review && $session->recount_id === null ? StocktakeAccess::counters()
                ->whereKeyNot($session->counter_id)->whereKeyNot(auth()->id())->orderBy('name')->get(['id', 'name']) : collect(),
        ];
    }

    private function session(): StocktakeSession
    {
        return StocktakeAccess::sessions()->findOrFail($this->sessionId);
    }

    private function searchTerm(): string
    {
        return str_replace(['%', '_', '\\'], '', mb_substr(WorkspaceAccess::digits($this->search), 0, 100));
    }

    private function recorded(StocktakeLine $line): void
    {
        $this->lastLineId = $line->id;
        $this->feedback = 'شمارش «'.$line->name.'» ذخیره شد.';
    }
}
