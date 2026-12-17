@use('Modules\Accounting\Actions\PartyLedgerReport', 'Report')
<dialog class="pal-dialog" wire:ignore.self x-ref="period" data-commerce-dialog aria-labelledby="pal-period-title" @close="restore()" @click="if ($event.target === $el) $el.close()">
    <header class="pal-dialog-head"><div><h2 id="pal-period-title">بازهٔ گزارش</h2><p>سال مالی و بازهٔ شمسی را انتخاب کنید.</p></div><button class="pal-button pal-square" type="button" @click="$refs.period.close()" aria-label="بستن بازه"><i data-lucide="x" aria-hidden="true"></i></button></header>
    <form wire:submit="applyPeriod" novalidate>
        <div class="pal-dialog-body pal-period-form">
            <label>سال مالی<select wire:model.live="rangeYear" autofocus>
                <option value="" disabled>انتخاب سال مالی</option>
                @foreach($years as $year)<option value="{{ $year->id }}">{{ $year->name }}</option>@endforeach
            </select></label>
            <div class="pal-actions"><button class="pal-button" type="button" wire:click="rangePreset('year')">کل سال مالی</button><button class="pal-button" type="button" wire:click="rangePreset('month')">ماه جاری</button></div>
            <div class="pal-date-fields">
                <label>از تاریخ<input wire:model="rangeFrom" inputmode="numeric" dir="ltr" maxlength="10" placeholder="۱۴۰۵/۰۱/۰۱" autocomplete="off" @error('rangeFrom') aria-invalid="true" aria-describedby="pal-start-error" @enderror></label>
                <label>تا تاریخ<input wire:model="rangeTo" inputmode="numeric" dir="ltr" maxlength="10" placeholder="۱۴۰۵/۱۲/۲۹" autocomplete="off" @error('rangeTo') aria-invalid="true" aria-describedby="pal-end-error" @enderror></label>
            </div>
            @error('rangeFrom')<p id="pal-start-error" class="pal-error" role="alert">{{ $message }}</p>@enderror
            @error('rangeTo')<p id="pal-end-error" class="pal-error" role="alert">{{ $message }}</p>@enderror
        </div>
        <footer class="pal-dialog-foot"><button type="button" class="pal-button" @click="$refs.period.close()">انصراف</button><button class="pal-button pal-primary" wire:loading.attr="disabled">اعمال بازه</button></footer>
    </form>
</dialog>
@if($statement)
    <dialog class="pal-dialog pal-document" wire:ignore.self x-ref="journal" data-commerce-dialog aria-labelledby="pal-document-title"
        @close="restore(); if ($wire.journalId !== null) $wire.closeJournal()" @click="if ($event.target === $el) $el.close()">
        @if($preview)
            @php
                $document = $preview['document'];
                $reference = $preview['reference'];
            @endphp
            <header class="pal-dialog-head">
                <div><h2 id="pal-document-title">سند حسابداری <bdi>{{ Report::number($document->number) }}</bdi></h2><p>{{ $document->description }}</p></div>
                <button class="pal-button pal-square" type="button" @click="$refs.journal.close()" aria-label="بستن سند" autofocus><i data-lucide="x" aria-hidden="true"></i></button>
            </header>
            <div class="pal-dialog-body">
                <dl class="pal-doc-meta">
                    <div><dt>تاریخ سند</dt><dd><bdi dir="ltr">{{ $jalali($document->document_date) }}</bdi></dd></div>
                    <div><dt>منشأ</dt><dd>{{ \Modules\Accounting\Actions\FiscalClosing::label($document) }} @if($reference) · <a class="pal-document-link" href="{{ route('panel.accounting.journal', $reference->id) }}">سند <bdi>{{ Report::number($reference->number) }}</bdi></a>@endif</dd></div>
                    <div><dt>وضعیت</dt><dd><span class="pal-tag" data-tone="teal">قطعی</span></dd></div>
                    @if(filled($document->reference))
                        <div><dt>مرجع مدرک</dt><dd><bdi>{{ $document->reference }}</bdi></dd></div>
                    @endif
                    @if($document->evidence_path)
                        <div><dt>پیوست</dt><dd><a class="pal-document-link" href="{{ route('panel.accounting.evidence', $document->id) }}"><bdi>{{ $document->evidence_name }}</bdi></a></dd></div>
                    @endif
                </dl>
                <div class="pal-document-table" tabindex="0" aria-label="ردیف‌های سند">
                    <table class="pal-table"><thead><tr><th scope="col">حساب معین</th><th scope="col">تفصیلی</th><th scope="col" class="pal-num">بدهکار</th><th scope="col" class="pal-num">بستانکار</th></tr></thead>
                        <tbody>@foreach($preview['lines'] as $line)
                            <tr><td><a class="pal-document-link" href="{{ route('panel.accounting', ['tab'=>'ledger','year'=>$period->id,'account'=>$line->account_id,'from'=>$from,'to'=>$to]) }}">{{ $line->name }}</a> <small><bdi>{{ $line->code }}</bdi></small>@if($line->note)<div class="pal-source">{{ $line->note }}</div>@endif</td>
                                <td>{{ $line->party_name ?? '–' }}</td><td class="pal-num" data-label="بدهکار">{{ $line->debit ? $formatter($line->debit) : '–' }}</td><td class="pal-num" data-label="بستانکار">{{ $line->credit ? $formatter($line->credit) : '–' }}</td></tr>
                        @endforeach</tbody>
                        <tfoot><tr><th scope="row" colspan="2">جمع سند · تومان</th><td class="pal-num" data-label="بدهکار">{{ $formatter($preview['lines']->sum('debit')) }}</td><td class="pal-num" data-label="بستانکار">{{ $formatter($preview['lines']->sum('credit')) }}</td></tr></tfoot>
                    </table>
                </div>
            </div>
            <footer class="pal-dialog-foot"><button class="pal-button" type="button" @click="$refs.journal.close()">بازگشت به گردش</button><a class="pal-button pal-primary" href="{{ route('panel.accounting.journal', $document->id) }}">باز کردن سند</a></footer>
        @endif
    </dialog>
@endif
