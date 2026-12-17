@use('Modules\Accounting\Actions\Ledger')
@use('Modules\Accounting\Actions\PartyLedgerReport', 'Report')
<dialog class="fr-preview" aria-labelledby="fr-title" x-ref="preview" wire:ignore.self data-commerce-dialog
    @close="restore(); $wire.dismissPreview()" @keydown.escape.prevent.stop="$el.close()"
    @click="if ($event.target === $el) $el.close()">
    @if($preview)
        @php
            $doc = $preview['document'];
            $draft = $doc->status === 'draft';
            $difference = $preview['debit'] - $preview['credit'];
            $target = route('panel.accounting.journal', ['journalId'=>$doc->id, 'archive'=>$archiveQuery]);
            $periodArgs = array_filter(['year'=>$year->id,'from'=>$from,'to'=>$to], fn ($value) => filled($value));
        @endphp
        <div class="fr-sheet">
            <header>
                <div class="fr-title">
                    <span class="fr-symbol"><i data-lucide="file-text" aria-hidden="true"></i></span>
                    <div><h2 id="fr-title" aria-live="polite">{{ $draft ? 'پیش‌نویس سند' : 'سند '.Report::number($doc->number) }}</h2>
                    <small><bdi dir="ltr">{{ $dates($doc->document_date) }}</bdi> · {{ \Modules\Accounting\Actions\FiscalClosing::label($doc) }} · {{ $preview['lines']->count() }} ردیف</small></div>
                </div>
                <button type="button" class="fr-icon" @click="$refs.preview.close()" aria-label="بستن پیش‌نمایش" autofocus><i data-lucide="x" aria-hidden="true"></i></button>
            </header>
            <div class="fr-body" wire:key="fr-sheet-{{ $doc->id }}" wire:loading.class="gl-wait" wire:target="previewJournal">
                <div class="fr-info">
                    <h3>{{ $doc->description }}</h3>
                    <div class="fr-facts">
                        @if(filled($doc->reference))<span>مرجع <bdi>{{ $doc->reference }}</bdi></span>@endif
                        @if($author = $preview['people']->get($doc->author_id))<span>ثبت‌کننده <b>{{ $author }}</b></span>@endif
                        @if($approver = $preview['people']->get($doc->posted_by))<span>قطعی‌کننده <b>{{ $approver }}</b></span>@endif
                        @if($linked = $preview['linked'])
                            <a href="{{ route('panel.accounting.journal', ['journalId'=>$linked->id,'archive'=>$archiveQuery]) }}" target="_blank" rel="noopener">
                                {{ $doc->reverses_id ? 'سند مبنا' : 'سند معکوس' }} <bdi>{{ Report::number($linked->number) }}</bdi>
                                <i data-lucide="external-link" aria-hidden="true"></i>
                            </a>
                        @endif
                        @if($doc->evidence_path)<a href="{{ route('panel.accounting.evidence',$doc->id) }}" target="_blank" rel="noopener"><i data-lucide="paperclip" aria-hidden="true"></i> دریافت پیوست</a>@endif
                    </div>
                </div>
                <table class="fr-lines" aria-label="ردیف‌های سند به تومان">
                    <thead><tr><th scope="col">حساب و تفصیلی</th><th scope="col">بدهکار</th><th scope="col">بستانکار</th></tr></thead>
                    <tbody>
                    @foreach($preview['lines'] as $entry)
                        <tr @class(['fr-match'=>$tab === 'ledger' && $accountId === $entry->account_id])>
                            <td>
                                <a href="{{ $link('ledger',['account'=>$entry->account_id] + $periodArgs) }}" target="_blank" rel="noopener" aria-label="گردش معین {{ $entry->name }}" title="مشاهدهٔ گردش در برگهٔ جدید">
                                    <bdi>{{ $entry->code }}</bdi> {{ $entry->name }} <i data-lucide="external-link" aria-hidden="true"></i>
                                </a>
                                @if($entry->party_id && !$draft && in_array($entry->code,array_column(Report::ROLES,0),true))
                                    <a class="fr-party" href="{{ route('panel.accounting.parties.show',['partyId'=>$entry->party_id,'side'=>Report::roleForCode($entry->code)] + $periodArgs) }}" target="_blank" rel="noopener">{{ $entry->party_name ?: 'گردش شخص' }} · {{ Report::partyCode($entry->party_id) }}</a>
                                @elseif($entry->party_name)<small>{{ $entry->party_name }}</small>@endif
                                @if($entry->detail_name || $entry->center_name)<small>{{ collect([$entry->detail_name,$entry->center_name])->filter()->implode(' · ') }}</small>@endif
                                @if(filled($entry->note))<small>{{ $entry->note }}</small>@endif
                            </td>
                            @foreach(['debit'=>'بدهکار','credit'=>'بستانکار'] as $field=>$label)
                                <td data-label="{{ $label }}"><bdi dir="ltr">{{ $entry->{$field} ? Ledger::formatAmount($entry->{$field}) : '—' }}</bdi></td>
                            @endforeach
                        </tr>
                    @endforeach
                    </tbody>
                    <tfoot><tr><th scope="row">جمع به تومان</th>
                        @foreach(['debit'=>'بدهکار','credit'=>'بستانکار'] as $field=>$label)
                            <td data-label="{{ $label }}"><bdi dir="ltr">{{ Ledger::formatAmount($preview[$field]) }}</bdi></td>
                        @endforeach
                    </tr></tfoot>
                </table>
                @if($draft)
                    <p class="fr-advice">این پیش‌نویس در گردش حساب اثری ندارد.
                        @if($difference) کسری {{ $difference > 0 ? 'بستانکار' : 'بدهکار' }} <bdi dir="ltr">{{ Ledger::formatAmount(abs($difference)) }}</bdi> تومان@endif
                    </p>
                @endif
            </div>
            <footer>
                <div class="fr-travel" aria-label="مرور اسناد همین صفحه">
                    <button class="fr-icon" type="button" @if($preview['previous']) wire:click="previewJournal({{ $preview['previous'] }})" wire:loading.attr="disabled" @else disabled @endif aria-label="سند قبلی" title="سند قبلی"><i data-lucide="chevron-right" aria-hidden="true"></i></button>
                    <span title="اسناد همین صفحه" aria-live="polite">{{ $preview['position'] }} از {{ $preview['count'] }}</span>
                    <button class="fr-icon" type="button" @if($preview['next']) wire:click="previewJournal({{ $preview['next'] }})" wire:loading.attr="disabled" @else disabled @endif aria-label="سند بعدی" title="سند بعدی"><i data-lucide="chevron-left" aria-hidden="true"></i></button>
                </div>
                <div class="fr-travel">
                    @unless($draft)<a class="fr-icon" aria-label="چاپ سند" title="چاپ سند" href="{{ route('panel.accounting.journal.print',$doc->id) }}" target="_blank" rel="noopener"><i data-lucide="printer" aria-hidden="true"></i></a>@endunless
                    <a class="acct-button acct-primary" href="{{ $target }}" @if($tab === 'ledger') target="_blank" rel="noopener" @endif>
                        {{ $draft && $canWrite && !$year->closed_at ? 'ادامهٔ ثبت' : 'باز کردن سند' }} <i data-lucide="arrow-left" aria-hidden="true"></i>
                    </a>
                </div>
            </footer>
        </div>
    @endif
</dialog>
