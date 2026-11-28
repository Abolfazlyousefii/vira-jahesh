@php($unit = $node['unit'])
<div class="org-unit-branch">
    <section class="org-unit-card {{ $unit->is_active ? '' : 'is-inactive' }}">
        <header class="org-unit-header">
            <span class="org-unit-icon"><i data-lucide="users"></i></span>
            <span class="org-unit-copy">
                <strong>{{ $unit->name }}</strong>
                <small>{{ $unit->is_active ? 'واحد سازمانی' : 'واحد غیرفعال' }}</small>
            </span>
            <button type="button" class="org-unit-edit" wire:click="editUnit({{ $unit->id }})" aria-label="ویرایش واحد {{ $unit->name }}" title="ویرایش واحد">
                <i data-lucide="pencil"></i>
            </button>
        </header>

        <div class="org-unit-body">
            @if($node['manager'])
                <div class="org-tree-label">مدیر واحد</div>
                @include('core::livewire.partials.organization-employee', ['node' => $node['manager']])
            @endif

            @foreach($node['members'] as $member)
                @include('core::livewire.partials.organization-employee', ['node' => $member])
            @endforeach

            @if(!$node['manager'] && $node['members'] === [])
                <div class="org-unit-empty">هنوز پرسنلی به این واحد اختصاص داده نشده است.</div>
            @endif
        </div>

        @if($node['children'] !== [])
            <div class="org-subunits">
                <div class="org-subunits-label">زیرواحدها</div>
                <div class="org-subunits-list">
                    @foreach($node['children'] as $child)
                        @include('core::livewire.partials.organization-unit', ['node' => $child])
                    @endforeach
                </div>
            </div>
        @endif

        <footer class="org-unit-footer">
            <span>{{ $node['memberCount'] ? strtr((string) $node['memberCount'], '0123456789', '۰۱۲۳۴۵۶۷۸۹') . ' نفر' : 'بدون عضو' }}</span>
            <button type="button" wire:click="createEmployee({{ $unit->id }})" class="org-add-member">
                <i data-lucide="plus"></i>
                افزودن پرسنل
            </button>
        </footer>
    </section>
</div>