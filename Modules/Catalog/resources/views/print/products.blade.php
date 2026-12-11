<x-layouts.print :title="$labels ? 'برچسب کالا' : 'فهرست کالاهای انبار'" :back-url="route('panel.catalog')" back-label="بازگشت به کالاها" :labels="$labels">
    <x-slot:styles>
        <style>.vp-label{--label-title-height:{{ $format==='50x30'?'4mm':'7mm' }};--label-width:{{ $format==='50x30'?'50mm':'60mm' }};--label-height:{{ $format==='50x30'?'30mm':'40mm' }};--barcode-height:{{ $format==='50x30'?'14mm':'20mm' }}}</style>
    </x-slot:styles>
    @if($labels)
        <x-slot:tools>
            <form>
                <input type="hidden" name="output" value="labels">
                @foreach(request()->input('selected', []) as $id)
                    <input type="hidden" name="selected[]" value="{{ $id }}">
                @endforeach
                @foreach($filters as $key => $value)
                    <input type="hidden" name="filters[{{ $key }}]" value="{{ $value }}">
                @endforeach
                <input type="hidden" name="all" value="{{ request()->boolean('all') ? '1' : '0' }}">
                @foreach(request()->input('excluded', []) as $id)
                    <input type="hidden" name="excluded[]" value="{{ $id }}">
                @endforeach
                <label>اندازه <select name="format"><option value="50x30" @selected($format==='50x30')>۵۰ × ۳۰ میلی‌متر</option><option value="60x40" @selected($format==='60x40')>۶۰ × ۴۰ میلی‌متر</option></select></label>
                <label>تعداد نسخه هر SKU <input type="number" name="copies" value="{{ $copies }}" min="1" max="50"></label>
                <button>پیش‌نمایش</button>
            </form>
        </x-slot:tools>
    @endif
    @if($labels)
        <div class="vp-labels">
            @foreach($rows as $p)
                @for($copy = 0; $copy < $copies; $copy++)
                    <section class="vp-label">
                        <strong>{{ $p->name }}</strong>
                        <small>SKU: <bdi data-number-format="latin">{{ $p->sku }}</bdi></small>
                        @if($svg = $action->barcode((string) $p->barcode))
                            {!! $svg !!}
                        @else
                            <small>بارکد فعلی برای چاپ EAN-13 معتبر نیست: <bdi data-number-format="latin">{{ $p->barcode ?: 'ثبت نشده' }}</bdi></small>
                        @endif
                        <small>MPN: <bdi data-number-format="latin">{{ $p->mpn ?: '—' }}</bdi></small>
                    </section>
                @endfor
            @endforeach
        </div>
    @else
        <p class="vp-summary">{{ count($rows) }} SKU · قیمت‌ها به تومان · {{ Morilog\Jalali\Jalalian::fromCarbon(now('Asia/Tehran'))->format('Y/m/d H:i') }} · انبار: {{ $filters['warehouse'] ?? 'همه' }}</p>
        <div class="vp-scroll"><table><thead><tr><th>نام کالا</th><th>SKU / MPN</th><th>قیمت (تومان)</th><th>واحد</th><th>فیزیکی / آزاد</th></tr></thead><tbody>
            @foreach($rows as $p)
                <tr><td>{{ $p->name }}</td><td><bdi data-number-format="latin">{{ $p->sku }}</bdi><br><bdi data-number-format="latin">{{ $p->mpn }}</bdi></td><td>{{ $p->price_toman === null ? 'ثبت نشده' : number_format($p->price_toman) }}</td><td>{{ $p->unit ?: 'عدد' }}</td><td>{{ $p->physical === null ? '—' : $p->physical.' / '.$p->free }}</td></tr>
            @endforeach
        </tbody></table></div>
    @endif
</x-layouts.print>
