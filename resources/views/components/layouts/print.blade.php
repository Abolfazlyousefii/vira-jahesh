@props(['title', 'heading' => null, 'number' => null, 'date' => null, 'backUrl', 'backLabel' => 'بازگشت', 'printLabel' => 'چاپ / ذخیره PDF', 'landscape' => false, 'labels' => false])
@php
    $printBusiness = \Modules\Core\Models\BusinessSetting::find(1);
    $printedAt = \Morilog\Jalali\Jalalian::fromCarbon(now('Asia/Tehran'))->format('Y/m/d H:i');
@endphp
<!doctype html>
<html lang="fa" dir="rtl"><head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light"><title>{{ $title }}</title>
    @vite('resources/css/vira-print.css')
    @if($landscape)<style>@page{size:A4 landscape}</style>@endif
    @isset($styles){{ $styles }}@endisset
</head>
<body data-print-document class="vp-body {{ $landscape ? 'vp-landscape' : '' }} {{ $labels ? 'vp-label-sheet' : '' }}">
    <nav class="vp-toolbar" aria-label="ابزار چاپ">
        <div><strong>{{ $title }}</strong><small>قالب سیاه‌وسفید · {{ $landscape ? 'A4 افقی' : 'A4 عمودی' }}</small></div>
        <div class="vp-tools"><a href="{{ $backUrl }}">{{ $backLabel }}</a><button type="button" onclick="window.print()">{{ $printLabel }}</button></div>
    </nav>
    @isset($tools)<div class="vp-extra-tools">{{ $tools }}</div>@endisset
    <main class="vp-page">
        @unless($labels)
            <header class="vp-letterhead">
                <div class="vp-business"><h2>{{ $printBusiness?->name ?: 'مجموعهٔ من' }}</h2>
                    @if($printBusiness?->phone)<p>تلفن: <bdi>{{ $printBusiness->phone }}</bdi></p>@endif
                    @if($printBusiness?->address)<p>{{ $printBusiness->address }}</p>@elseif($printBusiness?->city)<p>{{ $printBusiness->city }}</p>@endif
                </div>
                <div class="vp-document-title"><h1>{{ $heading ?? $title }}</h1>
                    @if($number)<p>شماره سند: <strong><bdi>{{ $number }}</bdi></strong></p>@endif
                    <p>{{ $date ? 'تاریخ سند' : 'زمان تهیه' }}: <bdi>{{ $date ?: $printedAt }}</bdi></p>
                    <small>زمان تهران</small>
                </div>
            </header>
        @endunless
        {{ $slot }}
        @unless($labels)<footer class="vp-footer">{{ $printBusiness?->name ?: 'مجموعهٔ من' }} · نسخه چاپی · تهیه‌شده در <bdi>{{ $printedAt }}</bdi> (تهران)</footer>@endunless
    </main>
</body></html>
