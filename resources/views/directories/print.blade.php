<x-layouts.print :title="$title" :back-url="$backUrl" landscape>
    <p>{{ $rows->count() }} ردیف · {{ $filtered ? 'نتایج انتخاب یا فیلتر در محدوده مجاز' : 'همه نتایج در محدوده مجاز' }}</p>
    <table class="vp-table">
        <thead><tr>@foreach($headers as $header)<th scope="col">{{ $header }}</th>@endforeach</tr></thead>
        <tbody>
            @forelse($rows as $row)
                <tr>@foreach($row as $value)<td><bdi>{{ $value }}</bdi></td>@endforeach</tr>
            @empty
                <tr><td colspan="{{ count($headers) }}">شخصی در محدوده انتخاب‌شده وجود ندارد.</td></tr>
            @endforelse
        </tbody>
    </table>
</x-layouts.print>
