@php($profile = \Modules\Storefront\Models\SiteProfile::values())
<footer class="main-footer dt-sl" aria-label="اطلاعات فروشگاه">
    <div class="container main-container py-4">
        <strong>{{ $profile['title'] }}</strong>
        @if($profile['description'])<p>{{ $profile['description'] }}</p>@endif
        @if($profile['address'])<address>{{ $profile['address'] }}</address>@endif
        @if($profile['province'] || $profile['city'])<p>{{ $profile['province'] }} {{ $profile['city'] }}</p>@endif
        @if($profile['postal_code'])<p>کد پستی: {{ $profile['postal_code'] }}</p>@endif
        @if($profile['fax'])<p>فکس: <span dir="ltr">{{ $profile['fax'] }}</span></p>@endif
        @if($profile['phone'])<p><a href="tel:{{ $profile['phone'] }}" dir="ltr">{{ $profile['phone'] }}</a></p>@endif
        @if($profile['email'])<p><a href="mailto:{{ $profile['email'] }}">{{ $profile['email'] }}</a></p>@endif
        @if($profile['footer'])<p>{{ $profile['footer'] }}</p>@endif
        <nav aria-label="شبکه‌های اجتماعی فروشگاه">
            @foreach(\Modules\Storefront\Support\SiteSettings::sections()['socials']['fields'] as $key => [$label])
                @if($profile[$key])<a href="{{ $profile[$key] }}" target="_blank" rel="noopener noreferrer">{{ $label }}</a>@endif
            @endforeach
        </nav>
        <a href="{{ route('login') }}">ورود به مدیریت</a>
    </div>
</footer>
