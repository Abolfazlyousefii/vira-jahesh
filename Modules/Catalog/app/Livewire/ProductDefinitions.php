<?php

namespace Modules\Catalog\Livewire;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;
use Modules\Catalog\Models\CatalogDefinition as Definition;
use Modules\Catalog\Models\ProductGroup;
use Modules\Catalog\Support\CatalogFeatures as Features;
use Modules\Catalog\Support\VariantAxes;

trait ProductDefinitions
{
    #[Locked]
    public array $matrixAxes = [];

    #[Locked]
    public int $matrixRevision = 0;

    #[Locked]
    public string $templateName = '';

    public int $variantPage = 1;

    private function featureGuard(string $name): void
    {
        $this->guard('catalog.view');
        $this->guard('catalog.manage');
        abort_unless(Features::enabled($name) && $this->showForm, 404);
    }

    private function definitions()
    {
        return Definition::usable(Definition::orderBy('name')->get());
    }

    public function updatedForm($value, $key): void
    {
        if ($key !== 'category' || ! $this->showForm || $this->editingId || ! is_string($value) || ! Features::enabled('templates')) {
            return;
        }
        $this->featureGuard('templates');
        $this->templateName = '';
        if ($this->variantFeatures || ! empty($this->form['specs']) || $this->variants) {
            return;
        }
        $library = $this->definitions();
        $category = $library->where('kind', 'category')->firstWhere('name', $value);
        while ($category) {
            $matches = $library->where('kind', 'template')->whereStrict('parent_id', $category->id);
            if ($matches->count() === 1) {
                $this->applyTemplate($matches->first()->id);

                return;
            }
            if ($matches->isNotEmpty()) {
                return;
            }
            $category = $library->get($category->parent_id);
        }
    }

    public function applyTemplate(int $id): void
    {
        $this->featureGuard('templates');
        $library = $this->definitions();
        $template = $library->where('kind', 'template')->get($id);
        abort_unless($template, 404);
        if ($this->editingId || $this->variants || $this->matrixAxes) {
            $this->addError('variantFeatures', 'برای تغییر الگو، ابتدا انتخاب تنوع‌ها را ببندید و ترکیب‌های جدید را بردارید. ساختار کالای ثبت‌شده ثابت است.');

            return;
        }
        $this->resetValidation();
        $this->templateName = $template->name;
        $this->variantFeatures = [];
        $this->form['specs'] = [];
        foreach ($template->axes as $axis) {
            $record = $library->get($axis);
            $this->variantFeatures[] = ['name' => $record->name, 'values' => implode('، ', $record->values)];
        }
        if ($this->variantFeatures) {
            $this->kind = 'variants';
        }
        foreach ($template->specs as $spec) {
            $this->addSpec($library->get($spec));
        }
    }

    public function useAttribute(int $id, string $role): void
    {
        $this->featureGuard('library');
        $record = $this->definitions()->where('kind', 'attribute')->get($id);
        abort_unless($record && in_array($role, ['spec', 'axis'], true), 404);
        $this->resetValidation();
        if ($role === 'spec') {
            $this->addSpec($record);

            return;
        }
        abort_unless($record->type === 'list' && $this->kind === 'variants' && ! $this->matrixAxes, 422);
        foreach ($this->variantFeatures as $i => $axis) {
            if (VariantAxes::key($axis['name']) === VariantAxes::key($record->name)) {
                $this->variantFeatures[$i]['values'] = implode('، ', VariantAxes::values($axis['values'].'، '.implode('، ', $record->values)));

                return;
            }
        }
        if ($this->editingId || $this->variants || count($this->variantFeatures) >= VariantAxes::DIMENSIONS) {
            $this->addError('variantFeatures', 'پس از ساخت ترکیب‌ها فقط می‌توانید به ویژگی‌های قبلی مقدار اضافه کنید.');

            return;
        }
        $this->variantFeatures[] = ['name' => $record->name, 'values' => implode('، ', $record->values)];
    }

    private function addSpec(?Definition $attribute): void
    {
        if (count($this->form['specs'] ?? []) >= 40 || ($attribute && in_array($attribute->name, array_column($this->form['specs'] ?? [], 'name'), true))) {
            $this->addError('form.specs', 'ویژگی تکراری است یا ظرفیت ۴۰ مشخصه تکمیل شده است.');

            return;
        }
        $this->form['specs'][] = ['name' => $attribute?->name ?? '', 'type' => $attribute?->type ?? 'text', 'value' => '', 'values' => $attribute?->values ?? []];
    }

    public function addPrivateSpec(): void
    {
        $this->featureGuard('library');
        $this->addSpec(null);
    }

    public function removeSpec(int $index): void
    {
        $this->featureGuard('library');
        if (isset($this->form['specs'][$index])) {
            array_splice($this->form['specs'], $index, 1);
        }
    }

    private function validatedAxes(): array
    {
        $this->validate(['variantFeatures' => 'required|array|max:8', 'variantFeatures.*.name' => 'required|string|max:40', 'variantFeatures.*.values' => 'required|string|max:55000'], [
            'variantFeatures.required' => 'ابتدا ویژگی تنوع‌ساز اضافه کنید.',
            'variantFeatures.*.name.required' => 'نام ویژگی را وارد کنید.',
            'variantFeatures.*.values.required' => 'حداقل یک مقدار برای این ویژگی وارد کنید.',
        ], ['variantFeatures' => 'ویژگی‌ها', 'variantFeatures.*.name' => 'نام ویژگی', 'variantFeatures.*.values' => 'مقادیر ویژگی']);

        return VariantAxes::parse($this->variantFeatures);
    }

    public function prepareMatrix(): void
    {
        $this->featureGuard('matrix');
        abort_unless($this->kind === 'variants', 422);
        $this->resetValidation();
        $axes = $this->validatedAxes();
        foreach ($this->variants as $variant) {
            if (VariantAxes::coordinates($axes, $variant['options'] ?? []) === null) {
                $this->matrixError('نام ویژگی‌ها و مقادیر ترکیب‌های قبلی را حفظ کنید.');
            }
        }
        $this->matrixAxes = $axes;
        $this->matrixRevision++;
    }

    public function closeMatrix(): void
    {
        $this->guard('catalog.manage');
        $this->matrixAxes = [];
        $this->resetValidation('variantFeatures');
    }

    private function matrixError(string $message): never
    {
        throw ValidationException::withMessages(['variantFeatures' => $message]);
    }

    private function selectedCoordinates(array $axes, bool $savedOnly = false): array
    {
        $coordinates = [];
        foreach ($this->variants as $variant) {
            if ($savedOnly && ! isset($variant['id'])) {
                continue;
            }
            $point = VariantAxes::coordinates($axes, $variant['options'] ?? []);
            if ($point !== null) {
                $coordinates[] = $point;
            }
        }

        return $coordinates;
    }

    #[Renderless]
    public function appendMatrixValue(int $index, string $value, bool $shared = false): array
    {
        $this->featureGuard('matrix');
        $axis = $this->matrixAxes[$index] ?? null;
        abort_unless($axis && $this->kind === 'variants', 422);
        if ($shared) {
            $this->featureGuard('library');
            $this->guard('settings.manage');
        }
        $value = trim($value);
        if ($value === '' || mb_strlen($value) > 50 || preg_match('/[,،\r\n]/u', $value)) {
            return ['error' => 'یک مقدار بدون ویرگول، حداکثر ۵۰ نویسه وارد کنید.'];
        }
        if (count($axis['values']) >= VariantAxes::LIMIT || in_array(VariantAxes::key($value), array_map(VariantAxes::key(...), $axis['values']), true)) {
            return ['error' => 'مقدار تکراری است یا ظرفیت ویژگی تکمیل شده است.'];
        }
        if ($shared) {
            $saved = DB::transaction(function () use ($axis, $value) {
                $record = Definition::where('kind', 'attribute')->where('type', 'list')->where('is_active', true)
                    ->where('name', $axis['name'])->lockForUpdate()->first();
                if (! $record || count($record->values) >= VariantAxes::LIMIT || in_array(VariantAxes::key($value), array_map(VariantAxes::key(...), $record->values), true)) {
                    return false;
                }
                $record->update(['values' => [...$record->values, $value], 'version' => $record->version + 1]);

                return true;
            });
            if (! $saved) {
                return ['error' => 'فهرست مشترک تغییر کرده یا این مقدار را دارد. فهرست را دوباره فراخوانی کنید.'];
            }
        }
        $this->matrixAxes[$index]['values'][] = $value;
        $this->variantFeatures[$index]['values'] = implode('، ', $this->matrixAxes[$index]['values']);

        return ['value' => $value];
    }

    #[Renderless]
    public function findVariantSources(string $search): array
    {
        $this->featureGuard('matrix');
        $q = '%'.mb_substr(trim($search), 0, 100).'%';

        return ProductGroup::whereNotNull('attributes')->when($this->groupId, fn ($b) => $b->where('id', '<>', $this->groupId))
            ->where(fn ($b) => $b->where('name', 'like', $q)->orWhere('sku', 'like', $q))->orderBy('name')->limit(25)->get(['id', 'name', 'sku'])->toArray();
    }

    #[Renderless]
    public function copyCoordinates(int $id): array
    {
        $this->featureGuard('matrix');
        abort_unless($this->matrixAxes, 422);
        $result = [];
        foreach (ProductGroup::findOrFail($id)->variants()->get(['options']) as $row) {
            $point = VariantAxes::coordinates($this->matrixAxes, $row->options ?? []);
            if ($point !== null) {
                $result[] = $point;
            }
        }

        return $result;
    }

    public function applyMatrix(array $picks): void
    {
        $this->featureGuard('matrix');
        if (! $this->matrixAxes || $this->kind !== 'variants' || VariantAxes::parse($this->variantFeatures) !== $this->matrixAxes) {
            $this->matrixError('ویژگی‌ها تغییر کرده‌اند. جدول را دوباره باز کنید.');
        }
        $this->rebuildRows($this->matrixAxes, $picks);
        $this->closeMatrix();
    }

    public function generateVariants(): void
    {
        $this->guard('catalog.manage');
        abort_unless($this->showForm && $this->kind === 'variants', 422);
        $axes = $this->validatedAxes();
        $points = [[]];
        foreach ($axes as $axis) {
            if (count($points) * count($axis['values']) > VariantAxes::LIMIT) {
                $this->matrixError('تعداد ترکیب‌ها بیش از ۱۰۰۰ است. مقادیر را محدود کنید یا ترکیب‌ها را جداگانه انتخاب کنید.');
            }
            $next = [];
            foreach ($points as $point) {
                foreach (array_keys($axis['values']) as $index) {
                    $next[] = [...$point, $index];
                }
            }
            $points = $next;
        }
        $this->rebuildRows($axes, $points);
    }

    private function rebuildRows(array $axes, array $picks): void
    {
        $this->resetValidation();
        if (! array_is_list($picks) || count($picks) > VariantAxes::LIMIT) {
            $this->matrixError('حداکثر ۱۰۰۰ ترکیب انتخاب کنید.');
        }
        $selected = [];
        foreach ($picks as $point) {
            if (! is_array($point) || ! array_is_list($point) || count($point) !== count($axes)) {
                $this->matrixError('انتخاب ترکیب معتبر نیست.');
            }
            $options = [];
            foreach ($point as $i => $position) {
                if (! is_int($position) || ! isset($axes[$i]['values'][$position])) {
                    $this->matrixError('گزینهٔ انتخاب‌شده معتبر نیست.');
                }
                $options[$axes[$i]['name']] = $axes[$i]['values'][$position];
            }
            $selected[implode(':', $point)] = $options;
        }
        $rows = [];
        foreach ($this->variants as $variant) {
            $point = VariantAxes::coordinates($axes, $variant['options'] ?? []);
            if ($point === null) {
                $this->matrixError('یکی از مقادیر قبلی حذف شده است. مقادیر تنوع‌های قبلی را نگه دارید.');
            }
            $key = implode(':', $point);
            if (isset($variant['id']) || isset($selected[$key])) {
                $rows[] = $variant;
            }
            unset($selected[$key]);
        }
        if (count($rows) + count($selected) > VariantAxes::LIMIT) {
            $this->matrixError('ظرفیت ۱۰۰۰ تنوع تکمیل شده است.');
        }
        foreach ($selected as $options) {
            $rows[] = ['id' => null, 'options' => $options, 'sku' => '', 'aliases' => '', 'barcode' => '', 'mpn' => '', 'gtin' => '', 'minimum_stock' => 0,
                'color' => mb_strlen($options['رنگ'] ?? '') <= 20 ? ($options['رنگ'] ?? '') : '',
                'size' => mb_strlen($options['سایز'] ?? '') <= 12 ? ($options['سایز'] ?? '') : '',
                'price_toman' => $this->form['price_toman'] ?? '', 'is_active' => (bool) ($this->form['is_active'] ?? true)];
        }
        $this->variants = $rows;
        $this->reset('selectedVariants', 'variantPage', 'variantSearch', 'onlyUnpriced');
        $this->dispatch('catalog-prices-ready');
    }

    public function updatedVariantSearch(): void
    {
        $this->variantPage = 1;
    }

    private function definitionData(): array
    {
        $features = Features::flags();
        $library = $features['library'] ? $this->definitions() : collect();
        if (! $features['templates']) {
            $library = $library->where('kind', '!=', 'template');
        }
        if (! $features['compatibility']) {
            unset($this->form['aliases']);
            foreach ($this->variants as $i => $row) {
                unset($this->variants[$i]['aliases']);
            }
        }
        if (! $features['matrix']) {
            $this->matrixAxes = [];
        }
        $matches = array_filter($this->variants, fn ($v, $i) => $this->variantMatches($i), ARRAY_FILTER_USE_BOTH);
        $pages = max(1, (int) ceil(count($matches) / 25));
        $this->variantPage = max(1, min($pages, $this->variantPage));
        $pageRows = array_slice($matches, ($this->variantPage - 1) * 25, 25, true);
        $matrix = $features['matrix'] && $this->matrixAxes ? ['axes' => $this->matrixAxes, 'selected' => $this->selectedCoordinates($this->matrixAxes), 'locked' => $this->selectedCoordinates($this->matrixAxes, true)] : null;

        if ($matrix) {
            $matrix['shared'] = auth()->user()->can('settings.manage') ? $library->where('kind', 'attribute')->where('type', 'list')->pluck('name')->all() : [];
        }

        $matchingCount = count($matches);
        $unpriced = count(array_filter($this->variants, fn ($v) => trim((string) ($v['price_toman'] ?? '')) === ''));
        $possible = 1;
        foreach ($this->variantFeatures as $axis) {
            $values = preg_split('/[,،\r\n]+/u', (string) ($axis['values'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
            $possible = min(VariantAxes::LIMIT + 1, $possible * count(array_unique(array_filter(array_map(VariantAxes::key(...), $values), fn ($value) => $value !== ''))));
        }
        $possible = $this->variantFeatures ? $possible : 0;

        return compact('features', 'library', 'pageRows', 'pages', 'matrix', 'matchingCount', 'unpriced', 'possible');
    }
}
