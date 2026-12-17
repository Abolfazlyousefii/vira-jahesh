@use('Modules\Accounting\Actions\PartyLedgerReport', 'Report')
<div class="pal-register-tools">
    <div class="pal-account-line">
        <span class="pal-tag" data-tone="blue"><bdi>{{ $statement['account']->code }}</bdi></span>
        <a class="pal-document-link" title="مشاهدهٔ گردش کل معین" href="{{ route('panel.accounting', ['tab'=>'ledger','year'=>$period->id,'account'=>$statement['account']->id,'from'=>$from,'to'=>$to]) }}">{{ $statement['account']->name }} <i data-lucide="external-link" aria-hidden="true"></i></a>
        @foreach($statement['otherSides'] as $other)
            <a class="pal-button" href="{{ route('panel.accounting.parties.show', $listParams + ['partyId' => $statement['party']->id, 'side' => $other, 'returnPage' => max(1, $returnPage)]) }}">حساب {{ Report::ROLES[$other][1] }} همین شخص <i data-lucide="chevron-left" aria-hidden="true"></i></a>
        @endforeach
    </div>
    <input class="pal-movement-search" type="search" maxlength="100" wire:model.live.debounce.300ms="movementSearch" placeholder="جست‌وجوی سند یا مرجع…" aria-label="جست‌وجو در گردش شخص">
    @include('accounting::flow-filter')
    <select wire:model.live="source" aria-label="منشأ سند">
        @foreach(Report::SOURCES as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
    </select>
</div>
@if(filled($movementSearch) || $source !== 'all' || $flow !== 'all')
    <div class="pal-filter-hint pal-register-hint">
        <button type="button" class="pal-document-link" wire:click="clearMovementFilters">پاک کردن فیلترها</button>
        <span role="status">جمع‌ها و مانده‌ها برای کل بازه‌اند. فقط ردیف‌های مطابق فیلتر نمایش داده می‌شوند.</span>
    </div>
@endif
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
                        <div class="pal-source"><span class="pal-tag" data-tone="{{ $line->reverses_id ? 'rose' : 'blue' }}">{{ \Modules\Accounting\Actions\FiscalClosing::label($line) }}</span>
                            @if(filled($line->reference))<span>مدرک <bdi>{{ $line->reference }}</bdi></span>@endif
                            @if($line->reference_number)<span>معکوس سند <bdi>{{ Report::number($line->reference_number) }}</bdi></span>@endif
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
    <div class="pal-empty"><span class="pal-tile-icon" data-tone="blue"><i data-lucide="search" aria-hidden="true"></i></span><h3>گردشی در این نما وجود ندارد</h3><p>بازه یا فیلترهای گردش را تغییر دهید.</p></div>
@endif
