@use('Modules\Accounting\Actions\ChequeBook')
<div class="tr-editor" wire:key="cq-op-{{ $mode }}-{{ $op }}">
    @if($mode==='action')
        <section class="tr-card">
            <div class="tr-section"><h2>{{ $ch->bank }} · شماره <bdi>{{ $ch->serial }}</bdi></h2><small>{{ $ch->issuer }}</small></div>
            <div class="tr-fields">
                <label>تاریخ عملیات<input dir="ltr" wire:model="action.date" maxlength="10" placeholder="۱۴۰۵/۰۱/۰۱"></label>
                @if(ChequeBook::needsBank($ch,$op))@include('accounting::cheques-bank')@endif
                @if($op==='endorse')@include('accounting::cheques-person',['label'=>'گیرندهٔ چک'])@endif
                @if($op!=='cancel')
                    <label>مرجع مدرک<input x-ref="reference" wire:model="action.reference" maxlength="100" placeholder="شماره رسید یا پیگیری"></label>
                @endif
                <label>{{ in_array($op,['cancel','return','bounce','withdraw','reclaim'])?'علت عملیات':'شرح (اختیاری)' }}<input wire:model="action.note" maxlength="400" placeholder="شرح رویداد"></label>
                @if($op==='approve' && $ch->format==='sayad')
                    <label class="cq-verify"><input type="checkbox" wire:model="action.verified">ثبت و تأیید این چک در سامانهٔ صیاد را بررسی کرده‌ام.</label>
                @endif
            </div>
        </section>
    @else
        <section class="tr-card">
            <div class="tr-section"><h2>{{ $operation($op) }} · {{ $ch->serial }}</h2><bdi dir="ltr">{{ $preview['date'] }}</bdi></div>
            <div class="tr-description">
                <strong>{{ ChequeBook::STATES[$preview['state']] }} · {{ $preview['holder'] }}</strong>
                @if(filled($preview['reference']))<small>مرجع · {{ $preview['reference'] }}</small>@endif
                @if(filled($preview['note']))<p>{{ $preview['note'] }}</p>@endif
            </div>
            @if($preview['lines'])
                <div class="tr-section"><h2>پیش‌نمایش سند حسابداری</h2><span class="tr-tag tr-posted">تراز · تومان</span></div>
                @if(filled($preview['ruleCaption'] ?? null))<div class="tr-sum">شرح سند · {{ $preview['ruleCaption'] }}</div>@endif
                <table class="tr-table tr-preview">
                    <thead><tr><th>معین و تفصیلی</th><th>بدهکار</th><th>بستانکار</th></tr></thead>
                    <tbody>
                    @foreach($preview['lines'] as $line)
                        <tr><td>{{ $line['name'] }}<small>{{ $line['party_name']??$line['detail_name']??'' }}</small></td>
                            <td>{{ $line['debit']?$money($line['debit']):'—' }}</td><td>{{ $line['credit']?$money($line['credit']):'—' }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
            @else
                <div class="tr-description">فقط وضعیت چک تغییر می‌کند. سند حسابداری صادر نمی‌شود.</div>
            @endif
        </section>
    @endif
    <aside class="tr-card tr-summary">
        <div class="tr-section"><h2>نتیجهٔ عملیات</h2></div>
        <div class="tr-stack">
            <p class="tr-help">{{ $ch->purpose==='guarantee'?'چک تضمینی اثری بر ماندهٔ حساب‌ها ندارد.':match($op){
                'approve'=>'مبلغ از حساب تجاری شخص به حساب اسناد منتقل می‌شود. ماندهٔ بانک تغییری نمی‌کند.',
                'deposit'=>'تا تأیید وصول، مبلغ در اسناد در جریان وصول می‌ماند.',
                'clear'=>$ch->state==='endorsed'?'وصول نزد گیرنده فقط وضعیت را تغییر می‌دهد.':'فقط با مدرک قطعی بانک تأیید کنید. این ثبت روی ماندهٔ بانکی دفتر اثر دارد.',
                'bounce'=>'مبلغ به حساب تجاری شخص بازمی‌گردد. برگشت چک خرج‌شده، ماندهٔ گیرنده را هم تغییر می‌دهد.',
                'endorse'=>'از مبلغ پرداختنی به گیرنده و اسناد دریافتنی کاسته می‌شود. انتقال رسمی را جداگانه انجام دهید.',
                'cancel'=>'سابقهٔ ثبت باقی می‌ماند و شناسه برای ثبت مجدد آزاد می‌شود.',
                default=>'پیش از تأیید، وضعیت جدید و اثر مالی را بررسی کنید.'
            } }}</p>
            @if($mode==='action')
                <button class="tr-btn tr-primary" wire:click="review" wire:loading.attr="disabled">بررسی عملیات<i data-lucide="arrow-left"></i></button>
            @else
                <button class="tr-btn tr-primary" wire:click="confirm" wire:loading.attr="disabled"><i data-lucide="check"></i>{{ $preview['lines']?'تأیید و ثبت سند':'تأیید و ثبت رویداد' }}</button>
                <button class="tr-btn" wire:click="edit">ویرایش اطلاعات</button>
            @endif
        </div>
    </aside>
</div>
