@props(['title', 'description' => '', 'icon' => 'briefcase-business', 'focusRef' => 'commerceHeading'])
<header {{ $attributes->class('commerce-heading') }} data-commerce-heading>
    <div class="commerce-heading-copy">
        <span class="commerce-heading-icon" aria-hidden="true"><i data-lucide="{{ $icon }}"></i></span>
        <div><h1 tabindex="-1" x-ref="{{ $focusRef }}">{{ $title }}</h1>@if($description)<p>{{ $description }}</p>@endif</div>
    </div>
    @if($slot->isNotEmpty())<div class="commerce-heading-actions">{{ $slot }}</div>@endif
</header>
