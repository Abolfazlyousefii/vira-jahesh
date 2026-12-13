@php
    $hasValue = false;
    if ($schema === 'identity' && filled($values['date'] ?? null)) {
        $values['jalali_date'] = \Morilog\Jalali\Jalalian::fromCarbon(\Illuminate\Support\Carbon::parse($values['date'], 'Asia/Tehran'))->format('Y/m/d');
    }
@endphp
<dl class="vp-values">
    @foreach(\Modules\Core\Support\PartyFields::fields($schema, $kind ?? 'person') as $key => $field)
        @php
            $value = $values[$key] ?? null;
        @endphp
        @if(filled($value) && $value !== false)
            @php
                $hasValue = true;
                $type = $field[1] ?? '';
                if ($schema === 'bank' && in_array($key,['iban','account'])) $value = '•••• '.substr($value,-4);
            @endphp
            <div @class(['vp-field-wide'=> $type === 'textarea'])><dt>{{ $field[0] }}</dt><dd><bdi>{{ $type === 'select' ? ($field[2][$value] ?? $value) : ($type === 'check' ? 'بله' : $value) }}</bdi></dd></div>
        @endif
    @endforeach
    @unless($hasValue)<div class="vp-field-wide"><dd>ثبت نشده است.</dd></div>@endunless
</dl>
