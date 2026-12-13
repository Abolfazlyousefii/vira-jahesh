<dl class="{{ $amountClass ?? 'wd-purchase-totals' }}">
    <div><dt>جمع اقلام</dt><dd>{{ $amounts['subtotal_toman'] === null ? '—' : number_format($amounts['subtotal_toman']).' تومان' }}</dd></div>
    <div><dt>تخفیف کل</dt><dd>{{ $amounts['discount_toman'] === null ? '—' : number_format($amounts['discount_toman']).' تومان' }}</dd></div>
    <div><dt>کرایه حمل</dt><dd>{{ $amounts['shipping_toman'] === null ? '—' : number_format($amounts['shipping_toman']).' تومان' }}</dd></div>
    <div><dt>مالیات</dt><dd>{{ $amounts['tax_toman'] === null ? '—' : number_format($amounts['tax_toman']).' تومان' }}</dd></div>
    <div><dt>مبلغ نهایی خرید</dt><dd><strong>{{ $amounts['total_toman'] === null ? '—' : number_format($amounts['total_toman']).' تومان' }}</strong></dd></div>
</dl>
