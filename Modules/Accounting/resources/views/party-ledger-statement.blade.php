@use('Modules\Accounting\Actions\PartyLedgerReport', 'Report')
<div class="pal-register-tools">
    <div class="pal-account-line">
        <span class="pal-tag" data-tone="blue"><bdi>{{ $statement['account']->code }}</bdi></span>
        <strong>{{ $statement['account']->name }}</strong>
        @foreach($statement['otherSides'] as $other)
            <a class="pal-button" href="{{ route('panel.accounting.parties.show', $listParams + ['partyId' => $statement['party']->id, 'side' => $other, 'returnPage' => max(1, $returnPage)]) }}">حساب {{ Report::ROLES[$other][1] }} همین شخص <i data-lucide="chevron-left" aria-hidden="true"></i></a>
        @endforeach
    </div>
    <select wire:model.live="source" aria-label="منشأ سند">
        @foreach(Report::SOURCES as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
    </select>
</div>
<div class="pal-table-zone">
    <table class="pal-table pal-movement-table" aria-label="ردیف‌های گردش حساب">
        <thead><tr><th scope="col">تاریخ</th><th scope="col">سند</th><th scope="col">شرح و مرجع</th><th scope="col" class="pal-num">بدهکار</th><th scope="col" class="pal-num">بستانکار</th><th scope="col" class="pal-num">مانده پس از ثبت</th></tr></thead>
        <tbody>
            @if($rows->onFirstPage())
                <tr class="pal-opening"><td colspan="5">ماندهٔ پیش از <bdi dir="ltr">{{ $jalali($period->from) }}</bdi></td><td class="pal-num">@include('accounting::party-ledger-balance', ['value' => $summary->opening])</td></tr>
            @endif
            @foreach($rows as $line)
                <tr wire:key="pal-line-{{ $line->id }}">
                    <td><bdi dir="ltr">{{ $jalali($line->document_date) }}</bdi></td>
                    <td><button class="pal-document-link" type="button" aria-haspopup="dialog" @click="opener = $el; $wire.openJournal({{ $line->journal_id }})">سند <bdi>{{ Report::number($line->number) }}</bdi></button></td>
                    <td>{{ $line->description }}
                        <div class="pal-source"><span class="pal-tag" data-tone="{{ $line->reverses_id ? 'rose' : 'blue' }}">{{ $line->reverses_id ? 'سند معکوس' : 'ثبت دستی' }}</span>
                            @if($line->reference_number)<span>مرجع <bdi>{{ Report::number($line->reference_number) }}</bdi></span>@endif
                            @if($line->note)<span>{{ $line->note }}</span>@endif
                        </div>
                    </td>
                    <td class="pal-num" data-label="بدهکار">{{ $line->debit ? $formatter($line->debit) : '–' }}</td>
                    <td class="pal-num" data-label="بستانکار">{{ $line->credit ? $formatter($line->credit) : '–' }}</td>
                    <td class="pal-num" data-label="مانده">@include('accounting::party-ledger-balance', ['value' => $line->running])</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
@if(!$rows->count())
    <div class="pal-empty"><span class="pal-tile-icon" data-tone="blue"><i data-lucide="search" aria-hidden="true"></i></span><h3>گردشی در این نما وجود ندارد</h3><p>بازهٔ گزارش یا منشأ سند را تغییر دهید.</p></div>
@endif
