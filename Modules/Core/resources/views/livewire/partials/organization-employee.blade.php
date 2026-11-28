@php($employee = $node['employee'])
<div class="org-person-branch">
    <button type="button" class="org-person-card {{ $employee->is_active ? '' : 'is-inactive' }}" wire:click="openEmployee({{ $employee->id }})">
        <span class="org-person-avatar">{{ mb_substr($employee->name, 0, 1) }}</span>
        <span class="org-person-copy">
            <strong>{{ $employee->name }}</strong>
            <small>{{ $employee->position_title ?: 'بدون سمت ثبت‌شده' }}</small>
            @if($employee->phone)
                <small dir="ltr"><bdi>{{ $employee->phone }}</bdi></small>
            @endif
        </span>
        <span class="org-person-status {{ $employee->is_active ? 'is-active' : 'is-inactive' }}">
            {{ $employee->is_active ? 'فعال' : 'غیرفعال' }}
        </span>
    </button>

    @if($node['children'] !== [])
        <div class="org-person-children">
            @foreach($node['children'] as $child)
                @include('core::livewire.partials.organization-employee', ['node' => $child])
            @endforeach
        </div>
    @endif
</div>