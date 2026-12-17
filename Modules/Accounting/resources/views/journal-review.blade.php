@use('Modules\Accounting\Actions\Ledger')
<dialog class="acct-journal-picker acct-review" wire:ignore.self x-ref="review" data-commerce-dialog aria-labelledby="acct-review-title"
    @close="restore()" @click="if ($event.target === $el) $el.close()">
    <div class="acct-card-head">
        <div><h2 id="acct-review-title">مرور سند دستی</h2><p>{{ $yearName }} · <bdi dir="ltr">{{ $journalDate }}</bdi> · تومان</p></div>
        <button type="button" autofocus class="acct-button acct-entry-icon" @click="$refs.review.close()" aria-label="بستن مرور سند"><i data-lucide="x" aria-hidden="true"></i></button>
    </div>
    <div class="acct-review-description"><strong>{{ $journalDescription }}</strong>
        @if(filled($journalReference))<span>مدرک <bdi>{{ $journalReference }}</bdi></span>@endif
    </div>
    <div class="acct-review-rows">
        @foreach($reviewLines as $item)
            @php($reviewAccount = $accounts->get($item['account_id'] ?? null))
            @if($reviewAccount)
                <div>
                    <div><strong><bdi>{{ $reviewAccount->code }}</bdi> · {{ $reviewAccount->name }}</strong>
                        @if($item['party_id'] ?? null)<span>{{ $item['party_name'] }}</span>@endif
                        @if($item['detail_name'] ?? null)<span>{{ $item['detail_name'] }}</span>@endif
                        @if($item['center_name'] ?? null)<small>مرکز یا پروژه · {{ $item['center_name'] }}</small>@endif
                        @if(filled($item['note'] ?? null))<small>{{ $item['note'] }}</small>@endif
                    </div>
                    @foreach(['debit' => 'بدهکار', 'credit' => 'بستانکار'] as $side => $label)
                        @if($item[$side] > 0)<span>{{ $label }} <bdi>{{ Ledger::formatAmount($item[$side]) }}</bdi></span>@endif
                    @endforeach
                </div>
            @endif
        @endforeach
    </div>
    <footer>
        <strong>جمع هر طرف <bdi>{{ Ledger::formatAmount($debitTotal) }}</bdi> تومان</strong>
        @if($document && auth()->user()->can('accounting-posting.manage'))
            <p>با ثبت قطعی، سند شماره می‌گیرد و مانده‌ها تغییر می‌کنند. اصلاح فقط با سند معکوس ممکن است.</p>
        @else
            <p>این مرور در حساب‌ها اثری ندارد. برای ادامه، پیش‌نویس را ذخیره کنید.</p>
        @endif
        <div class="acct-actions">
            <button type="button" class="acct-button" @click="$refs.review.close()">بازگشت به ویرایش</button>
            @if($document && auth()->user()->can('accounting-posting.manage'))
                <button type="button" class="acct-button acct-primary" @click="$refs.review.close(); $wire.post()" wire:loading.attr="disabled">ثبت قطعی سند</button>
            @endif
        </div>
    </footer>
</dialog>
