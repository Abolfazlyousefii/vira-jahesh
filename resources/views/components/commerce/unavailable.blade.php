@props(['title' => 'منبع داده فعال نیست', 'description' => ''])
<div class="commerce-unavailable" data-commerce-unavailable role="note"><i data-lucide="circle-help" aria-hidden="true"></i><div><strong>{{ $title }}</strong>@if($description)<p>{{ $description }}</p>@endif</div>{{ $slot }}</div>
