@props(['tone' => 'info', 'icon' => null])
@php($tone = in_array($tone, ['info', 'success', 'warning', 'danger', 'muted'], true) ? $tone : 'info')
<span {{ $attributes->class(['commerce-badge', 'commerce-badge-'.$tone]) }}>@if($icon)<i data-lucide="{{ $icon }}" aria-hidden="true"></i>@endif{{ $slot }}</span>
