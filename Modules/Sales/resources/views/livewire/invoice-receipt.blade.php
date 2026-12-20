    @if($selectedSale)
        <section class="s-panel vi-receipt"><div class="s-panelhead"><h2>اطلاعات فاکتور {{ $selectedSale->invoice_number }}</h2><div class="s-controls">
@if($isInvoiceDetail ?? false)
    <a class="s-btn" href="{{ route('panel.sales.print', $selectedSale->id) }}" target="_blank" rel="noopener"><i data-lucide="printer"></i> چاپ فاکتور</a>
@else
    <a class="s-btn" href="{{ route('panel.sales.print', $selectedSale->id) }}" target="_blank" rel="noopener">چاپ فاکتور</a><button type="button" class="s-btn" wire:click="closeReceipt">بستن</button>
@endif
</div></div>            <div id="vira-receipt">
                <h2>{{ \Modules\Core\Models\BusinessSetting::find(1)?->name ?: 'مجموعهٔ من' }}</h2>
                <div class="v-receipt-meta"><span>فاکتور {{ $selectedSale->invoice_number }} · {{ $selectedSale->customer_name }}</span><span>{{ \Morilog\Jalali\Jalalian::fromCarbon($selectedSale->created_at->timezone('Asia/Tehran'))->format('Y/m/d H:i') }}</span><span>روش پرداخت {{ $selectedSale->payment_label }}</span></div>
                @include('sales::partials.invoice-attribution', ['sale' => $selectedSale])
                @if($selectedSale->invoice_note)<p class="v-help">توضیحات: {{ $selectedSale->invoice_note }}</p>@endif
                @if($selectedSale->visit_location)<p class="v-help">محل مراجعه: {{ $selectedSale->visit_location['name'] ?? '' }} · {{ $selectedSale->visit_location['address'] ?? '' }} <bdi>{{ $selectedSale->visit_location['latitude'] ?? '' }}, {{ $selectedSale->visit_location['longitude'] ?? '' }}</bdi></p>@endif

                <div class="v-table-wrap"><table class="v-table"><thead><tr><th scope="col">کالا</th><th scope="col">تعداد</th><th scope="col">فی — تومان</th><th scope="col">جمع — تومان</th></tr></thead><tbody>@foreach($selectedSale->items as $line)<tr><td>{{ $line->name }}</td><td>{{ $line->quantity }}</td><td>{{ number_format($line->unit_price_toman) }}</td><td>{{ number_format($line->unit_price_toman * $line->quantity) }}</td></tr>@endforeach</tbody></table></div>
                <div class="v-cart-total"><span>مبلغ کل فاکتور</span><strong>{{ number_format($selectedSale->total_toman) }} تومان</strong></div>
                <p class="v-help">دریافت اولیه: {{ number_format($selectedSale->received_toman) }} تومان · ماندهٔ پرداخت هنگام صدور: {{ number_format($selectedSale->balance_toman) }} تومان</p>
                @php($refundTotal = $selectedSale->items->flatMap->returns->sum('refund_toman'))
                @if($refundTotal > 0)<p class="v-help">{{ $selectedSale->payment_method === 'terms' ? 'کاهش بدهی بابت مرجوعی' : 'بازپرداخت‌های ثبت‌شده' }}: {{ number_format($refundTotal) }} تومان · مبلغ پس از مرجوعی: {{ number_format($selectedSale->total_toman - $refundTotal) }} تومان</p>@endif
            </div>
            <div class="v-cart-lines">
                @foreach($selectedSale->items as $line)
                    <div><div class="s-panelhead"><div><strong>{{ $line->name }}</strong><span class="v-subtext">قابل مرجوع: {{ $line->quantity - $line->returned_quantity }} عدد · مرجوع‌شده: {{ $line->returned_quantity }} عدد</span></div>
                        @can('sales.manage')@if($line->returned_quantity < $line->quantity)<button type="button" class="s-btn" wire:click="beginReturn({{ $line->id }})" aria-label="مرجوع کردن {{ $line->name }}">مرجوع کردن</button>@endif@endcan</div>
                        @foreach($line->returns as $return)<p class="v-help">مرجوعی #{{ $return->id }} · {{ $return->quantity }} عدد · {{ number_format($return->refund_toman) }} تومان · {{ match($return->refund_method) { 'debt'=>'کاهش بدهی مشتری', 'cash'=>'نقدی', default=>'کارت — ثبت دستی' } }} · {{ $return->reason }} · {{ $return->user->name }} · {{ \Morilog\Jalali\Jalalian::fromCarbon($return->created_at->timezone('Asia/Tehran'))->format('Y/m/d H:i') }}</p>@endforeach
                    </div>
                @endforeach
            </div>
            @if($returnItemId && !$returnCompleted && auth()->user()->can('sales.manage'))
                @php($returnLine = $selectedSale->items->firstWhere('id', $returnItemId))
                @if($returnLine)
                    <form wire:submit="saveReturn" class="v-form-panel">
                        <h3>مرجوعی {{ $returnLine->name }}</h3><p class="v-help">فقط کالای سالم و قابل فروش؛ بازگشت به انبار همین فاکتور. بهای بازپرداخت هر عدد {{ number_format($returnLine->unit_price_toman) }} تومان است. برای ثبت قلم بعدی، دوباره «مرجوع کردن» را بزنید.</p>
                        <div class="v-form-grid">
                            <x-workspace.field label="تعداد مرجوعی *" name="returnQuantity"><input wire:model.live.debounce.300ms="returnQuantity" inputmode="numeric" maxlength="7" dir="ltr" required></x-workspace.field>
                            <x-workspace.field label="روش بازپرداخت دستی" name="refundMethod"><select wire:model="refundMethod"><option value="cash">نقدی</option><option value="card">کارت — ثبت دستی</option></select></x-workspace.field>
                        </div>
                        <x-workspace.field label="دلیل مرجوعی *" name="returnReason"><input wire:model="returnReason" maxlength="255" required></x-workspace.field>
                        @php($normalizedReturn = \Modules\Core\Support\WorkspaceAccess::digits($returnQuantity))
                        <p class="v-help">مبلغ بازپرداخت: {{ number_format(ctype_digit($normalizedReturn) && strlen($normalizedReturn) <= 7 ? (int) $normalizedReturn * $returnLine->unit_price_toman : 0) }} تومان</p>
                        <div class="v-checks"><label><input type="checkbox" wire:model="refundConfirmed" required> کالای سالم را دریافت و وجه را به مشتری بازگردانده‌ام.</label></div>
                        <p class="v-help">این فرم انتقال بانکی انجام نمی‌دهد؛ سابقهٔ بازپرداخت انجام‌شده را ثبت می‌کند.</p>
                        <button class="s-btn s-mainbtn" wire:loading.attr="disabled" wire:target="saveReturn">ثبت قطعی مرجوعی و بازپرداخت</button>
                    </form>
                @endif
            @endif
        </section>
    @endif
