<?php

namespace Modules\Catalog\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Catalog\Models\CatalogDefinition;
use Modules\Catalog\Models\Product;
use Modules\Catalog\Models\ProductGroup;
use Modules\Catalog\Rules\Gtin;
use Modules\Catalog\Support\CatalogFeatures;
use Modules\Catalog\Support\VariantAxes;
use Modules\Core\Support\WorkspaceAccess;

final class SaveCatalogProduct
{
    public function handle(string $kind, array $form, array $variants, ?int $editingId, ?int $groupId, array $attributes = []): Product|ProductGroup
    {
        WorkspaceAccess::check('Catalog', 'catalog.manage');

        // Allocation and persistence share one transaction. Failed validation
        // cannot consume a code, and each category sequence is row-locked.
        return DB::transaction(
            fn (): Product|ProductGroup => $this->saveInTransaction($kind, $form, $variants, $editingId, $groupId, $attributes),
            5
        );
    }

    private function saveInTransaction(string $kind, array $form, array $variants, ?int $editingId, ?int $groupId, array $attributes): Product|ProductGroup
    {
        abort_unless(in_array($kind, ['simple', 'variants'], true), 422);

        $form['name'] = trim($form['name'] ?? '');
        $form['sku'] = WorkspaceAccess::digits((string) ($form['sku'] ?? ''));
        $form['unit'] = trim((string) ($form['unit'] ?? 'عدد')) ?: 'عدد';
        $form['brand'] = trim((string) ($form['brand'] ?? ''));
        $form['category'] = trim((string) ($form['category'] ?? ''));
        $form['description'] = trim((string) ($form['description'] ?? ''));

        $rules = [
            'form.name' => 'required|string|max:'.($kind === 'variants' ? '120' : '160'),
            'form.category' => 'nullable|string|max:100',
            'form.unit' => 'required|string|max:30',
            'form.brand' => 'nullable|string|max:80',
            'form.description' => 'nullable|string|max:5000',
            'form.mpn' => 'nullable|string|max:100',
            'form.lifecycle' => 'sometimes|in:active,draft',
            'form.sale_enabled' => 'sometimes|boolean',
            'form.status_reason' => 'nullable|string|max:255',
        ];

        $features = CatalogFeatures::flags();
        if ($features['library']) {
            $rules['form.specs'] = 'sometimes|nullable|array|max:40';
            $form['specs'] = $this->specifications($form['specs'] ?? []);
        } else {
            unset($form['specs']);
        }
        if ($kind === 'simple') {
            if ($features['compatibility']) {
                $rules['form.aliases'] = 'nullable|string|max:2000';
                $form['aliases'] = $this->aliases($form['aliases'] ?? '');
            } else {
                unset($form['aliases']);
            }
            $existing = $editingId ? Product::lockForUpdate()->findOrFail($editingId) : null;
            abort_if($existing?->group_id !== null, 422);
            if ($features['library']) {
                $this->checkDefinitions($form, $existing);
            }
            // Ignore user-submitted SKU for new and edited products.
            $form['sku'] = $existing?->sku ?? app(CatalogSkuAllocator::class)->next($form['category']);
            $this->checkVersion($existing, $form);
            if ($existing?->lifecycle === 'archived') {
                $form['lifecycle'] = 'archived';
                $rules['form.lifecycle'] = 'in:archived';
            }
            $this->checkStatusReason($existing ? [$existing] : [], [$form], $form);
            $form = $this->normalize($form);
            $rules += $this->skuRules('form', $editingId, $existing?->sku === $form['sku']);
            $data = Validator::make(['form' => $form], $rules, $this->messages())->validate()['form'];
            if (ProductGroup::where('sku', $data['sku'])->exists()) {
                throw ValidationException::withMessages(['form.sku' => 'کد کالا قبلاً استفاده شده است.']);
            }

            return DB::transaction(function () use ($data, $existing): Product {
                $product = $existing ?? new Product;
                $before = $existing ? $existing->only(['id', 'is_active', 'sale_enabled', 'lifecycle']) : null;
                $product->fill($data);
                $product->version = ($existing?->version ?? 0) + 1;
                $product->save();
                app(InternalBarcode::class)->fillMissing($product);
                if ($before) {
                    $this->auditStatus([$before], [$product], $product->id, $data);
                }

                return $product;
            });
        }

        $group = $groupId ? ProductGroup::lockForUpdate()->findOrFail($groupId) : null;
        if ($features['library']) {
            $this->checkDefinitions($form, $group);
        }
        $this->checkVersion($group, $form);
        if (count($variants) > VariantAxes::LIMIT) {
            $this->invalidVariants('حداکثر ۱۰۰۰ تنوع برای هر محصول مجاز است.');
        }
        $existing = $group?->variants()->lockForUpdate()->get()->keyBy('id') ?? collect();
        if ($groupId) {
            abort_unless($editingId && $existing->has($editingId), 422);
            // Historic groups may have no parent code; keep the original identity.
            $form['sku'] = $group->sku;
        } else {
            abort_if($editingId !== null, 422);
            $form['sku'] = app(CatalogSkuAllocator::class)->next($form['category'], count($variants));
        }

        if ($group?->lifecycle === 'archived') {
            $form['lifecycle'] = 'archived';
            $rules['form.lifecycle'] = 'in:archived';
        }
        $rules['form.sku'] = $groupId
            ? ['nullable', 'string', 'max:64']
            : ['required', 'regex:/^[0-9]{4,12}$/', Rule::unique('product_groups', 'sku')];
        if (! $groupId && Product::where('sku', $form['sku'])->exists()) {
            throw ValidationException::withMessages(['form.sku' => 'کد کالا قبلاً استفاده شده است.']);
        }

        $variants = array_values($variants);
        $seen = [];
        $ids = [];
        $nextSuffix = 1;
        if ($group && preg_match('/^[0-9]{9}$/', (string) $group->sku)) {
            foreach ($existing as $stored) {
                if (preg_match('/^'.preg_quote($group->sku, '/').'([0-9]{2,4})$/', $stored->sku, $match)) {
                    $nextSuffix = max($nextSuffix, (int) $match[1] + 1);
                }
            }
        }
        foreach ($variants as $index => &$variant) {
            if (! is_array($variant)) {
                $this->invalidVariants('اطلاعات تنوع معتبر نیست.');
            }
            if ($features['compatibility']) {
                $rules['variants.'.$index.'.aliases'] = 'nullable|string|max:2000';
                $variant['aliases'] = $this->aliases($variant['aliases'] ?? '');
            } else {
                unset($variant['aliases']);
            }
            $variant = $this->normalize($variant);
            if (! $group) {
                $variant['sku'] = $form['sku'].str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT);
            } elseif (isset($variant['id']) && $original = $existing->get($variant['id'])) {
                $variant['sku'] = $original->sku;
            } else {
                if (! preg_match('/^[0-9]{9}$/', (string) $group->sku) || $nextSuffix > VariantAxes::LIMIT) {
                    $this->invalidVariants('افزودن تنوع جدید به این گروه با ساختار کد فعلی امکان‌پذیر نیست.');
                }
                $variant['sku'] = $group->sku.str_pad((string) $nextSuffix++, 2, '0', STR_PAD_LEFT);
            }
            $variant['color'] = trim((string) ($variant['color'] ?? ''));
            $variant['size'] = strtoupper(WorkspaceAccess::digits((string) ($variant['size'] ?? '')));
            $options = $variant['options'] ?? [];
            if (! is_array($options)) {
                $this->invalidVariants('ویژگی‌های تنوع باید معتبر باشند.');
            }
            $options = array_filter($options, fn ($value, $name) => is_string($name) && is_string($value) && trim($name) !== '' && trim($value) !== '', ARRAY_FILTER_USE_BOTH);
            $variant['options'] = $options ?: null;
            $id = $variant['id'] ?? null;
            if ($id !== null) {
                $original = $existing->get($id);
                if (! $original || in_array($id, $ids, true)
                    || $original->color !== $variant['color'] || $original->size !== $variant['size']
                    || ($original->options ?? []) !== ($options ?: [])) {
                    $this->invalidVariants('شناسه و ویژگی‌های تنوع ثبت‌شده قابل تغییر نیستند. تنوع جدید تعریف کنید.');
                }
                $ids[] = $id;
            }
            if (mb_strlen($form['name'].' · '.implode(' / ', $options)) > 160) {
                $this->invalidVariants('نام محصول و مقادیر تنوع در مجموع نباید از ۱۶۰ نویسه بیشتر شود.');
            }
            ksort($options);
            $combination = $options
                ? json_encode($options, JSON_UNESCAPED_UNICODE)
                : mb_strtolower($variant['color'].'|'.$variant['size']);
            if ($combination === '|' || in_array($combination, $seen, true)) {
                $this->invalidVariants('ترکیب ویژگی‌های تنوع نباید خالی یا تکراری باشد.');
            }
            $seen[] = $combination;
            if (ProductGroup::where('sku', $variant['sku'])->exists()) {
                $this->invalidVariants('کد یکی از تنوع‌ها با کد کالای دیگری تکراری است.');
            }
            $legacy = $id !== null && $existing->get($id)?->sku === $variant['sku'];
            $rules += [...$this->skuRules('variants.'.$index, $id, $legacy),
                'variants.'.$index.'.color' => 'present|string|max:20',
                'variants.'.$index.'.size' => 'present|string|max:12',
                'variants.'.$index.'.options' => 'nullable|array',
            ];
        }
        unset($variant);

        if ($existing->keys()->diff($ids)->isNotEmpty()) {
            $this->invalidVariants('تنوع ثبت‌شده قابل حذف نیست؛ آن را غیرفعال کنید.');
        }
        $rules['variants'] = 'required|array|min:1|max:1000';
        $rules['variants.*.sku'][] = 'distinct';
        $rules['variants.*.barcode'] = ['nullable', 'distinct'];
        $gtins = array_filter(array_column($variants, 'gtin'));
        if (count($gtins) !== count(array_unique($gtins))) {
            $this->invalidVariants('GTIN تنوع‌ها نباید تکراری باشد.');
        }
        $this->checkStatusReason($existing->all(), $variants, $form, $group);
        $data = Validator::make(['form' => $form, 'variants' => $variants], $rules, $this->messages())->validate();

        $normalizedAttributes = $attributes ? VariantAxes::parse($attributes, 'variants') : ($group?->attributes ?? []);
        if ($normalizedAttributes !== []) {
            foreach ($variants as $variant) {
                $options = $variant['options'] ?? [];
                if (count($options ?: []) !== count($normalizedAttributes)) {
                    $this->invalidVariants('ترکیب‌های تنوع با ویژگی‌های تعریف‌شده هماهنگ نیستند.');
                }
                foreach ($normalizedAttributes as $attribute) {
                    if (! isset($options[$attribute['name']]) || ! in_array($options[$attribute['name']], $attribute['values'], true)) {
                        $this->invalidVariants('مقادیر تنوع باید از ویژگی‌های تعریف‌شده انتخاب شوند.');
                    }
                }
            }
        }

        return DB::transaction(function () use ($data, $group, $existing, $variants, $normalizedAttributes): ProductGroup {
            $before = $existing->map->only(['id', 'is_active', 'sale_enabled', 'lifecycle'])->values()->all();
            $parentBefore = $group?->sale_enabled;
            $record = $group ?? new ProductGroup;
            $record->fill([...$data['form'], 'attributes' => $normalizedAttributes]);
            $record->version = ($group?->version ?? 0) + 1;
            $record->save();

            foreach ($data['variants'] as $index => $variant) {
                $product = isset($variants[$index]['id'])
                    ? $existing->get($variants[$index]['id']) : new Product;
                $label = implode(' / ', $variant['options'] ? array_values($variant['options']) : array_filter(
                    [$variant['color'], $variant['size']], fn ($value) => $value !== ''
                ));
                $product->fill([
                    ...$variant,
                    'group_id' => $record->id,
                    'name' => $record->name.' · '.$label,
                    'category' => $record->category,
                    'description' => $record->description,
                    'unit' => $record->unit,
                    'brand' => $record->brand,
                    'specs' => $record->specs,
                    'lifecycle' => $record->lifecycle,
                    'version' => ($product->version ?? 0) + 1,
                ])->save();
                app(InternalBarcode::class)->fillMissing($product);
            }

            if ($group) {
                $this->auditStatus($before, $record->variants()->get()->all(), $record->variants()->firstOrFail()->id, $data['form'], $parentBefore !== $record->sale_enabled);
            }

            return $record;
        });
    }

    private function aliases(mixed $value): ?string
    {
        if (! is_string($value)) {
            $this->invalidVariants('نام‌های سازگار را با ویرگول جدا کنید.');
        }

        return trim($value) === '' ? null : WorkspaceAccess::digits(implode('، ', VariantAxes::values($value, 'form.aliases')));
    }

    private function specifications(mixed $specs): array
    {
        $validated = Validator::make(['specs' => $specs], [
            'specs' => 'array|max:40', 'specs.*' => 'array:name,type,value,values',
            'specs.*.name' => 'required|string|max:40|distinct:ignore_case',
            'specs.*.type' => 'required|in:text,number,boolean,list',
            'specs.*.value' => 'nullable|string|max:255',
            'specs.*.values' => 'nullable|array|max:1000',
            'specs.*.values.*' => 'string|max:50',
        ], [], ['specs' => 'مشخصات', 'specs.*.name' => 'نام ویژگی', 'specs.*.value' => 'مقدار ویژگی', 'specs.*.values.*' => 'گزینهٔ ویژگی', 'specs.*.type' => 'نوع ویژگی'])->validate();
        foreach ($validated['specs'] as $spec) {
            $value = $spec['value'] ?? '';
            if ($value === '') {
                continue;
            }
            $valid = match ($spec['type']) {
                'number' => preg_match('/^-?[0-9]+(?:[.٫][0-9]+)?$/u', WorkspaceAccess::digits($value)),
                'boolean' => in_array($value, ['بله', 'خیر'], true),
                'list' => in_array($value, $spec['values'] ?? [], true),
                default => true
            };
            if (! $valid) {
                throw ValidationException::withMessages(['form.specs' => 'مقدار «'.$spec['name'].'» با نوع ویژگی سازگار نیست.']);
            }
        }

        return array_values($validated['specs']);
    }

    private function checkDefinitions(array &$form, Product|ProductGroup|null $existing): void
    {
        $entries = CatalogDefinition::whereIn('kind', ['unit', 'category', 'brand'])->get();
        $usable = CatalogDefinition::usable($entries);
        foreach (['unit', 'brand', 'category'] as $key) {
            if ($form[$key] === '' || $form[$key] === $existing?->{$key}) {
                continue;
            }
            $match = $entries->where('kind', $key)->first(fn ($item) => VariantAxes::key($item->name) === VariantAxes::key($form[$key]));
            if ($match) {
                $form[$key] = $match->name;
            }
            if ($match && ! $usable->has($match->id)) {
                throw ValidationException::withMessages(['form.'.$key => 'این گزینه غیرفعال است. مورد دیگری انتخاب کنید.']);
            }
        }
    }

    private function checkStatusReason(array $existing, array $incoming, array $form, ?ProductGroup $group = null): void
    {
        $changed = $group && array_key_exists('sale_enabled', $form) && (bool) $form['sale_enabled'] !== $group->sale_enabled;
        $byId = $group ? collect($incoming)->keyBy('id') : null;
        foreach ($existing as $index => $p) {
            $data = $group ? ($byId->get($p->id) ?? []) : ($incoming[$index] ?? []);
            if (array_key_exists('is_active', $data) && (bool) $data['is_active'] !== $p->is_active) {
                $changed = true;
            }
            if (! $group && array_key_exists('sale_enabled', $data) && (bool) $data['sale_enabled'] !== $p->sale_enabled) {
                $changed = true;
            }
        }
        if ($changed && trim($form['status_reason'] ?? '') === '') {
            throw ValidationException::withMessages(['form.status_reason' => 'برای تغییر وضعیت فروش علت را بنویسید.']);
        }
    }

    private function auditStatus(array $before, array $after, int $id, array $form, bool $parentChanged = false): void
    {
        $after = collect($after)->map->only(['id', 'is_active', 'sale_enabled', 'lifecycle'])->values()->all();
        if (! $parentChanged && $before === $after) {
            return;
        }
        $token = (string) Str::uuid();
        DB::table('catalog_operations')->insert(['request_token' => $token, 'request_hash' => hash('sha256', $token), 'product_id' => $id, 'user_id' => auth()->id(), 'kind' => 'sale', 'reason' => trim($form['status_reason'] ?? ''), 'payload' => json_encode(['before' => $before, 'after' => $after, 'parent_changed' => $parentChanged]), 'created_at' => now()]);
    }

    private function normalize(array $data): array
    {
        $data['gtin'] = WorkspaceAccess::digits((string) ($data['gtin'] ?? '')) ?: null;
        $data['sku'] = WorkspaceAccess::digits((string) ($data['sku'] ?? ''));
        $data['barcode'] = WorkspaceAccess::digits((string) ($data['barcode'] ?? '')) ?: null;
        $data['price_toman'] = ($data['price_toman'] ?? '') === '' ? null : WorkspaceAccess::digits((string) $data['price_toman']);

        return $data;
    }

    private function skuRules(string $prefix, ?int $id, bool $unchangedLegacy = false): array
    {
        return [
            $prefix.'.sku' => ['required', $unchangedLegacy ? 'string' : 'regex:/^[0-9]{4,14}$/', 'max:64', Rule::unique('products', 'sku')->ignore($id)],
            $prefix.'.barcode' => ['nullable', 'regex:/^[0-9]{4,64}$/', Rule::unique('products', 'barcode')->ignore($id)],
            $prefix.'.price_toman' => ['nullable', 'integer', 'min:0', 'max:1000000000000'],
            $prefix.'.mpn' => 'nullable|string|max:100',
            $prefix.'.gtin' => ['nullable', new Gtin, Rule::unique('products', 'gtin')->ignore($id)],
            $prefix.'.minimum_stock' => 'sometimes|integer|between:0,1000000',
            $prefix.'.is_active' => ['required', 'boolean'],
        ];
    }

    private function invalidVariants(string $message): never
    {
        throw ValidationException::withMessages(['variants' => $message]);
    }

    private function checkVersion(Product|ProductGroup|null $record, array $form): void
    {
        if (! $record) {
            return;
        }
        if (! isset($form['version']) || (int) $form['version'] !== (int) $record->version) {
            throw ValidationException::withMessages(['form.name' => 'این کالا توسط کاربر دیگری تغییر کرده است؛ صفحه را تازه‌سازی کنید.']);
        }
        if (isset($form['unit']) && $form['unit'] !== $record->unit) {
            $ids = $record instanceof ProductGroup ? $record->variants()->pluck('id')->all() : [$record->id];
            if (DB::table('stock_movements')->whereIn('product_id', $ids)->exists() || DB::table('sale_items')->whereIn('product_id', $ids)->exists()) {
                throw ValidationException::withMessages(['form.unit' => 'واحد کالای دارای گردش قابل تغییر نیست.']);
            }
        }
    }

    private function messages(): array
    {
        return [
            'required' => 'این بخش را تکمیل کنید.',
            'unique' => 'کد یا بارکد قبلاً ثبت شده است.',
            'distinct' => 'کد یا بارکد تکراری مجاز نیست.',
            'regex' => 'کد کالا فقط باید شامل ارقام باشد (بدون حروف).',
            'integer' => 'مبلغ را به‌صورت عدد صحیح وارد کنید.',
            'max' => 'مقدار بیش از حد مجاز است.',
            'min' => 'مقدار کمتر از حد مجاز است.',
        ];
    }
}
