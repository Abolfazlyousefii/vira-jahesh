@if($posting)
    <section class="sj-panel" aria-label="سند فروش" wire:key="posting-{{ $current->id }}"
             x-data @sale-journal-preview.window="$nextTick(()=>$refs.summary?.focus())">
        <header class="sj-head">
            <h3><i data-lucide="book-open-check" aria-hidden="true"></i> سند فروش</h3>
            @if($posting['can'] && auth()->user()->can('accounting-settings.manage'))
                <a href="{{ route('panel.accounting.rules', ['operation'=>'sale']) }}" target="_blank" rel="noopener">قاعدهٔ فروش <i data-lucide="external-link" aria-hidden="true"></i></a>
            @endif
        </header>
        @if(!$posting['can'])
            <p class="sj-warning">برای تأیید نهایی، مجوز ویرایش و ثبت قطعی سند لازم است. دریافت نقدی یا کارت‌خوان به دسترسی خزانه هم نیاز دارد.</p>
        @else
            @if($posting['card'])
                <label class="sj-terminal">پایانهٔ کارت‌خوان
                    <select wire:model.live="terminal" @disabled(!$posting['terminals'])>
                        <option value="">انتخاب پایانه</option>
                        @foreach($posting['terminals'] as $option)
                            <option value="{{ $option['id'] }}">{{ $option['code'] }} · {{ $option['name'] }}</option>
                        @endforeach
                    </select>
                </label>
                @unless($posting['terminals'])
                    <p class="sj-warning">پایانه‌ای تعریف نشده است. ابتدا یک تفصیلی کارت‌خوان در <a href="{{ route('panel.accounting.treasury') }}" target="_blank" rel="noopener">خزانه‌داری</a> بسازید.</p>
                @endunless
            @endif
            @if($postingPreview)
                <div class="sj-review" tabindex="-1" x-ref="summary" aria-label="پیش‌نمایش سند فروش">
                    <div class="sj-head"><strong>{{ $postingPreview['label'] }}</strong><bdi dir="ltr">{{ $postingPreview['date'] }}</bdi></div>
                    <div class="sj-head"><span>مبلغ فاکتور</span><strong>{{ number_format($postingPreview['amount']) }} تومان</strong></div>
                    <table aria-label="ردیف‌های سند به تومان">
                        <thead><tr><th>حساب معین</th><th>بدهکار</th><th>بستانکار</th></tr></thead>
                        <tbody>
                        @foreach($postingPreview['lines'] as $line)
                            <tr>
                                <td><strong><bdi>{{ $line['code'] }}</bdi> · {{ $line['name'] }}</strong>
                                    @if($line['detail'])<small>{{ $line['detail'] }}</small>@endif
                                    <small>{{ $line['note'] }}</small>
                                </td>
                                @foreach(['debit'=>'بدهکار','credit'=>'بستانکار'] as $side=>$label)
                                    <td @class(['sj-skip'=>!$line[$side]])><span>{{ $label }}</span><bdi dir="ltr">{{ $line[$side]?number_format($line[$side]):'—' }}</bdi></td>
                                @endforeach
                            </tr>
                        @endforeach
                        </tbody>
                        <tfoot><tr><th>جمع سند · تومان</th><td><bdi dir="ltr">{{ number_format($postingPreview['total']) }}</bdi></td><td><bdi dir="ltr">{{ number_format($postingPreview['total']) }}</bdi></td></tr></tfoot>
                    </table>
                    <div class="sj-summary"><span><i data-lucide="check-check" aria-hidden="true"></i> تراز</span>
                        <strong>{{ $postingPreview['due']?'ماندهٔ این فاکتور '.number_format($postingPreview['due']).' تومان':'تسویهٔ کامل این فاکتور' }}</strong>
                    </div>
                    @if(count($postingPreview['lines'])===4)
                        <p>جمع هر ستون شامل فروش و دریافت است. مبلغ فاکتور یک بار تسویه می‌شود و به رسید جداگانه در خزانه نیاز ندارد.</p>
                    @elseif(!$postingPreview['due'])
                        <p>دریافت در همین سند ثبت می‌شود و به رسید جداگانه در خزانه نیاز ندارد.</p>
                    @endif
                </div>
            @else
                <p>پیش از تأیید، حساب‌ها و مبالغ را به تومان بررسی کنید. پیش‌نمایش در دفتر ثبت نمی‌شود.</p>
            @endif
            <button type="button" class="fulfillment-button sj-preview" wire:click="previewPosting" wire:loading.attr="disabled"
                    @disabled($posting['card'] && !$posting['terminals'])>
                <i data-lucide="eye" aria-hidden="true"></i>{{ $postingPreview?'به‌روزرسانی پیش‌نمایش':'پیش‌نمایش سند فروش' }}
            </button>
            <span wire:loading.delay wire:target="previewPosting" role="status">در حال بررسی حساب‌ها…</span>
        @endif
    </section>
@elseif(app(\App\Support\ModuleAccess::class)->available('Accounting'))
    <p class="sj-panel" role="note">هنوز سال مالی تعریف نشده است. با تأیید این فاکتور، سند حسابداری صادر نمی‌شود.</p>
@endif
