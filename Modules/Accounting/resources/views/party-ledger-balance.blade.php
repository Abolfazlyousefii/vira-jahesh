@use('Modules\Accounting\Actions\PartyLedgerReport', 'Report')
<span @class(['pal-balance', 'pal-debit' => $value > 0, 'pal-credit' => $value < 0, 'pal-zero' => $value == 0])>
    <strong><bdi>{{ $formatter(abs((int) $value)) }}</bdi></strong><small>{{ Report::balanceLabel($value) }}</small>
</span>
