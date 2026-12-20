<x-layouts.panel title="صورت‌های مالی">
    @push('head')
        @vite(['Modules/Accounting/resources/css/statements.css','Modules/Accounting/resources/js/statements.js'])
    @endpush
    <div id="statements" class="fs-desk" data-endpoint="{{ route('panel.accounting.statements', [], false) }}"
         data-journal="{{ route('panel.accounting.journal', ['journalId'=>'_id_'], false) }}">
        <p class="fs-status" role="status" hidden></p>
        <div id="fs-body" tabindex="-1">
            @include('accounting::statements.content')
        </div>
        <dialog id="fs-detail" aria-labelledby="fs-title">
            <section class="fs-dialog">
                <header class="fs-flex">
                    <div><h2 id="fs-title">اسناد مؤثر</h2><p id="fs-context"></p></div>
                    <button class="fs-btn" type="button" data-close aria-label="بستن"><i data-lucide="x"></i></button>
                </header>
                <div class="fs-scroll"></div>
            </section>
        </dialog>
        <noscript>برای پیگیری ریز سندها و ثبت بازبینی، جاوااسکریپت مرورگر را فعال کنید.</noscript>
    </div>
</x-layouts.panel>
