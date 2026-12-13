@foreach(\Modules\Core\Support\PartyFields::fields($schema, $kind) as $key => $field)
    @php([$label, $type] = [$field[0], $field[1] ?? 'text'])
    @php($model = $prefix.'.'.$key)
    @if($type === 'jalali')
        @include('core::livewire.party-date-field')
        @continue
    @endif
    <label class="vp-field {{ $type === 'textarea' ? 'vp-field-wide' : '' }} {{ $type === 'check' ? 'vp-check' : '' }}">
        @unless($type === 'check')<span>{{ $label }}</span>@endunless
        @switch($type)
            @case('check')
                <input type="checkbox" wire:model.live="{{ $model }}"> <span>{{ $label }}</span>
                @break
            @case('select')
                <select wire:model="{{ $model }}"><option value="">انتخاب کنید</option>@foreach($field[2] as $value => $option)<option value="{{ $value }}">{{ $option }}</option>@endforeach</select>
                @break
            @case('province')
                @if(in_array(data_get($data, substr($prefix, 5).'.country', 'ایران'), ['', 'ایران', 'IR'], true))
                    <select wire:model="{{ $model }}"><option value="">انتخاب استان</option>@foreach($provinces as $item)<option>{{ $item }}</option>@endforeach</select>
                @else
                    <input wire:model="{{ $model }}" maxlength="100">
                @endif
                @break
            @case('textarea')
                <textarea wire:model="{{ $model }}" rows="3" maxlength="1500"></textarea>
                @break
            @default
                <input type="text" wire:model{{ $schema === 'addresses' && $key === 'country' ? '.live.debounce.500ms' : '' }}="{{ $model }}"
                    @if(in_array($type, ['ltr', 'digits'])) dir="ltr" @endif
                    @if($type === 'digits') inputmode="numeric" @endif
                    maxlength="{{ $type === 'digits' ? '20' : '190' }}" @error($model) aria-invalid="true" @enderror>
        @endswitch
        @error($model)<small role="alert" class="vp-error">{{ $message }}</small>@enderror
    </label>
@endforeach
