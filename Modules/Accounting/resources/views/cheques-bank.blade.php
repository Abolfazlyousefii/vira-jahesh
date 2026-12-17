<label>{{ $mode==='form'?'حساب صادرکننده':'واریز به حساب' }}
    <select wire:model="{{ $mode==='form'?'form':'action' }}.account">
        <option value="">انتخاب حساب بانکی</option>
        @foreach($banks as $b)<option value="{{ $b['id'] }}">{{ $b['name'] }} · {{ $b['code'] }}</option>@endforeach
    </select>
    @if($banks->isEmpty())
        <small class="tr-error">ابتدا حساب بانکی را در خزانه تعریف کنید.</small>
        @if(auth()->user()->can('accounting-treasury.view') && auth()->user()->can('accounting-settings.manage'))
            <a href="{{ route('panel.accounting.treasury') }}" target="_blank" rel="noopener">باز کردن خزانه در زبانهٔ جدید</a>
        @endif
    @endif
</label>
