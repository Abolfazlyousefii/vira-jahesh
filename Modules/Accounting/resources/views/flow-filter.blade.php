<select wire:model.live="flow" aria-label="سمت گردش">
    @foreach(\Modules\Accounting\Actions\LedgerMovements::FLOWS as $key=>$label)
        <option value="{{ $key }}">{{ $label }}</option>
    @endforeach
</select>
