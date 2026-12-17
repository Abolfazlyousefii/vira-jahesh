@use('Modules\Accounting\Actions\ChequeBook')
<div class="tr-editor" wire:key="cq-detail-{{ $ch->id }}-{{ $ch->version }}">
    <div class="tr-stack">
        <section class="tr-card">
            <div class="tr-section"><h2>مشخصات چک</h2><span class="tr-tag">{{ $ch->purpose==='guarantee'?'تضمینی':'تجاری' }}</span></div>
            <dl class="cq-info">
                <div><dt>سری / شماره</dt><dd><bdi>{{ $ch->series }}</bdi> / <bdi dir="ltr">{{ $ch->serial }}</bdi></dd></div>
                <div><dt>بانک و شعبه</dt><dd>{{ $ch->bank }} · {{ $ch->branch }}</dd></div>
                <div><dt>صادرکننده</dt><dd>{{ $ch->issuer }}</dd></div>
                <div><dt>تاریخ صدور</dt><dd><bdi dir="ltr">{{ $date($ch->issued) }}</bdi></dd></div>
                <div><dt>طرف‌حساب اولیه</dt><dd>{{ $ch->party_name }}</dd></div>
                <div><dt>محل یا گیرندهٔ فعلی</dt><dd>{{ $events->first()->holder }}</dd></div>
                @if($ch->account_name)<div><dt>حساب بانکی</dt><dd>{{ $ch->account_name }}</dd></div>@endif
                <div><dt>وضعیت صیاد</dt><dd>{{ $ch->format==='classic'?'برگهٔ غیرصیادی':($ch->verified?'تأیید دستی کاربر':'بررسی نشده') }}</dd></div>
                @if($ch->format==='sayad')
                    <div x-data="{ visibleId:'' }">
                        <dt>شناسهٔ صیاد</dt>
                        <dd><bdi dir="ltr" x-text="visibleId || '•••• •••• •••• {{ $ch->sayad_last }}'"></bdi>
                        @if($canWrite)
                            <button type="button" class="tr-link" @click="if(visibleId){visibleId=''} else {visibleId=await $wire.reveal(); setTimeout(()=>visibleId='',15000)}" x-text="visibleId ? 'پنهان کردن' : 'نمایش موقت'" title="مشاهدهٔ شناسه در سوابق دسترسی ثبت می‌شود"></button>
                        @endif
                        </dd>
                    </div>
                @endif
            </dl>
        </section>
        <section class="tr-card">
            <div class="tr-section"><h2>سابقهٔ رسیدگی</h2><small>{{ $events->count() }} رویداد</small></div>
            <ol class="cq-log">
                @foreach($events as $e)
                    <li>
                        <div><strong>{{ $operation($e->operation) }}</strong><small><bdi dir="ltr">{{ $date($e->date) }}</bdi> · {{ $e->name }}</small></div>
                        <p>{{ ChequeBook::STATES[$e->state] }} · {{ $e->holder }}</p>
                        @if(filled($e->reference))<small>مرجع · {{ $e->reference }}</small>@endif
                        @if(filled($e->note))<p>{{ $e->note }}</p>@endif
                        @if($e->journal_id)<a class="tr-link" href="{{ route('panel.accounting.journal',$e->journal_id) }}">سند حسابداری {{ $e->number }}<i data-lucide="arrow-left"></i></a>@endif
                    </li>
                @endforeach
            </ol>
        </section>
    </div>
    <aside class="tr-card tr-summary">
        <div class="tr-section"><h2>عملیات چک</h2><i data-lucide="clipboard-list"></i></div>
        <div class="tr-stack">
            @php($options=array_values(array_filter(ChequeBook::allowed($ch),fn($key)=>$key==='cancel'?$canWrite:$canPost)))
            @forelse($options as $key)
                <button class="tr-btn {{ $loop->first && $key!=='cancel'?'tr-primary':'' }}" type="button" wire:click="begin('{{ $key }}')" wire:loading.attr="disabled">{{ $operation($key) }}</button>
            @empty
                <p class="tr-help">{{ ChequeBook::allowed($ch)?'با دسترسی فعلی فقط می‌توانید این پرونده را ببینید.':'رسیدگی این چک به پایان رسیده است.' }}</p>
            @endforelse
            @if($ch->state==='pending')<p class="tr-help">چک هنوز تأیید نشده است. اگر مشخصات اشتباه است، ثبت را با ذکر علت لغو و چک را دوباره ثبت کنید.</p>@endif
            @if($ch->purpose==='guarantee')<p class="tr-help">این چک برای تضمین است و اثر مالی ندارد.</p>@endif
            @if($ch->format==='sayad')<p class="tr-help">وضعیت صیاد را کاربر وارد می‌کند. ویرا به سامانهٔ بانک متصل نیست.</p>@endif
        </div>
    </aside>
</div>
