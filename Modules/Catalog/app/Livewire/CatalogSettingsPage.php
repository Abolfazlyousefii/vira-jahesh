<?php

namespace Modules\Catalog\Livewire;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Modules\Catalog\Models\CatalogDefinition as Definition;
use Modules\Catalog\Support\CatalogFeatures as Features;
use Modules\Catalog\Support\VariantAxes;
use Modules\Core\Livewire\WorkspacePage;

class CatalogSettingsPage extends WorkspacePage
{
    protected string $module = 'Catalog';

    protected string $permission = 'settings.manage';

    public const SECTIONS = ['category' => 'دسته‌بندی‌ها', 'attribute' => 'ویژگی‌ها', 'template' => 'الگوها', 'brand' => 'برندها', 'unit' => 'واحدها', 'access' => 'امکانات'];

    public const TYPES = ['list' => 'فهرست مقادیر', 'text' => 'متن', 'number' => 'عدد', 'boolean' => 'بله یا خیر'];

    #[Locked]
    public string $tab = 'category';

    #[Locked]
    public ?int $editing = null;

    #[Locked]
    public int $revision = 0;

    #[Locked]
    public bool $open = false;

    public array $entry = [];

    protected function guard(?string $permission = null): void
    {
        parent::guard();
        parent::guard('catalog.view');
        parent::guard('catalog.manage');
        abort_unless(Features::available(), 404);
        if ($permission) {
            parent::guard($permission);
        }
    }

    private function checkSection(string $kind): void
    {
        $this->guard();
        abort_unless(isset(self::SECTIONS[$kind]) && ($kind === 'access' || Features::enabled($kind === 'template' ? 'templates' : 'library')), 404);
    }

    public function section(string $kind): void
    {
        $this->checkSection($kind);
        $this->tab = $kind;
        $this->reset('search', 'notice');
        $this->cancel();
    }

    public function cancel(): void
    {
        $this->reset('open', 'editing', 'revision', 'entry');
        $this->resetValidation();
    }

    public function begin(?int $id = null): void
    {
        $this->guard();
        $row = $id === null ? null : Definition::findOrFail($id);
        $kind = $row?->kind ?? $this->tab;
        $this->checkSection($kind);
        abort_if($kind === 'access', 404);
        $this->cancel();
        $this->notice = '';
        $this->tab = $kind;
        $this->editing = $id;
        $this->revision = $row?->version ?? 0;
        $this->entry = ['name' => $row?->name ?? '', 'type' => $row?->type ?? 'list', 'parent_id' => $row?->parent_id,
            'values' => implode('، ', $row?->values ?? []), 'axes' => $row?->axes ?? [], 'specs' => $row?->specs ?? [], 'is_active' => $row?->is_active ?? true];
        $this->open = true;
    }

    public function toggleFeature(string $key): void
    {
        $this->guard('modules.manage');
        abort_unless(Features::allowed($key), 403);
        DB::transaction(function () use ($key) {
            $row = DB::table('catalog_feature_switches')->where('feature', $key);
            $enabled = $row->lockForUpdate()->value('enabled');
            abort_if($enabled === null, 404);
            $row->update(['enabled' => ! $enabled]);
        });
        $this->cancel();
        $this->notice = 'تنظیمات ذخیره شد. اطلاعات قبلی محفوظ است.';
    }

    public function save(): void
    {
        $kind = $this->tab;
        $this->checkSection($kind);
        abort_unless($this->open && $kind !== 'access', 403);
        $this->resetValidation();
        $max = ['attribute' => 40, 'unit' => 30, 'brand' => 80][$kind] ?? 100;
        $this->validate(['entry.name' => 'required|string|max:'.$max, 'entry.parent_id' => 'nullable|integer|min:1',
            'entry.type' => 'sometimes|in:list,text,number,boolean', 'entry.is_active' => 'sometimes|boolean',
            'entry.axes' => 'sometimes|array|max:8', 'entry.specs' => 'sometimes|array|max:40', 'entry.axes.*' => 'integer|distinct', 'entry.specs.*' => 'integer|distinct'],
            [], ['entry.name' => 'عنوان', 'entry.parent_id' => 'دسته', 'entry.axes' => 'ویژگی‌های تنوع', 'entry.specs' => 'مشخصات', 'entry.type' => 'نوع ویژگی']);
        DB::transaction(function () use ($kind) {
            $all = Definition::orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $old = $this->editing ? $all->get($this->editing) : null;
            if (($old?->version ?? 0) !== $this->revision) {
                $this->invalid('name', 'این ردیف تغییر کرده است. دوباره آن را باز کنید.');
            }
            $name = trim($this->entry['name']);
            if ($all->where('kind', $kind)->contains(fn ($d) => $d->id !== $this->editing && VariantAxes::key($d->name) === VariantAxes::key($name))) {
                $this->invalid('name', 'این عنوان قبلاً ثبت شده است.');
            }
            $data = ['kind' => $kind, 'name' => $name, 'is_active' => $this->entry['is_active'] ?? true, 'version' => $this->revision + 1];
            if (in_array($kind, ['category', 'template'])) {
                $parent = (int) ($this->entry['parent_id'] ?? 0);
                $data['parent_id'] = $parent ?: null;
                while ($parent) {
                    $p = $all->get($parent);
                    if (! $p || $p->kind !== 'category' || $parent === $this->editing || ($data['is_active'] && ! $p->is_active)) {
                        $this->invalid('parent_id', 'دستهٔ بالادست باید فعال باشد و نمی‌تواند خود دسته یا زیرمجموعهٔ آن باشد.');
                    }
                    $parent = $p->parent_id;
                }
            }
            if ($kind === 'attribute') {
                if (is_numeric($name)) {
                    $this->invalid('name', 'نام ویژگی نباید فقط عدد باشد.');
                }
                $data['type'] = $this->entry['type'] ?? 'list';
                $data['values'] = $data['type'] === 'list' ? VariantAxes::values($this->entry['values'] ?? '', 'entry.values') : null;
                if ($old && $data['type'] !== 'list' && $all->where('kind', 'template')->contains(fn ($t) => in_array($old->id, $t->axes ?? [], true))) {
                    $this->invalid('type', 'ابتدا این ویژگی را از تنوع‌های الگوها خارج کنید.');
                }
            }
            if ($kind === 'template') {
                foreach (['axes', 'specs'] as $field) {
                    $data[$field] = array_values(array_map('intval', $this->entry[$field] ?? []));
                    foreach ($data[$field] as $id) {
                        $a = $all->get($id);
                        if (! $a || $a->kind !== 'attribute' || ! $a->is_active || ($field === 'axes' && $a->type !== 'list')) {
                            $this->invalid($field, 'ویژگی انتخابی معتبر نیست. فقط ویژگی فهرستی می‌تواند تنوع بسازد.');
                        }
                    }
                }
                if (! $data['axes'] && ! $data['specs']) {
                    $this->invalid('axes', 'حداقل یک ویژگی انتخاب کنید.');
                }
                if (array_intersect($data['axes'], $data['specs'])) {
                    $this->invalid('axes', 'هر ویژگی در یک الگو فقط یک نقش دارد.');
                }
            }
            if ($old && $name !== $old->name && in_array($kind, ['category', 'brand', 'unit'])) {
                if ($kind === 'unit' && DB::table('products')->where('unit', $old->name)->exists()) {
                    $this->invalid('name', 'واحد استفاده‌شده را تغییر ندهید. یک واحد تازه بسازید.');
                }
                if ($kind === 'category') {
                    if (DB::table('catalog_sku_sequences')->where('category', $name)->lockForUpdate()->exists()) {
                        $this->invalid('name', 'برای این نام قبلاً کد کالا صادر شده است.');
                    }
                    DB::table('catalog_sku_sequences')->where('category', $old->name)->update(['category' => $name]);
                }
                foreach (['product_groups', 'products'] as $table) {
                    DB::table($table)->where($kind, $old->name)->increment('version', 1, [$kind => $name, 'updated_at' => now()]);
                }
            }
            ($old ?? new Definition)->fill($data)->save();
        }, 3);
        $this->notice = '«'.trim($this->entry['name']).'» ذخیره شد.';
        $this->cancel();
        $this->search = '';
    }

    private function invalid(string $key, string $message): never
    {
        throw ValidationException::withMessages(['entry.'.$key => $message]);
    }

    public function render()
    {
        $this->guard();
        $flags = Features::flags();
        if (! $flags['library'] || ($this->tab === 'template' && ! $flags['templates'])) {
            $this->tab = 'access';
            $this->open = false;
        }
        $all = $flags['library'] ? Definition::orderBy('name')->get()->keyBy('id') : collect();
        $visible = Definition::usable($all);
        $entries = $all->where('kind', $this->tab)->filter(fn ($d) => str_contains(VariantAxes::key($d->name), VariantAxes::key($this->search)));
        if ($this->tab === 'category') {
            $entries = $entries->sortBy(fn ($d) => Definition::pathFor($d, $all));
        }

        return view('catalog::livewire.catalog-settings', compact('flags', 'all', 'visible', 'entries'))
            ->layoutData(['title' => 'اطلاعات پایه کالا']);
    }
}
