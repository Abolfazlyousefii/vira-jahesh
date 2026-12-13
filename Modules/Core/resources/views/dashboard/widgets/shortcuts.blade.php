<div class="s-flex" style="flex-wrap:wrap;gap:12px">
    @foreach(['Customers' => 'مشتریان', 'Catalog' => 'کالاها', 'Inventory' => 'انبار', 'Sales' => 'فاکتورها', 'Pos' => 'صندوق', 'Crm' => 'پیگیری‌ها'] as $module => $label)
        @if(app(\App\Support\ModuleAccess::class)->available($module) && auth()->user()->can(strtolower($module).'.view'))
            <a class="s-btn" href="{{ route('panel.'.strtolower($module)) }}">{{ $label }} <i data-lucide="{{ config('vira.modules.'.$module.'.icon') }}"></i></a>
        @endif
    @endforeach
    @can('modules.manage')
        <a class="s-btn" href="{{ route('panel.modules') }}">وضعیت ماژول‌ها <i data-lucide="blocks"></i></a>
    @endcan
    <a class="s-btn" href="{{ route('panel.dashboard') }}">میز کار <i data-lucide="layout-dashboard"></i></a>
</div>
