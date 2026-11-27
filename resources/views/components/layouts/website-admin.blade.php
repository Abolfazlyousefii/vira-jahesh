@props(['title' => 'مدیریت سایت'])
@if(app(\Modules\WebsiteAdmin\Support\LegacyAdminTheme::class)->ready())
    @include('legacyadmin::shell')
@else
    @include('websiteadmin::legacy.shell')
@endif
