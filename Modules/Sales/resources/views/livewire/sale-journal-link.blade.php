@if($saleJournal)
    <a class="sj-link" href="{{ route('panel.accounting.journal',$saleJournal->id) }}">
        <i data-lucide="book-open-check" aria-hidden="true"></i>
        <span>سند فروش <bdi>{{ str_pad((string)$saleJournal->number,5,'0',STR_PAD_LEFT) }}</bdi> · قطعی</span>
        <i data-lucide="arrow-left" aria-hidden="true"></i>
    </a>
@endif
