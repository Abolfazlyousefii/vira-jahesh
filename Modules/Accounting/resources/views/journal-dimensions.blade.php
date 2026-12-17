@php
    $groups = array_diff($rules['groups'], ['party']);
    $floating = $groups ? $dimensions->filter(fn ($d) => $d['type'] === 'detail' && array_intersect($groups, $d['groups'])) : collect();
@endphp
@if(!$rules['legacyParty'] && $rules['detail'] === 'off' && $rules['center'] === 'off')
    <small>بدون تفصیلی</small>
@endif
@if($groups && ($floating->isNotEmpty() || $rules['detail']==='required' || (!$rules['legacyParty'] && !in_array('party',$rules['groups'],true))))
    <label class="acct-dimension">
        <select data-journal-field @if($rules['detail']==='required' && empty($row['party_id'])) data-required @endif wire:model.live="rows.{{ $index }}.detail_id" aria-label="تفصیلی شناور ردیف {{ $index+1 }}" wire:key="detail-{{ $rowKeys[$index] }}-{{ $account->id }}">
            <option value="">تفصیلی شناور{{ $rules['detail']==='required'?' · الزامی':'' }}</option>
            @foreach($floating as $item)
                <option value="{{ $item['id'] }}">{{ $item['code'] }} · {{ $item['name'] }}</option>
            @endforeach
        </select>
    </label>
    @error('rows.'.$index.'.detail_id')<small class="acct-field-error">{{ $message }}</small>@enderror
@endif
@if($rules['center'] !== 'off')
    <label class="acct-dimension">
        <select data-journal-field @if($rules['center']==='required') data-required @endif wire:model="rows.{{ $index }}.center_id" aria-label="مرکز هزینه یا پروژه ردیف {{ $index+1 }}" wire:key="center-{{ $rowKeys[$index] }}-{{ $account->id }}">
            <option value="">مرکز یا پروژه{{ $rules['center']==='required'?' · الزامی':'' }}</option>
            @foreach($dimensions->where('type','center') as $item)
                <option value="{{ $item['id'] }}">{{ $item['code'] }} · {{ $item['name'] }}</option>
            @endforeach
        </select>
    </label>
    @error('rows.'.$index.'.center_id')<small class="acct-field-error">{{ $message }}</small>@enderror
@endif
