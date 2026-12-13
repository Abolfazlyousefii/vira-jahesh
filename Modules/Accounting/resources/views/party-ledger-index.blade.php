@use('Modules\Accounting\Actions\PartyLedgerReport', 'Report')
<div class="pal-register-tools">
    <div class="pal-segments" role="group" aria-label="نوع طرف‌حساب">
        @foreach(Report::FILTER_ROLES as $value => $label)
            <button type="button" wire:key="pal-role-{{ $value }}" wire:click="chooseRole('{{ $value }}')" aria-pressed="{{ $roleFilter === $value ? 'true' : 'false' }}">{{ $label }}</button>
        @endforeach
    </div>
    <div class="pal-tool-group">
        <label class="pal-search"><i data-lucide="search" aria-hidden="true"></i><span class="sr-only">جست‌وجوی شخص</span><input type="search" wire:model.live.debounce.300ms="search" maxlength="100" placeholder="{{ $canSearchPhone ? 'نام، کد یا موبایل…' : 'نام یا کد شخص…' }}" autocomplete="off"></label>
        <select wire:model.live="balanceFilter" aria-label="وضعیت مانده">
            @foreach(Report::BALANCES as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
        </select>
    </div>
</div>
@if($rows->count())
    @php
        $headers = ['name' => 'شخص', 'role' => 'نقش', 'opening' => 'ماندهٔ اول بازه', 'debit' => 'گردش بدهکار', 'credit' => 'گردش بستانکار', 'closing' => 'ماندهٔ پایان', 'action' => 'عملیات'];
    @endphp
    <div class="pal-table-zone">
        <table class="pal-table pal-index-table" aria-label="گردش و ماندهٔ طرف‌حساب‌ها">
            <thead><tr>
                @foreach($headers as $key => $label)
                    <th scope="col" @class(['pal-num' => in_array($key, ['opening', 'debit', 'credit', 'closing'], true)]) @if($sort === $key) aria-sort="{{ $direction === 'desc' ? 'descending' : 'ascending' }}" @endif>
                        @if(isset(Report::SORTS[$key]))<button type="button" wire:click="sortBy('{{ $key }}')" class="pal-sort">{{ $label }}<i data-lucide="{{ $sort === $key ? ($direction === 'desc' ? 'chevron-down' : 'chevron-up') : 'chevrons-up-down' }}" aria-hidden="true"></i></button>
                        @else{{ $label }}@endif
                    </th>
                @endforeach
            </tr></thead>
            <tbody>
                @foreach($rows as $record)
                    @php
                        $recordSide = Report::roleForCode($record->code);
                        $roleLabel = Report::ROLES[$recordSide][1];
                        $detailHref = route('panel.accounting.parties.show', $listParams + ['partyId' => $record->party_id, 'side' => $recordSide, 'returnPage' => $rows->currentPage()]);
                    @endphp
                    <tr wire:key="pal-party-{{ $record->party_id }}-{{ $recordSide }}" id="party-{{ $record->party_id }}-{{ $recordSide }}">
                        <td><div class="pal-person">
                            <span class="pal-avatar" data-tone="{{ $recordSide === 'customer' ? 'blue' : 'teal' }}"><i data-lucide="{{ $record->kind === 'legal' ? 'building-2' : 'user-round' }}" aria-hidden="true"></i></span>
                            <div><a href="{{ $detailHref }}">{{ $record->name }}</a><small><bdi dir="ltr">{{ Report::partyCode($record->party_id) }}</bdi></small></div>
                        </div></td>
                        <td class="pal-role"><span class="pal-tag" data-tone="{{ $recordSide === 'customer' ? 'blue' : 'teal' }}">{{ $roleLabel }}</span></td>
                        <td class="pal-num" data-label="ماندهٔ اول بازه">@include('accounting::party-ledger-balance', ['value' => $record->opening])</td>
                        <td class="pal-num" data-label="گردش بدهکار">{{ $record->debit ? $formatter($record->debit) : '–' }}</td>
                        <td class="pal-num" data-label="گردش بستانکار">{{ $record->credit ? $formatter($record->credit) : '–' }}</td>
                        <td class="pal-num pal-ending" data-label="ماندهٔ پایان">@include('accounting::party-ledger-balance', ['value' => $record->closing])</td>
                        <td class="pal-open-cell"><a class="pal-row-link" href="{{ $detailHref }}" aria-label="ریز گردش {{ $record->name }}، {{ $roleLabel }}">ریز گردش <i data-lucide="chevron-left" aria-hidden="true"></i></a></td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot><tr><th scope="row" colspan="3">جمع گردش بازه</th><td class="pal-num">{{ $formatter($totals->debit) }}</td><td class="pal-num">{{ $formatter($totals->credit) }}</td><td colspan="2"></td></tr></tfoot>
        </table>
    </div>
@else
    <div class="pal-empty">
        <span class="pal-tile-icon" data-tone="blue"><i data-lucide="search" aria-hidden="true"></i></span>
        @if($search !== '' || $roleFilter !== 'all' || $balanceFilter !== 'all')
            <h3>طرف‌حسابی مطابق فیلترها پیدا نشد</h3><button class="pal-button" type="button" wire:click="clearFilters">پاک کردن فیلترها</button>
        @else
            <h3>گردش قطعی برای اشخاص ثبت نشده است</h3><p>سندهای قطعی حساب‌های دریافتنی و پرداختنی تجاری در این فهرست دیده می‌شوند.</p>
        @endif
    </div>
@endif
