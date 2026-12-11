<section class="panel invoice-panel" aria-label="آخرین فاکتورها">
    <div class="panel-head">
        <div>
            <h2 class="panel-title"><i data-lucide="receipt-text"></i> آخرین فاکتورها</h2>
            <span class="panel-subtitle">سه فاکتور ثبت‌شده اخیر مجموعه</span>
        </div>
        <a class="text-link" href="{{ route('panel.sales') }}">مشاهده همه <i data-lucide="arrow-left"></i></a>
    </div>
    @if(count($data['invoices']))
        <div class="invoice-table-wrap">
            <table>
                <thead><tr><th scope="col">شماره فاکتور</th><th scope="col">مشتری</th><th scope="col">تاریخ</th><th scope="col">مبلغ (تومان)</th><th scope="col">کانال</th></tr></thead>
                <tbody>
                    @foreach($data['invoices'] as $invoice)
                        <tr>
                            <td><strong>{{ $invoice['number'] }}</strong></td>
                            <td><div class="customer-cell"><span class="customer-avatar">{{ mb_substr($invoice['customer'], 0, 1) }}</span>{{ $invoice['customer'] }}</div></td>
                            <td>{{ $invoice['date'] }}</td>
                            <td class="num"><strong>{{ number_format($invoice['amount']) }}</strong></td>
                            <td><span class="invoice-channel">{{ $invoice['channel'] }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <div class="v4-empty">هنوز فاکتوری ثبت نشده است. برای شروع از بخش فروش استفاده کنید.</div>
    @endif
</section>
