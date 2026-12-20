@use('Modules\Accounting\Actions\Ledger')
@use('Modules\Accounting\Actions\PartyLedgerReport', 'Report')

<div @class(['v-workspace v-unified-workspace acct acct-journal', 'acct-desk' => $editable]) x-data="journalEditorUi"
    @journal-reviewed="$nextTick(() => open($refs.review, opener))"
    @journal-picker-opened="$nextTick(() => pickerOpened())"
    @journal-search-ready="$nextTick(() => movePicker(1))"
    @journal-picker-selected="afterPick = $event.detail; $refs.picker.close()"
    @journal-amount-filled="$nextTick(() => formatRow($event.detail.index))"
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
                @if($originRule)
                    <a href="{{ route('panel.accounting.rules',['operation'=>$originRule->operation,'history'=>$originRule->revision]) }}">قاعدهٔ صدور · نسخهٔ {{ $originRule->revision }}</a>
                @endif
                @if($document?->sale_id)
                    @if($receiptRule)
                        <a href="{{ route('panel.accounting.rules',['operation'=>'receipt','history'=>$receiptRule->revision]) }}">قاعدهٔ دریافت · نسخهٔ {{ $receiptRule->revision }}</a>
                    @endif
                    @if(\Modules\Sales\Actions\InvoiceAccounting::visibleSale($document->sale_id))
                        <a href="{{ route('panel.sales.show',$document->sale_id) }}">فاکتور فروش <bdi>{{ $document->reference }}</bdi></a>
                    @endif
                    @if($saleParty)
                        <a href="{{ route('panel.accounting.parties.show',[$saleParty,'customer','year'=>$document->year_id]) }}">گردش حساب مشتری</a>
                    @endif
                @elseif(in_array($document?->treasury_kind,['sale_return','buy_return'],true))
                    @php($returnSide = $document->treasury_kind === 'sale_return' ? 'sale' : 'purchase')
                    @if(\Modules\Accounting\Support\ReturnAccess::visible($returnSide))
                        <a href="{{ route('panel.accounting.returns',['side'=>$returnSide,'year'=>$document->year_id,'journal'=>$document->id]) }}">مشاهدهٔ مرجوعی</a>
                    @endif
                @elseif($document?->treasury_kind==='purchase')
                    @if(app(\App\Support\ModuleAccess::class)->available('Inventory') && auth()->user()->can('inventory.view') && auth()->user()->can('accounting-purchases.view'))
                        <a href="{{ route('panel.accounting.purchases',['year'=>$document->year_id,'journal'=>$document->id]) }}">مشاهدهٔ فاکتور خرید</a>
                    @endif
                @elseif($document?->treasury_kind==='cost')
                    @if(\Modules\Accounting\Support\ValuationAccess::visible())
                        <a href="{{ route('panel.accounting.valuation',['year'=>$document->year_id,'journal'=>$document->id]) }}">حواله‌های سند بها</a>
                    @endif
                @elseif(in_array($document?->treasury_kind,['expense','petty'],true))
                    @can('accounting-expenses.view')<a href="{{ route('panel.accounting.expenses',['journal'=>$document->id]) }}">پروندهٔ هزینه و تنخواه</a>@endcan
                @elseif($document?->treasury_kind === 'cheque')
                    @can('accounting-cheques.view')<a href="{{ route('panel.accounting.cheques',['journal'=>$document->id]) }}">پروندهٔ چک</a>@endcan
                @elseif($document?->treasury_kind && auth()->user()->can('accounting-treasury.view'))
                    <a href="{{ route('panel.accounting.treasury',['year'=>$document->year_id,'journal'=>$document->id]) }}">مشاهدهٔ برگهٔ خزانه</a>
                @endif
                <p>{{ $editable ? '' : ($document ? \Modules\Accounting\Actions\FiscalClosing::label($document).' · ' : 'ثبت دستی · ') }}{{ $yearName }} · تومان</p>
            </div>
        </div>
        <div class="acct-actions">
            @if($editable)
                <button class="acct-button jd-help" type="button" aria-haspopup="dialog" @click="open($refs.shortcuts, $el)">
                    <i data-lucide="keyboard" aria-hidden="true"></i> میانبرها
                </button>
            @endif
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
            <a class="acct-button jd-back" aria-label="بازگشت به اسناد" href="{{ $archiveUrl }}">
                <i data-lucide="arrow-right" aria-hidden="true"></i> <span>بازگشت به اسناد</span>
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
        <form class="acct-editor acct-journal-form" wire:submit="save" @keydown.window="shortcut($event)">
            <div class="acct-editor-main">
                <section class="acct-card jd-document" aria-label="مشخصات سند">
                    <div class="acct-fields acct-form-pad acct-journal-header-fields">
                        <div>
                            <label>تاریخ شمسی
                                <input type="text" wire:model="journalDate" dir="ltr" maxlength="10" inputmode="numeric" placeholder="۱۴۰۵/۰۱/۰۱" required>
                                @error('journalDate')<small class="acct-field-error">{{ $message }}</small>@enderror
                            </label>
                        </div>
                        <div class="jd-description">
                            <label>شرح سند
                                <input type="text" wire:model="journalDescription" maxlength="500" placeholder="مثلاً دریافت بانکی از مشتری" required>
                                @error('journalDescription')<small class="acct-field-error">{{ $message }}</small>@enderror
                            </label>
                        </div>
                        <div>
                            <label>شماره مرجع
                                <input type="text" wire:model="journalReference" maxlength="120" placeholder="اختیاری">
                                @error('journalReference')<small class="acct-field-error">{{ $message }}</small>@enderror
                            </label>
                        </div>
                    </div>
                </section>

                <section class="acct-card acct-journal-lines" aria-label="ردیف‌های سند">
                    @include('accounting::journal-tools')
                    <div class="acct-journal-grid acct-journal-columns" aria-hidden="true">
                        <span>ردیف</span><span>حساب معین</span><span>تفصیلی و مرکز</span><span>بدهکار</span><span>بستانکار</span><span>شرح ردیف</span><span>عملیات</span>
                    </div>
                    {{-- A moved row must bind fresh inputs to its new indexed Livewire path. --}}
                    @foreach($rows as $index => $row)
                        @php($account = $accounts->get($row['account_id'] ?? null))
                        @php($rules = $account ? \Modules\Accounting\Support\ChartRules::account($account) : null)
                        <div class="acct-journal-grid acct-entry-row" wire:key="accounting-row-{{ $rowKeys[$index] ?? $index }}-at-{{ $index }}" data-journal-row="{{ $index }}"
                            x-init="$nextTick(() => formatRow({{ $index }}))" role="group" aria-label="ردیف {{ $loop->iteration }}" :class="{ 'jd-current': active === {{ $index }} }"
                            @focusin="active = {{ $index }}" @click="active = {{ $index }}" @input.capture="if ($event.target.matches('[data-money]')) groupInput($event.target)">
                            <span class="acct-entry-index" aria-hidden="true"><span>{{ $loop->iteration }}</span></span>
                            <div class="acct-entry-account">
                                <button class="acct-journal-picker-button" data-journal-field data-journal-first type="button" aria-haspopup="dialog"
                                    aria-label="حساب معین ردیف {{ $loop->iteration }}{{ $account ? '، '.$account->name : '' }}"
                                    @error('rows.'.$index.'.account_id') aria-invalid="true" aria-describedby="journal-account-error-{{ $index }}" @enderror
                                    @click="openPicker({{ $index }}, 'account', $el)">
                                    @if($account)
                                        <span>{{ $account->name }}{{ $account->active ? '' : ' · بایگانی‌شده' }}</span>
                                        <small><bdi dir="ltr">{{ $account->code }}</bdi></small>
                                    @else
                                        <span class="jd-placeholder">کد یا نام معین</span><i data-lucide="search" aria-hidden="true"></i>
                                    @endif
                                </button>
                                @if($account)
                                    <a class="acct-account-path" target="_blank" rel="noopener" href="{{ route('panel.accounting', ['tab'=>'ledger','year'=>$returnYear,'account'=>$account->id]) }}"
                                        aria-label="گردش {{ $account->name }} در برگهٔ جدید" title="مشاهدهٔ گردش حساب">
                                        {{ $account->category_name }} / {{ $account->parent_name }} <i data-lucide="external-link" aria-hidden="true"></i>
                                    </a>
                                @endif
                                @error('rows.'.$index.'.account_id')<small id="journal-account-error-{{ $index }}" class="acct-field-error">{{ $message }}</small>@enderror
                            </div>
                            <div class="acct-entry-party">
                                @if(!$rules || $rules['legacyParty'] || in_array('party', $rules['groups'], true))
                                <button class="acct-journal-picker-button" data-journal-field type="button" aria-haspopup="dialog"
                                    aria-label="تفصیلی ردیف {{ $loop->iteration }}{{ $selected->has($row['party_id'] ?? null) ? '، '.$selected[$row['party_id']] : ($account?->party_required ? '، الزامی' : '') }}"
                                    @error('rows.'.$index.'.party_id') aria-invalid="true" aria-describedby="journal-party-error-{{ $index }}" @enderror
                                    @if($account?->party_required && empty($row['party_id'])) data-party-required @endif
                                    @click="openPicker({{ $index }}, 'party', $el)">
                                    <span @class(['jd-placeholder' => empty($row['party_id']) && !$account?->party_required, 'jd-required' => empty($row['party_id']) && $account?->party_required])>{{ $selected->get($row['party_id'] ?? null) ?: ($account?->party_required ? 'انتخاب الزامی' : 'انتخاب شخص') }}</span>
                                    @if($selected->has($row['party_id'] ?? null))
                                        <small><bdi dir="ltr">{{ Report::partyCode($row['party_id']) }}</bdi></small>
                                    @else
                                        <i data-lucide="user-round" aria-hidden="true"></i>
                                    @endif
                                </button>
                                @error('rows.'.$index.'.party_id')<small id="journal-party-error-{{ $index }}" class="acct-field-error">{{ $message }}</small>@enderror
                                @endif
                                @if($rules)
                                    @include('accounting::journal-dimensions')
                                @endif
                            </div>
                            <label class="acct-entry-money">
                                <span class="acct-entry-label">بدهکار</span>
                                <input aria-label="بدهکار ردیف {{ $loop->iteration }}" data-journal-field data-money data-debit wire:model.live.debounce.250ms="rows.{{ $index }}.debit"
                                    type="text" dir="ltr" inputmode="numeric" maxlength="19" placeholder="۰" @keydown.enter="nextCell($event)"
                                    @error('rows.'.$index.'.debit') aria-invalid="true" @enderror>
                                @error('rows.'.$index.'.debit')<small class="acct-field-error">{{ $message }}</small>@enderror
                            </label>
                            <label class="acct-entry-money">
                                <span class="acct-entry-label">بستانکار</span>
                                <input aria-label="بستانکار ردیف {{ $loop->iteration }}" data-journal-field data-money data-credit wire:model.live.debounce.250ms="rows.{{ $index }}.credit"
                                    type="text" dir="ltr" inputmode="numeric" maxlength="19" placeholder="۰" @keydown.enter="nextCell($event)"
                                    @error('rows.'.$index.'.credit') aria-invalid="true" @enderror>
                                @error('rows.'.$index.'.credit')<small class="acct-field-error">{{ $message }}</small>@enderror
                            </label>
                            <label class="acct-entry-note">
                                <span class="acct-entry-label">شرح ردیف</span>
                                <input aria-label="شرح ردیف {{ $loop->iteration }}" data-journal-field wire:model="rows.{{ $index }}.note"
                                    maxlength="200" placeholder="اختیاری" @keydown.enter="nextCell($event)"
                                    @error('rows.'.$index.'.note') aria-invalid="true" @enderror>
                                @error('rows.'.$index.'.note')<small class="acct-field-error">{{ $message }}</small>@enderror
                            </label>
                            <div class="acct-entry-actions" role="group" aria-label="عملیات ردیف {{ $loop->iteration }}">
                                @if(! $invalidAmount && $debitTotal !== $creditTotal && abs($debitTotal - $creditTotal) <= Ledger::MAX_AMOUNT && !filled($row['debit'] ?? '') && !filled($row['credit'] ?? ''))
                                    <button type="button" class="acct-button acct-entry-icon acct-fill" wire:click="balanceRow({{ $index }})" wire:loading.attr="disabled"
                                        title="تکمیل اختلاف در این ردیف" aria-label="تکمیل اختلاف در ردیف {{ $loop->iteration }}"><i data-lucide="scale" aria-hidden="true"></i></button>
                                @endif
                                <button class="acct-button acct-entry-icon" type="button" data-copy wire:click="duplicateRow({{ $index }})"
                                    aria-label="کپی ردیف {{ $loop->iteration }}" title="کپی ردیف (F4)"
                                    wire:loading.attr="disabled" wire:target="duplicateRow,removeRow,addRow"
                                    @disabled(! $account || count($rows) >= Ledger::MAX_ROWS)><i data-lucide="copy" aria-hidden="true"></i></button>
                                @if(count($rows) > 1)
                                    <button class="acct-button acct-remove acct-entry-icon" type="button" data-remove wire:click="removeRow({{ $index }})"
                                        aria-label="حذف ردیف {{ $loop->iteration }}" title="حذف ردیف (F3)"
                                        wire:loading.attr="disabled" wire:target="duplicateRow,removeRow,addRow"><i data-lucide="trash-2" aria-hidden="true"></i></button>
                                @endif
                            </div>
                        </div>
                    @endforeach
                    <div class="jd-grid-foot">
                        <button class="jd-append" type="button" x-ref="add" wire:click="addRow" wire:loading.attr="disabled"
                            wire:target="addRow,insertAfter,duplicateRow,restoreRow" @disabled(count($rows) >= Ledger::MAX_ROWS)>
                            <i data-lucide="plus" aria-hidden="true"></i> افزودن ردیف
                        </button>
                        @if($removedRow)
                            <button type="button" class="jd-undo" wire:click="restoreRow" wire:loading.attr="disabled" @disabled(count($rows) >= Ledger::MAX_ROWS)>
                                <i data-lucide="undo-2" aria-hidden="true"></i> بازیابی ردیف حذف‌شده
                            </button>
                        @else
                            <small>حداکثر {{ Ledger::MAX_ROWS }} ردیف</small>
                        @endif
                    </div>
                </section>
                @if($document)
                    @include('accounting::journal-evidence')
                @endif
            </div>
            <aside class="acct-card acct-summary" aria-label="تراز و ذخیره سند">
                <div class="acct-journal-balance">
                    <div class="acct-balance-title">
                        <h2>تراز سند <small>تومان</small></h2>
                        @if($invalidAmount)
                            <span class="acct-field-error" role="alert">{{ $invalidAmount }}</span>
                        @else
                            <span class="acct-chip" data-state="{{ $debitTotal || $creditTotal ? ($debitTotal === $creditTotal ? 'posted' : 'draft') : 'empty' }}" role="status">
                                {{ $debitTotal || $creditTotal ? ($debitTotal === $creditTotal ? 'تراز' : 'نامتوازن') : 'بدون مبلغ' }}
                            </span>
                            @if($debitTotal !== $creditTotal)
                                @php($blank = collect($rows)->search(fn ($line) => !filled($line['debit'] ?? '') && !filled($line['credit'] ?? '')))
                                @if($blank !== false && abs($debitTotal - $creditTotal) <= Ledger::MAX_AMOUNT)
                                    <button class="acct-fill-action" type="button" wire:click="balanceRow({{ $blank }})" wire:loading.attr="disabled">
                                        تکمیل اختلاف در ردیف {{ $blank + 1 }}
                                    </button>
                                @endif
                            @endif
                        @endif
                    </div>
                    @unless($invalidAmount)
                    <dl>
                        <div><dt>جمع بدهکار</dt><dd class="acct-num"><bdi dir="ltr">{{ Ledger::formatAmount($debitTotal) }}</bdi></dd></div>
                        <div><dt>جمع بستانکار</dt><dd class="acct-num"><bdi dir="ltr">{{ Ledger::formatAmount($creditTotal) }}</bdi></dd></div>
                        <div class="acct-difference"><dt>{{ $debitTotal === $creditTotal ? 'اختلاف' : ($debitTotal > $creditTotal ? 'کسری بستانکار' : 'کسری بدهکار') }}</dt><dd class="acct-num"><bdi dir="ltr">{{ Ledger::formatAmount(abs($debitTotal - $creditTotal)) }}</bdi></dd></div>
                    </dl>
                    @endunless
                </div>
                <div class="acct-summary-actions">
                    <button class="acct-button {{ $document && auth()->user()->can('accounting-posting.manage') ? 'acct-primary' : '' }}" type="button"
                        x-ref="reviewButton" aria-keyshortcuts="Control+Enter" title="مرور سند (Ctrl + Enter)" @click="opener = $el; $wire.review()" aria-haspopup="dialog" wire:loading.attr="disabled">
                        <i data-lucide="list-checks" aria-hidden="true"></i>
                        {{ $document && auth()->user()->can('accounting-posting.manage') ? 'بررسی و ثبت قطعی' : 'بررسی سند' }}
                    </button>
                    <button class="acct-button {{ $document && auth()->user()->can('accounting-posting.manage') ? '' : 'acct-primary' }}" type="submit" x-ref="save" aria-keyshortcuts="Control+S F2" title="ذخیرهٔ پیش‌نویس (Ctrl + S)"
                        wire:loading.attr="disabled" wire:target="save,post,discard,journalEvidence,uploadEvidence,removeEvidence">
                        <i data-lucide="save" aria-hidden="true"></i> ذخیرهٔ پیش‌نویس <kbd dir="ltr">F2</kbd>
                    </button>
                    @if($document)
                        <button class="acct-button acct-remove" type="button" wire:click="discard"
                            wire:loading.attr="disabled" wire:target="save,post,discard,journalEvidence,uploadEvidence,removeEvidence"
                            wire:confirm="این پیش‌نویس حذف شود؟">حذف پیش‌نویس</button>
                    @endif
                </div>
            </aside>
        </form>
        @include('accounting::journal-shortcuts')
        @include('accounting::journal-picker')
        @include('accounting::journal-review')
    @else
        <section class="acct-card">
            <div class="acct-card-head">
                <div><h2>{{ $journalDescription }}</h2><p><bdi dir="ltr">{{ $journalDate }}</bdi></p></div>
                <span class="acct-chip" data-state="{{ $immutable ? 'posted' : 'draft' }}">{{ $immutable ? 'قطعی' : 'پیش‌نویس' }}</span>
            </div>
            @if(filled($document->reference))
                <div class="acct-journal-facts"><span>مرجع مدرک</span> <strong><bdi>{{ $document->reference }}</bdi></strong></div>
            @endif
            <div class="acct-table-wrap" tabindex="0" aria-label="اقلام سند">
                <table class="acct-table acct-document-lines">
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
                                    @elseif(!$line->detail_name && !$line->center_name)
                                        —
                                    @endif
                                    @if($line->detail_name)<span>{{ $line->detail_name }}</span>@endif
                                    @if($line->center_name)<small>مرکز یا پروژه · {{ $line->center_name }}</small>@endif
                                    @if($line->note)<small>{{ $line->note }}</small>@endif
                                </td>
                                <td class="acct-num" data-label="بدهکار"><bdi dir="ltr">{{ $line->debit ? Ledger::formatAmount($line->debit) : '—' }}</bdi></td>
                                <td class="acct-num" data-label="بستانکار"><bdi dir="ltr">{{ $line->credit ? Ledger::formatAmount($line->credit) : '—' }}</bdi></td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot><tr><th scope="row" colspan="2">جمع سند · تومان</th><td class="acct-num" data-label="بدهکار">{{ Ledger::formatAmount($debitTotal) }}</td><td class="acct-num" data-label="بستانکار">{{ Ledger::formatAmount($creditTotal) }}</td></tr></tfoot>
                </table>
            </div>
        </section>
        @if($document->evidence_path)
            @include('accounting::journal-evidence')
        @endif
        @if($reversed || $document->reverses_id)
            <a class="acct-button" href="{{ route('panel.accounting.journal', ['journalId' => $reversed ?: $document->reverses_id, 'archive' => $archiveQuery]) }}">{{ $reversed ? 'مشاهدهٔ سند معکوس' : 'مشاهدهٔ سند اصلی' }}</a>
        @elseif($immutable && !in_array($document->treasury_kind,['purchase','cost','sale_return','buy_return'],true) && !$document->sale_id && !$document->fiscal_kind && auth()->user()->can('accounting-posting.manage') && (!$document->treasury_kind || (auth()->user()->can('accounting.manage') && match($document->treasury_kind) {
            'cheque' => auth()->user()->can('accounting-cheques.view') && auth()->user()->can('accounting-cheques.manage'),
            'expense','petty' => auth()->user()->can('accounting-expenses.view') && auth()->user()->can('accounting-expenses.manage'),
            default => auth()->user()->can('accounting-treasury.view') && auth()->user()->can('accounting-treasury.manage')
        })))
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
