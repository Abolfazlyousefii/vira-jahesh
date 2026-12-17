@use('Modules\Accounting\Actions\Ledger')
@use('Modules\Accounting\Actions\TrialBalanceReport', 'Trial')
@foreach(Trial::amounts($record,$columns) as $index=>$amount)
    @php($label = $groups[intdiv($index,2)].($index%2 === 0 ? ' بدهکار' : ' بستانکار'))
    <td @class(['tb-val','tb-start'=>$index%2 === 0,'tb-last'=>$index >= $columns-2,'tb-zero'=>!$amount]) data-label="{{ $label }}">
        <bdi dir="ltr">{{ $amount || ($footer ?? false) ? Ledger::formatAmount($amount) : '–' }}</bdi>
    </td>
@endforeach
