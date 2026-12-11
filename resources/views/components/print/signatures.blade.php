@props(['labels' => ['تنظیم‌کننده', 'تأییدکننده']])
<div class="vp-signatures">
    @foreach($labels as $label)<section><strong>{{ $label }}</strong><span>نام، امضا و تاریخ</span></section>@endforeach
</div>
