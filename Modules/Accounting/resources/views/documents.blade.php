@use('Modules\Accounting\Actions\Ledger')
@use('Modules\Accounting\Actions\PartyLedgerReport', 'Report')
@if($documents->isNotEmpty())
    <div class="acct-table-wrap acct-archive-table" tabindex="0" aria-label="فهرست اسناد">
        <table class="acct-table">
            <thead>
                <tr><th scope="col">شماره و تاریخ</th><th scope="col">شرح سند</th><th scope="col">تفصیلی شخص</th><th scope="col">منشأ</th><th scope="col">جمع سند <small>تومان</small></th><th scope="col">وضعیت</th><th scope="col">عملیات</th></tr>
            </thead>
            <tbody>
            @foreach($documents as $item)
                @php
                    $href = route('panel.accounting.journal', ['journalId' => $item->id, 'archive' => $archiveQuery]);
                    $hasDifference = (int) $item->total_debit !== (int) $item->total_credit;
                    $parties = $documentParties->get($item->id, collect())->unique('party_id');
                @endphp
                <tr wire:key="accounting-journal-{{ $item->id }}">
                    <td class="acct-archive-id">
                        @if($item->number)
                            <a class="acct-archive-number" href="{{ $href }}" aria-label="مشاهدهٔ سند {{ $item->number }}"><bdi dir="ltr">{{ str_pad((string) $item->number, 5, '0', STR_PAD_LEFT) }}</bdi></a>
                        @else
                            <span class="acct-muted">بدون شماره</span>
                        @endif
                        <small><bdi dir="ltr">{{ $dates($item->document_date) }}</bdi></small>
                    </td>
                    <td class="acct-archive-description">
                        <strong>{{ $item->description }}</strong>
                        @if($item->evidence_path)<i class="fr-clip" data-lucide="paperclip" aria-label="دارای پیوست" title="دارای پیوست"></i>@endif
                        @if($item->reference)<small>مرجع <bdi>{{ $item->reference }}</bdi></small>@endif
                    </td>
                    <td class="acct-archive-party">
                        @if($parties->isNotEmpty())
                            <span class="acct-mobile-label">تفصیلی شخص</span>
                            @foreach($parties->take(2) as $party)
                                @php($partyCode = Report::partyCode($party->party_id))
                                <button type="button" class="acct-party-filter" wire:click="chooseJournalParty({{ $party->party_id }})"
                                    aria-label="سندهای {{ $party->party_name ?: $partyCode }}">
                                    <span>{{ $party->party_name ?: 'طرف‌حساب' }}</span><small><bdi dir="ltr">{{ $partyCode }}</bdi></small>
                                </button>
                            @endforeach
                            @if($parties->count() > 2)
                                <a class="acct-archive-more" href="{{ $href }}">{{ $parties->count() - 2 }} طرف‌حساب دیگر</a>
                            @endif
                        @else
                            <span class="acct-party-none" aria-label="بدون تفصیلی شخص">—</span>
                        @endif
                    </td>
                    <td class="acct-archive-source">
                        <span class="acct-mobile-label">منشأ</span>
                        <span class="acct-chip" @if($item->reverses_id) data-state="reversal" @endif>{{ \Modules\Accounting\Actions\FiscalClosing::label($item) }}</span>
                    </td>
                    <td class="acct-archive-amount">
                        <span class="acct-mobile-label">مبلغ به تومان</span>
                        @if($hasDifference)
                            <span class="fr-unequal">نامتوازن</span>
                            <small>بدهکار <bdi class="acct-num" dir="ltr">{{ Ledger::formatAmount($item->total_debit) }}</bdi></small>
                            <small>بستانکار <bdi class="acct-num" dir="ltr">{{ Ledger::formatAmount($item->total_credit) }}</bdi></small>
                        @else
                            <strong><bdi class="acct-num" dir="ltr">{{ Ledger::formatAmount($item->total_debit) }}</bdi></strong>
                        @endif
                    </td>
                    <td class="acct-archive-state"><span class="acct-chip" data-state="{{ $item->status }}">{{ $item->status === 'posted' ? 'قطعی' : 'پیش‌نویس' }}</span></td>
                    <td class="acct-archive-action">
                        <div class="fr-actions">
                        @if($tab === 'journals')
                            <button type="button" class="fr-icon" aria-haspopup="dialog" title="پیش‌نمایش سند" aria-label="پیش‌نمایش {{ $item->number ?: $item->description }}"
                                @click="opener=$el; $wire.previewJournal({{ $item->id }})" wire:loading.attr="disabled" wire:target="previewJournal">
                                <i data-lucide="eye" aria-hidden="true"></i>
                            </button>
                        @endif
                        <a class="acct-button acct-small" href="{{ $href }}" aria-label="مشاهدهٔ {{ $item->description }}">
                            {{ $item->status === 'draft' && $canWrite && ! $year->closed_at ? 'ادامهٔ ثبت' : 'مشاهده' }}
                            <i data-lucide="chevron-left" aria-hidden="true"></i>
                        </a>
                        </div>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
@else
    @php($filtered = $tab === 'journals' && $hasJournalFilters)
    <div class="acct-archive-empty">
        <span class="acct-icon"><i data-lucide="{{ $filtered ? 'search' : 'file-text' }}" aria-hidden="true"></i></span>
        <p>{{ $filtered ? 'سندی مطابق فیلترها پیدا نشد.' : 'سندی برای این سال مالی ثبت نشده است.' }}</p>
        @if($filtered)
            <button type="button" class="acct-button acct-small" wire:click="clearJournalFilters">پاک کردن فیلترها</button>
        @elseif($tab === 'journals' && $canWrite && ! $year->closed_at)
            <a class="acct-button acct-small" href="{{ route('panel.accounting.create', ['year' => $year->id]) }}">ایجاد اولین سند</a>
        @endif
    </div>
@endif
