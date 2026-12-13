<div class="wd-workspace vp-parties vp-profile" x-data @party-archive-complete.window="$refs.archive?.close()">
    @php
        $date = fn ($value) => $value ? \Morilog\Jalali\Jalalian::fromCarbon(\Illuminate\Support\Carbon::parse($value,'UTC')->setTimezone('Asia/Tehran'))->format('Y/m/d') : '—';
        $partyPhone = $party->profile_phone ?: ($party->customer_phone ?: $party->supplier_phone);
        $kind = $party->kind ?? 'person';
    @endphp
    <a class="vp-back" href="{{ route('panel.parties', ['restore'=>1]) }}"><i data-lucide="arrow-right" aria-hidden="true"></i> بازگشت به اشخاص و طرف‌حساب‌ها</a>
    <header class="vp-card vp-profile-head">
        <div class="vp-title">
            @if($avatar)<img class="vp-avatar" src="{{ route('panel.parties.avatar',$party->id) }}" alt="">@else<span class="vp-icon teal"><i data-lucide="{{ $kind === 'business' ? 'building-2' : 'user-round' }}" aria-hidden="true"></i></span>@endif
            <div><h1>{{ $party->name }}</h1><p><bdi>{{ $party->code }}</bdi> @if($party->kind) · {{ $kind === 'business' ? 'حقوقی' : 'حقیقی' }}@endif
                <span class="vp-badge {{ $party->archived_at ? 'amber' : 'teal' }}">{{ $party->archived_at ? 'بایگانی‌شده' : 'فعال' }}</span></p>
                <div class="vp-badges">@if($party->customer_id)<span class="vp-badge blue">مشتری</span>@endif @if($party->supplier_id)<span class="vp-badge green">تأمین‌کننده</span>@endif</div>
            </div>
        </div>
        <div class="vp-actions">
            @if($canFollowUp)<a class="vp-btn vp-primary" href="{{ route('panel.customers.show', ['customerId'=>$party->customer_id,'followup'=>1]) }}"><i data-lucide="calendar-plus" aria-hidden="true"></i> ثبت پیگیری</a>@endif
            @if($canSell)<a class="vp-btn" href="{{ route('panel.sales.create', ['customer'=>$party->customer_id]) }}"><i data-lucide="receipt-text" aria-hidden="true"></i> صدور فاکتور</a>@endif
            @if($canPurchase)<a class="vp-btn" href="{{ route('panel.inventory.documents.create', ['kind'=>'purchase','supplier'=>$party->supplier_id]) }}"><i data-lucide="truck" aria-hidden="true"></i> ثبت خرید</a>@endif
            @if($canEdit)<a class="vp-btn" href="{{ route('panel.parties.edit',$party->id) }}"><i data-lucide="pencil" aria-hidden="true"></i> ویرایش</a>@endif
            @if($canTransfer)<a class="vp-btn" href="{{ route('panel.customers.transfers') }}"><i data-lucide="arrow-left-right" aria-hidden="true"></i> انتقال مسئول</a>@endif
        </div>
    </header>
    @if($notice || session('party_status'))<p class="vp-info" role="status">{{ $notice ?: session('party_status') }}</p>@endif
    <nav class="vp-card vp-profile-tabs" aria-label="بخش‌های پرونده">
        @foreach($tabs as $section => [$label,$icon])
            <button type="button" wire:click="$set('tab','{{ $section }}')" @if($section === $current) aria-current="page" @endif>
                <i data-lucide="{{ $icon }}" aria-hidden="true"></i> {{ $label }}
            </button>
        @endforeach
    </nav>

    @if($current === 'overview')
        <div class="vp-profile-grid">
            <section class="vp-card vp-form-card">
                <header class="vp-section-head"><div class="vp-title"><span class="vp-icon blue"><i data-lucide="user-round" aria-hidden="true"></i></span><h2>اطلاعات پایه</h2></div></header>
                <dl class="vp-values">
                    <div><dt>تماس اصلی</dt><dd><bdi>{{ $partyPhone ?: 'ثبت نشده' }}</bdi></dd></div>
                    <div><dt>استان / شهر</dt><dd>{{ implode(' / ', array_filter([$party->province, $party->city])) ?: 'ثبت نشده' }}</dd></div>
                    @if($party->customer_id)<div><dt>مسئول فروش</dt><dd>{{ $party->seller_name ?: 'تعیین نشده' }}</dd></div>@endif
                    @if(filled($profile?->identity['trade_name'] ?? null))<div><dt>نام تجاری</dt><dd>{{ $profile->identity['trade_name'] }}</dd></div>@endif
                </dl>
                @if($party->customer_id)<a class="vp-link" href="{{ route('panel.customers.show',$party->customer_id) }}">سوابق مشتری <i data-lucide="arrow-left" aria-hidden="true"></i></a>@endif
            </section>
            <div class="vp-profile-stack">
                @if($summary || $salesWarning)
                    <section class="vp-card vp-summary"><span class="vp-icon blue"><i data-lucide="receipt-text" aria-hidden="true"></i></span>
                        <div><h2>فروش ثبت‌شده</h2>@if($summary)<strong>{{ number_format($summary['gross']) }} تومان</strong><small>{{ $summary['sale_count'] }} فاکتور · پیش از کسر مرجوعی</small>@else<p>{{ $salesWarning }}</p>@endif</div>
                    </section>
                @endif
                @if($purchaseCount !== null)
                    <section class="vp-card vp-summary"><span class="vp-icon green"><i data-lucide="truck" aria-hidden="true"></i></span>
                        <div><h2>رسیدهای خرید ثبت‌شده</h2><strong>{{ $purchaseCount }} رسید</strong></div>
                    </section>
                @endif
                @if(isset($tabs['followups']))
                    <section class="vp-card vp-summary"><span class="vp-icon amber"><i data-lucide="calendar-days" aria-hidden="true"></i></span>
                        <div><h2>پیگیری بعدی</h2><strong>{{ $nextAction?->title ?: 'پیگیری بازی وجود ندارد' }}</strong>@if($nextAction)<small>{{ $date($nextAction->due_at) }}</small>@endif</div>
                    </section>
                @endif
            </div>
        </div>
        <div class="vp-actions vp-profile-footer">
            @if($canAddRole && !($party->customer_id && $party->supplier_id) && !$party->archived_at)
                @if($party->customer_id)<button class="vp-btn" wire:click="addSupplier" wire:loading.attr="disabled" wire:confirm="نقش تأمین‌کننده به همین کد شخص اضافه شود؟" type="button">افزودن نقش تأمین‌کننده</button>
                @else<a class="vp-btn" href="{{ route('panel.parties.add-customer',$party->id) }}">افزودن نقش مشتری</a>@endif
            @endif
            @if($canArchive)<button class="vp-btn {{ $party->archived_at ? '' : 'vp-error' }}" type="button" @click="$refs.archive.showModal()">{{ $party->archived_at ? 'بازگرداندن پرونده' : 'بایگانی پرونده' }}</button>@endif
        </div>
        @if($canArchive)
            <dialog x-ref="archive" class="vp-dialog" wire:ignore.self aria-labelledby="archive-party-title" @click.self="$el.close()">
                <header><h2 id="archive-party-title">{{ $party->archived_at ? 'بازگرداندن پرونده' : 'بایگانی پرونده' }}</h2><button class="vp-btn vp-icon-btn" @click="$refs.archive.close()" type="button" aria-label="بستن">×</button></header>
                <form wire:submit="{{ $party->archived_at ? 'restore' : 'archive' }}">
                    <div class="vp-dialog-body"><label class="vp-field"><span>علت تغییر وضعیت</span><textarea rows="3" maxlength="300" required wire:model="archiveReason"></textarea>@error('reason')<small class="vp-error" role="alert">{{ $message }}</small>@enderror</label><p>سوابق خرید، فروش و ارتباطات محفوظ می‌مانند.</p></div>
                    <footer><button class="vp-btn vp-primary" wire:loading.attr="disabled">تأیید</button><button type="button" class="vp-btn" @click="$refs.archive.close()">انصراف</button></footer>
                </form>
            </dialog>
        @endif
    @elseif($current === 'details')
        <div class="vp-profile-grid">
            <div class="vp-profile-stack">
                <section class="vp-card vp-form-card"><header class="vp-section-head"><div class="vp-title"><span class="vp-icon blue"><i data-lucide="user-round" aria-hidden="true"></i></span><h2>هویت و مشخصات اصلی</h2></div></header>
                    <dl class="vp-values"><div><dt>نام شخص</dt><dd>{{ $party->name }}</dd></div><div><dt>کد شخص</dt><dd><bdi>{{ $party->code }}</bdi></dd></div></dl>
                    @if($profile?->identity) @include('core::livewire.party-values',['schema'=>'identity','values'=>$profile->identity]) @endif
                </section>
                @foreach(['contacts'=>['راه‌های ارتباطی','phone','teal'],'addresses'=>['نشانی‌ها و موقعیت مکانی','map-pin','violet'],'related'=>['افراد مرتبط','users-round','green']] as $group=>[$title,$icon,$color])
                    <section class="vp-card vp-form-card"><header class="vp-section-head"><div class="vp-title"><span class="vp-icon {{ $color }}"><i data-lucide="{{ $icon }}" aria-hidden="true"></i></span><h2>{{ $title }}</h2></div></header>
                        @if($group === 'contacts' && $partyPhone)<p>تماس اصلی <bdi>{{ $partyPhone }}</bdi></p>@endif
                        @if($group === 'addresses' && empty($profile?->addresses) && $legacyCustomer?->address)<p>{{ $legacyCustomer->address }}</p>
                        @else
                            @forelse($profile?->{$group} ?? [] as $row)
                                <div class="vp-detail-row">@include('core::livewire.party-values',['schema'=>$group,'values'=>$row])</div>
                            @empty
                                @unless($group==='contacts' && $partyPhone)<p class="vp-muted">اطلاعاتی ثبت نشده است.</p>@endunless
                            @endforelse
                        @endif
                    </section>
                @endforeach
            </div>
            <div class="vp-profile-stack">
                @foreach(['customer'=>[$party->customer_id,'اطلاعات تجاری مشتری','shopping-bag','blue'],
                    'supplier'=>[$party->supplier_id,'اطلاعات تجاری تأمین‌کننده','truck','green'],
                    'official'=>[filled($profile?->official),'مشخصات رسمی و مالیاتی','shield-check','rose']] as $group=>[$visible,$title,$icon,$color])
                    @if($visible)
                        <section class="vp-card vp-form-card"><header class="vp-section-head"><div class="vp-title"><span class="vp-icon {{ $color }}"><i data-lucide="{{ $icon }}" aria-hidden="true"></i></span><h2>{{ $title }}</h2></div></header>
                            @include('core::livewire.party-values',['schema'=>$group,'values'=>$profile?->{$group} ?? []])
                        </section>
                    @endif
                @endforeach
            </div>
        </div>
    @elseif($current === 'bank')
        <section class="vp-card vp-form-card"><header class="vp-section-head"><h2>حساب‌های بانکی</h2></header>
            @forelse($profile?->bank ?? [] as $row)
                <div class="vp-detail-row">@include('core::livewire.party-values',['schema'=>'bank','values'=>$row])</div>
            @empty<p class="vp-muted">حساب بانکی ثبت نشده است.</p>@endforelse
            <p class="vp-info">مانده حساب و گردش مالی به ماژول مالی متصل نیست.</p>
        </section>
    @else
        <section class="vp-card vp-form-card">
            <header class="vp-section-head"><div class="vp-title"><span class="vp-icon teal"><i data-lucide="{{ $tabs[$current][1] }}" aria-hidden="true"></i></span><h2>{{ $tabs[$current][0] }}</h2></div>
                @if($current === 'purchases')<a class="vp-btn" href="{{ route('panel.inventory.purchases',['supplier'=>$party->supplier_id]) }}">آرشیو خرید</a>@endif
                @if($current === 'sales' || $current === 'followups')<a class="vp-btn" href="{{ route('panel.customers.show',$party->customer_id) }}">سوابق مشتری</a>@endif
            </header>
            @if($current === 'documents' && filled($profile?->notes))
                @include('core::livewire.party-values',['schema'=>'notes','values'=>$profile->notes])
            @endif
            <div class="vp-records">
                @forelse($records as $record)
                    <div>
                        @switch($current)
                            @case('sales')
                                <a class="vp-person-link" href="{{ route('panel.sales.show',$record->id) }}">فاکتور <bdi>{{ $record->invoice_number }}</bdi></a><span>{{ number_format($record->total_toman) }} تومان</span>
                                @break
                            @case('purchases')
                                <a class="vp-person-link" href="{{ route('panel.inventory.documents.show',[$record->source,$record->id]) }}">رسید خرید <bdi>{{ $record->source === 'new' ? 'WH-'.str_pad((string)$record->id,6,'0',STR_PAD_LEFT) : 'SD-'.$record->id }}</bdi></a><span>{{ $record->status === 'final' ? 'ثبت نهایی' : 'پیش‌نویس' }}</span>
                                @break
                            @case('followups')
                                <strong>{{ $record->title }}</strong><span>{{ $record->status === 'done' ? 'انجام‌شده' : 'باز' }} · {{ $date($record->due_at) }}</span>
                                @break
                            @case('documents')
                                <a class="vp-person-link" href="{{ route('panel.parties.files.download',[$party->id,$record->id]) }}">{{ $record->name }}</a><span>{{ $record->actor ?: 'کاربر' }}</span>
                                @if($canArchiveFile)<button class="vp-btn" type="button" wire:click="archiveFile({{ $record->id }})" wire:confirm="این مدرک بایگانی شود؟">بایگانی مدرک</button>@endif
                                @break
                            @case('history')
                                <strong>{{ ['created'=>'ایجاد پرونده','role_added'=>'افزودن نقش','updated'=>'ویرایش پرونده','archived'=>'بایگانی پرونده','restored'=>'بازگرداندن پرونده','file_downloaded'=>'دریافت مدرک','file_archived'=>'بایگانی مدرک'][$record->event] ?? 'تغییر پرونده' }}</strong>
                                <span>{{ $record->actor ?: 'کاربر' }} @if(in_array($record->event,['archived','restored']) && $record->reason) · {{ $record->reason }} @endif</span>
                                @break
                        @endswitch
                        @unless($current === 'followups')<small>{{ $date($record->created_at) }}</small>@endunless
                    </div>
                @empty <p class="vp-empty">رکوردی در این بخش ثبت نشده است.</p> @endforelse
            </div>
            {{ $records->links() }}
        </section>
    @endif
</div>
