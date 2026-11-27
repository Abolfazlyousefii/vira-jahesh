<!doctype html>
<html lang="fa" dir="rtl">
<head>
    @include('websiteadmin::legacy.meta')
    <title>{{ $title }}</title>
    <link rel="stylesheet" href="{{ asset('vira-site-admin.css') }}">
    @livewireStyles
</head>
@include('websiteadmin::legacy.body')
</html>
