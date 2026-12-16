@use('Modules\Accounting\Actions\Ledger')
@use('Modules\Accounting\Actions\PartyLedgerReport', 'Report')

<div class="v-workspace v-unified-workspace acct acct-journal" x-data="journalEditorUi"
    @journal-picker-opened="$nextTick(() => open($refs.picker, opener))"
    @journal-picker-selected="$refs.picker.close()"
    @journal-row-added="$nextTick(() => focusRow($event.detail.index))">
    <header class="acct-hero">
        <div class="acct-title">
            <span class="acct-icon"><i data-lucide="file-text" aria-hidden="true"></i></span>
            <div>
                <h1>
                    @if($immutable)
                        سند حسابداری <bdi dir="ltr">{{ str_pad((string) $document->number, 5, '0', STR_PAD_LEFT) }}</bdi>
                    @else
                        {{ $document ? 'پیش‌نویس سند دستی' : 'سند دستی جدید' }}
                    @endif
                </h1>
                <p>{{ $immutable && $document->reverses_id ? 'سند معکوس' : 'ثبت دستی' }} · تومان</p>
            </div>
        </div>
        <div class="acct-actions">
            @if($immutable)
                <a class="acct-button" href="{{ route('panel.accounting.journal.print', $document->id) }}">
                    <i data-lucide="printer" aria-hidden="true"></i> چاپ سند
                </a>
            @endif
            @if($copyYear)
                <a class="acct-button" href="{{ route('panel.accounting.create', ['year' => $copyYear, 'copy' => $document->id, 'archive' => $archiveQuery]) }}">
                    <i data-lucide="copy" aria-hidden="true"></i> کپی به سند جدید
                </a>
            @endif
            <a class="acct-button" href="{{ $archiveUrl }}">
                <i data-lucide="arrow-right" aria-hidden="true"></i> بازگشت به اسناد
            </a>
        </div>
    </header>

    @if(($notice || session('accounting-notice')) && ! $errors->any())
        <p class="acct-feedback acct-success" role="status">{{ $notice ?: session('accounting-notice') }}</p>
    @endif
    @if($errors->any())
        <p class="acct-feedback acct-error" tabindex="-1" role="alert" x-init="$nextTick(() => $el.focus())">{{ $errors->first() }}</p>
    @endif
    @if($copied)
        <p class="acct-journal-facts" role="status">ردیف‌ها از سند مبنا کپی شدند. تاریخ، مبالغ و مدارک این ثبت را بررسی کنید و پیش‌نویس تازه را ذخیره کنید.</p>
    @endif

    @if($editable)
        <form class="acct-editor acct-journal-form" wire:submit="save" @keydown.alt.enter.prevent.stop="$wire.addRow()">
            <div class="acct-editor-main">
                <section class="acct-card">
                    <div class="acct-card-head"><h2>مشخصات سند</h2><span class="acct-chip" data-state="draft">{{ $document ? 'پیش‌نویس' : 'سند جدید' }}</span></div>
                    <div class="acct-fields acct-form-pad acct-journal-header-fields">
                        <label>تاریخ شمسی
                            <input type="text" wire:model="journalDate" dir="ltr" maxlength="10" inputmode="numeric" placeholder="۱۴۰۵/۰۱/۰۱" required>
                            @error('journalDate')<small class="acct-field-error">{{ $message }}</small>@enderror
                        </label>
                        <label>شرح سند
                            <input type="text" wire:model="journalDescription" maxlength="500" placeholder="مثلاً دریافت بانکی از مشتری" required>
                            @error('journalDescription')<small class="acct-field-error">{{ $message }}</small>@enderror
                        </label>
                        <label>شماره یا مرجع مدرک
                            <input type="text" wire:model="journalReference" maxlength="120" placeholder="اختیاری">
                            @error('journalReference')<small class="acct-field-error">{{ $message }}</small>@enderror
                        </label>
                    </div>
                </section>

                <section class="acct-card acct-journal-lines" aria-label="ردیف‌های سند">
                    <div class="acct-card-head">
                        <h2>ردیف‌های سند <small> {{ count($rows) }} ردیف</small></h2>
                        <div class="acct-actions acct-line-actions">
                            <kbd dir="ltr">Alt + Enter</kbd>
                            <button class="acct-button acct-small" type="button" wire:click="addRow" wire:loading.attr="disabled" wire:target="addRow"
                                aria-keyshortcuts="Alt+Enter" @disabled(count($rows) >= Ledger::MAX_ROWS)>
                                <i data-lucide="plus" aria-hidden="true"></i> افزودن ردیف
                            </button>
                        </div>
                    </div>
                    <div class="acct-journal-grid acct-journal-columns" aria-hidden="true">
                        <span>ردیف</span><span>حساب معین</span><span>تفصیلی شخص</span><span>بدهکار</span><span>بستانکار</span><span>شرح ردیف</span><span>عملیات</span>
                    </div>
                    @foreach($rows as $index => $row)
                        @php($account = $accounts->get($row['account_id'] ?? null))
                        <div class="acct-journal-grid acct-entry-row" wire:key="accounting-row-{{ $rowKeys[$index] ?? $index }}" data-journal-row="{{ $index }}"
                            role="group" aria-label="ردیف {{ $loop->iteration }}">
                            <span class="acct-entry-index" aria-hidden="true">{{ $loop->iteration }}</span>
                            <div class="acct-entry-account">
                                <button class="acct-journal-picker-button" data-journal-field data-journal-first type="button" aria-haspopup="dialog"
                                    aria-label="حساب معین ردیف {{ $loop->iteration }}{{ $account ? '، '.$account->name : '' }}"
                                    @error('rows.'.$index.'.account_id') aria-invalid="true" aria-describedby="journal-account-error-{{ $index }}" @enderror
                                    @click="opener = $el; $wire.openPicker({{ $index }}, 'account')">
                                    @if($account)
                                        <span>{{ $account->name }}{{ $account->active ? '' : ' · بایگانی‌شده' }}</span>
                                        <small><bdi dir="ltr">{{ $account->code }}</bdi></small>
                                    @else
                                        <span>انتخاب معین</span><i data-lucide="search" aria-hidden="true"></i>
                                    @endif
                                </button>
                                @error('rows.'.$index.'.account_id')<small id="journal-account-error-{{ $index }}" class="acct-field-error">{{ $message }}</small>@enderror
                            </div>
                            <div class="acct-entry-party">
                                <button class="acct-journal-picker-button" data-journal-field type="button" aria-haspopup="dialog"
                                    aria-label="تفصیلی ردیف {{ $loop->iteration }}{{ $selected->has($row['party_id'] ?? null) ? '، '.$selected[$row['party_id']] : ($account?->party_required ? '، الزامی' : '') }}"
                                    @error('rows.'.$index.'.party_id') aria-invalid="true" aria-describedby="journal-party-error-{{ $index }}" @enderror
                                    @click="opener = $el; $wire.openPicker({{ $index }}, 'party')">
                                    <span>{{ $selected->get($row['party_id'] ?? null) ?: ($account?->party_required ? 'انتخاب الزامی' : 'انتخاب شخص') }}</span>
                                    @if($selected->has($row['party_id'] ?? null))
                                        <small><bdi dir="ltr">{{ Report::partyCode($row['party_id']) }}</bdi></small>
                                    @else
                                        <i data-lucide="user-round" aria-hidden="true"></i>
                                    @endif
                                </button>
                                @error('rows.'.$index.'.party_id')<small id="journal-party-error-{{ $index }}" class="acct-field-error">{{ $message }}</small>@enderror
                            </div>
                            <label class="acct-entry-money">
                                <span class="acct-entry-label">بدهکار</span>
                                <input aria-label="بدهکار ردیف {{ $loop->iteration }}" data-journal-field wire:model.live.debounce.300ms="rows.{{ $index }}.debit"
                                    type="text" dir="ltr" inputmode="numeric" maxlength="19" placeholder="۰" @keydown.enter.prevent="nextCell($event)"
                                    @error('rows.'.$index.'.debit') aria-invalid="true" @enderror>
                                @error('rows.'.$index.'.debit')<small class="acct-field-error">{{ $message }}</small>@enderror
                            </label>
                            <label class="acct-entry-money">
                                <span class="acct-entry-label">بستانکار</span>
                                <input aria-label="بستانکار ردیف {{ $loop->iteration }}" data-journal-field wire:model.live.debounce.300ms="rows.{{ $index }}.credit"
                                    type="text" dir="ltr" inputmode="numeric" maxlength="19" placeholder="۰" @keydown.enter.prevent="nextCell($event)"
                                    @error('rows.'.$index.'.credit') aria-invalid="true" @enderror>
                                @error('rows.'.$index.'.credit')<small class="acct-field-error">{{ $message }}</small>@enderror
                            </label>
                            <label class="acct-entry-note">
                                <span class="acct-entry-label">شرح ردیف</span>
                                <input aria-label="شرح ردیف {{ $loop->iteration }}" data-journal-field wire:model="rows.{{ $index }}.note"
                                    maxlength="200" placeholder="اختیاری" @keydown.enter.prevent="nextCell($event)"
                                    @error('rows.'.$index.'.note') aria-invalid="true" @enderror>
                                @error('rows.'.$index.'.note')<small class="acct-field-error">{{ $message }}</small>@enderror
                            </label>
                            <div class="acct-entry-actions" role="group" aria-label="عملیات ردیف {{ $loop->iteration }}">
                                <button class="acct-button acct-entry-icon" type="button" wire:click="duplicateRow({{ $index }})"
                                    aria-label="کپی ردیف {{ $loop->iteration }}" title="کپی ردیف"
                                    wire:loading.attr="disabled" wire:target="duplicateRow,removeRow,addRow"
                                    @disabled(! $account || count($rows) >= Ledger::MAX_ROWS)><i data-lucide="copy" aria-hidden="true"></i></button>
                                @if(count($rows) > 1)
                                    <button class="acct-button acct-remove acct-entry-icon" type="button" wire:click="removeRow({{ $index }})"
                                        aria-label="حذف ردیف {{ $loop->iteration }}" title="حذف ردیف"
                                        wire:loading.attr="disabled" wire:target="duplicateRow,removeRow,addRow"><i data-lucide="trash-2" aria-hidden="true"></i></button>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </section>
                @if($document)
                    @include('accounting::journal-evidence')
                @endif
            </div>
            <aside class="acct-card acct-summary">
                <div class="acct-journal-balance">
                    <div class="acct-balance-title">
                        <h2>تراز سند <small>تومان</small></h2>
                        <span class="acct-chip" data-state="{{ $debitTotal || $creditTotal ? ($debitTotal === $creditTotal ? 'posted' : 'draft') : 'empty' }}" role="status">
                            {{ $debitTotal || $creditTotal ? ($debitTotal === $creditTotal ? 'جمع‌های برابر' : 'نامتوازن') : 'در انتظار ورود مبلغ' }}
                        </span>
                    </div>
                    <dl>
                        <div><dt>جمع بدهکار</dt><dd class="acct-num"><bdi dir="ltr">{{ Ledger::formatAmount($debitTotal) }}</bdi></dd></div>
                        <div><dt>جمع بستانکار</dt><dd class="acct-num"><bdi dir="ltr">{{ Ledger::formatAmount($creditTotal) }}</bdi></dd></div>
                        <div class="acct-difference"><dt>اختلاف</dt><dd class="acct-num"><bdi dir="ltr">{{ Ledger::formatAmount(abs($debitTotal - $creditTotal)) }}</bdi></dd></div>
                    </dl>
                </div>
                <div class="acct-summary-actions">
                    @if($document && auth()->user()->can('accounting-posting.manage'))
                        <button class="acct-button acct-primary" type="button" wire:click="post" wire:loading.attr="disabled"
                            wire:target="save,post,discard,journalEvidence,uploadEvidence,removeEvidence"
                            wire:confirm="این سند به‌صورت قطعی و شماره‌دار ثبت شود؟">ثبت قطعی سند</button>
                    @endif
                    <button class="acct-button {{ $document && auth()->user()->can('accounting-posting.manage') ? '' : 'acct-primary' }}" type="submit"
                        wire:loading.attr="disabled" wire:target="save,post,discard,journalEvidence,uploadEvidence,removeEvidence">
                        <i data-lucide="save" aria-hidden="true"></i> ذخیرهٔ پیش‌نویس
                    </button>
                    @if($document)
                        <button class="acct-button acct-remove" type="button" wire:click="discard"
                            wire:loading.attr="disabled" wire:target="save,post,discard,journalEvidence,uploadEvidence,removeEvidence"
                            wire:confirm="این پیش‌نویس حذف شود؟">حذف پیش‌نویس</button>
                    @endif
                </div>
            </aside>
        </form>
        @include('accounting::journal-picker')
    @else
        <section class="acct-card">
            <div class="acct-card-head">
                <div><h2>{{ $journalDescription }}</h2><p><bdi dir="ltr">{{ $journalDate }}</bdi></p></div>
                <span class="acct-chip" data-state="{{ $immutable ? 'posted' : 'draft' }}">{{ $immutable ? 'قطعی' : 'پیش‌نویس' }}</span>
            </div>
            @if($document->reference)
                <div class="acct-journal-facts"><span>مرجع مدرک</span> <strong><bdi>{{ $document->reference }}</bdi></strong></div>
            @endif
            <div class="acct-table-wrap" tabindex="0" aria-label="اقلام سند">
                <table class="acct-table">
                    <thead><tr><th scope="col">حساب معین</th><th scope="col">تفصیلی و شرح</th><th scope="col">بدهکار</th><th scope="col">بستانکار</th></tr></thead>
                    <tbody>
                        @foreach($data as $line)
                            <tr>
                                <td><a href="{{ route('panel.accounting', ['tab' => 'ledger', 'year' => $document->year_id, 'account' => $line->account_id]) }}">{{ $line->name }}</a><small>{{ $line->code }}</small></td>
                                <td>
                                    @if($line->party_id)
                                        @php($tradeAccount = in_array($line->code, array_column(Report::ROLES, 0), true))
                                        @if($immutable && $tradeAccount)
                                            <a href="{{ route('panel.accounting.parties.show', ['partyId' => $line->party_id, 'side' => Report::roleForCode($line->code), 'year' => $document->year_id]) }}">{{ $line->party_name ?: 'گردش حساب شخص' }} <small>گردش حساب · <bdi dir="ltr">{{ Report::partyCode($line->party_id) }}</bdi></small></a>
                                        @else
                                            {{ $line->party_name }} <small><bdi dir="ltr">{{ Report::partyCode($line->party_id) }}</bdi></small>
                                        @endif
                                    @else
                                        —
                                    @endif
                                    @if($line->note)<small>{{ $line->note }}</small>@endif
                                </td>
                                <td class="acct-num"><bdi dir="ltr">{{ $line->debit ? Ledger::formatAmount($line->debit) : '—' }}</bdi></td>
                                <td class="acct-num"><bdi dir="ltr">{{ $line->credit ? Ledger::formatAmount($line->credit) : '—' }}</bdi></td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot><tr><th scope="row" colspan="2">جمع سند · تومان</th><td class="acct-num">{{ Ledger::formatAmount($debitTotal) }}</td><td class="acct-num">{{ Ledger::formatAmount($creditTotal) }}</td></tr></tfoot>
                </table>
            </div>
        </section>
        @if($document->evidence_path)
            @include('accounting::journal-evidence')
        @endif
        @if($reversed || $document->reverses_id)
            <a class="acct-button" href="{{ route('panel.accounting.journal', ['journalId' => $reversed ?: $document->reverses_id, 'archive' => $archiveQuery]) }}">{{ $reversed ? 'مشاهدهٔ سند معکوس' : 'مشاهدهٔ سند اصلی' }}</a>
        @elseif($immutable && auth()->user()->can('accounting-posting.manage'))
            <details class="acct-card acct-details" @if($errors->any()) open @endif>
                <summary>ثبت سند معکوس</summary>
                <form wire:submit="reverse" class="acct-form acct-form-pad">
                    <div class="acct-fields acct-document-fields">
                        <label>تاریخ شمسی <input wire:model="reversalDate" dir="ltr" maxlength="10" required></label>
                        <label>علت اصلاح <input wire:model="reversalReason" maxlength="400" required></label>
                    </div>
                    <button type="submit" class="acct-button" wire:confirm="سند معکوس قطعی ثبت شود؟">ثبت سند معکوس</button>
                </form>
            </details>
        @elseif(! $immutable && auth()->user()->can('accounting-posting.manage'))
            <button type="button" class="acct-button acct-primary" wire:click="post" wire:confirm="سند قطعی و دارای شماره شود؟">ثبت قطعی سند</button>
        @endif
    @endif
</div>
