@props(['title' => 'ویرا — یکپارچه با جهش'])
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="color-scheme" content="light dark">
    <title>{{ $title }}</title>
    <link rel="icon" href="{{ asset('vira.svg').'?v=2' }}" type="image/svg+xml">
    <link rel="icon" href="{{ asset('favicon.ico').'?v=2' }}" sizes="16x16 32x32 48x48" type="image/x-icon">
    <x-persian-form-feedback />
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
    @stack('head')
</head>
<body>
    <x-loading-screen />
    <script src="{{ asset('js/vira-loading.js') }}?v=1" data-navigate-once></script>
    <div id="jstudio" x-data="workspace" data-mode="light">
        {{ $slot }}
    </div>
    @livewireScriptConfig
</body>
</html>
