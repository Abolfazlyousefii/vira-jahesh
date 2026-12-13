<div class="wd-workspace vp-parties vp-directory" x-data="partyDirectory" data-parties-directory>
    <header class="vp-heading">
        <div class="vp-title">
            <span class="vp-icon blue"><i data-lucide="users-round" aria-hidden="true"></i></span>
            <div><h1>اشخاص و طرف‌حساب‌ها</h1><p>اطلاعات پایهٔ مشتریان و تأمین‌کنندگان</p></div>
        </div>
        <div class="vp-actions">
            @if($canCreate)<a class="vp-btn vp-primary" href="{{ route('panel.parties.create') }}" @click="remember()"><i data-lucide="user-plus" aria-hidden="true"></i> افزودن شخص</a>@endif
            <button type="button" class="vp-btn" wire:click="output('print')" wire:loading.attr="disabled"><i data-lucide="printer" aria-hidden="true"></i> چاپ فهرست</button>
            <button type="button" class="vp-btn" wire:click="output('export')" wire:loading.attr="disabled"><i data-lucide="download" aria-hidden="true"></i> CSV</button>
        </div>
    </header>
    @if(session('party_status') || $notice)<p class="vp-info" role="status">{{ session('party_status') ?: $notice }}</p>@endif

    <section class="vp-metrics" aria-label="اشخاص فعال">
        @foreach($cards as $value => [$label, $icon, $color])
            <button type="button" class="vp-card vp-metric {{ $color }}" wire:click="filterRole('{{ $value }}')" aria-pressed="{{ $role === $value && $status === 'active' ? 'true' : 'false' }}">
                <span class="vp-icon {{ $color }}"><i data-lucide="{{ $icon }}" aria-hidden="true"></i></span>
                <span>{{ $label }}<strong>{{ number_format((int) $counts[$value]) }}</strong></span>
            </button>
        @endforeach
    </section>

    <section class="vp-card vp-list" aria-labelledby="party-list-title">
        <div class="vp-list-head">
            <div><h2 id="party-list-title">فهرست اشخاص</h2><small role="status">{{ number_format($total) }} نتیجه</small></div>
            @if($customerAccess)<div class="vp-segment"><span aria-current="page">اشخاص</span><a href="{{ route('panel.customers') }}" @click="remember()">مشتریان من</a></div>@endif
        </div>
        <div class="vp-list-controls" aria-label="جست‌وجو و فیلترها">
            <label class="vp-search"><i data-lucide="search" aria-hidden="true"></i><input type="search" aria-label="جست‌وجوی اشخاص" placeholder="نام، کد، شهر یا شماره تماس…" wire:model.live.debounce.300ms="search" maxlength="120">
                @if($search !== '')<button type="button" class="vp-btn vp-icon-btn" wire:click="$set('search','')" aria-label="پاک کردن جست‌وجو">×</button>@endif
            </label>
            <select wire:model.live="role" aria-label="نقش تجاری">@foreach($roles as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select>
            <button type="button" class="vp-btn" @click="$refs.filters.showModal()"><i data-lucide="sliders-horizontal" aria-hidden="true"></i> فیلترها</button>
            <select wire:model.live="sort" aria-label="مرتب‌سازی"><option value="newest">جدیدترین</option><option value="name">نام</option></select>
        </div>
        @php
            $activeFilters = array_filter([
                $roles[$role] ?? null => $role !== '',
                ($kind === 'person' ? 'حقیقی' : 'حقوقی') => in_array($kind,['person','business']),
                $province => $province !== '', $group => $group !== '', ($sellers[$seller] ?? '') => isset($sellers[$seller]),
                (\Modules\Core\Actions\PartyDirectory::STATUS_LABELS[$status] ?? '') => $status !== 'active',
            ]);
        @endphp
        @if($activeFilters)
            <div class="vp-active-filters">@foreach(array_keys($activeFilters) as $filter)<span class="vp-badge blue">{{ $filter }}</span>@endforeach
                <button type="button" class="vp-link" wire:click="resetFilters">پاک کردن فیلترها</button>
            </div>
        @endif
        <dialog class="vp-dialog" x-ref="filters" wire:ignore.self aria-labelledby="party-filter-title" @click.self="$el.close()">
            <header><h2 id="party-filter-title">فیلترهای اشخاص</h2><button class="vp-btn vp-icon-btn" type="button" @click="$refs.filters.close()" aria-label="بستن فیلترها">×</button></header>
            <div class="vp-cols">
                <label class="vp-field"><span>نوع شخصیت</span><select wire:model.live="kind"><option value="">همه اشخاص</option><option value="person">حقیقی</option><option value="business">حقوقی</option></select></label>
                <label class="vp-field"><span>استان</span><select wire:model.live="province"><option value="">همه استان‌ها</option>@foreach($provinces as $item)<option>{{ $item }}</option>@endforeach</select></label>
                <label class="vp-field"><span>گروه تجاری</span><select wire:model.live="group"><option value="">همه گروه‌ها</option>@foreach($groups as $item)<option>{{ $item }}</option>@endforeach</select></label>
                @if($customerAccess)<label class="vp-field"><span>مسئول فروش</span><select wire:model.live="seller"><option value="">همه مسئولان</option>@foreach($sellers as $id=>$item)<option value="{{ $id }}">{{ $item }}</option>@endforeach</select></label>@endif
                <label class="vp-field"><span>وضعیت</span><select wire:model.live="status">@foreach(\Modules\Core\Actions\PartyDirectory::STATUS_LABELS as $value=>$label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</select></label>
            </div>
            <footer><button type="button" class="vp-btn vp-primary" @click="$refs.filters.close()">نمایش نتایج</button><button type="button" wire:click="resetFilters" class="vp-btn">پاک کردن فیلترها</button></footer>
        </dialog>
        <div class="vp-list-progress" wire:loading.delay aria-live="polite">در حال به‌روزرسانی فهرست…</div>
        @if($parties->isEmpty())
            <div class="vp-empty vp-list-empty"><i data-lucide="contact-round" aria-hidden="true"></i>
                <p>{{ $term !== '' || $activeFilters ? 'با این فیلترها شخصی پیدا نشد.' : 'هنوز پرونده‌ای در فهرست اشخاص در دسترس نیست.' }}</p>
                @if($term !== '' || $activeFilters)<button type="button" class="vp-btn" wire:click="resetFilters">پاک کردن فیلترها</button>@endif
            </div>
        @else
            <div class="vp-select-bar">
                <button type="button" class="vp-link" wire:click="selectAll" aria-pressed="{{ $allResults ? 'true' : 'false' }}">{{ $allResults ? 'لغو انتخاب همه نتایج' : 'انتخاب همه نتایج' }}</button>
                @if($allResults || count($selected))<small role="status">{{ $allResults ? $total : count($selected) }} شخص انتخاب شده</small>@endif
            </div>
            <div class="vp-table-wrap">
                <table class="vp-table">
                    <thead><tr>
                        <th scope="col"><input type="checkbox" aria-label="انتخاب ردیف‌های نمایش داده‌شده"
                            @checked($allResults || $parties->every(fn ($party) => in_array((string)$party->id,$selected,true))) wire:click="selectVisible"></th>
                        <th scope="col">نام و مشخصات شخص</th><th scope="col">نقش تجاری</th><th scope="col">تماس اصلی</th><th scope="col">استان / شهر</th>
                        @if($customerAccess)<th scope="col">مسئول فروش</th>@endif<th scope="col">وضعیت</th><th scope="col">عملیات</th>
                    </tr></thead>
                    <tbody>
                        @foreach($parties as $party)
                            @php
                                $phone = $party->profile_phone ?: ($party->customer_phone ?: $party->supplier_phone);
                                $canEdit = $party->shared_visible && (!$party->customer_id || $manageCustomer) && (!$party->supplier_id || $flags['buy']);
                            @endphp
                            <tr wire:key="party-{{ $party->id }}">
                                <td class="vp-row-select"><input type="checkbox" value="{{ $party->id }}" wire:model.live="selected" @if($allResults) checked disabled @endif aria-label="انتخاب {{ $party->name }}"></td>
                                <td class="vp-party-main">
                                    <div class="vp-title">
                                        @if(isset($avatars[$party->id]))<img class="vp-avatar" src="{{ route('panel.parties.avatar',$party->id) }}" alt="" loading="lazy">@else
                                            <span class="vp-icon {{ $party->kind === 'business' ? 'violet' : 'blue' }}"><i data-lucide="{{ $party->kind === 'business' ? 'building-2' : 'user-round' }}" aria-hidden="true"></i></span>
                                        @endif
                                        <div><a class="vp-person-link" href="{{ route('panel.parties.show',$party->id) }}" @click="remember()">{{ $party->name }}</a>
                                            <small><bdi>{{ $party->code }}</bdi> @if($party->kind) · {{ $party->kind === 'business' ? 'حقوقی' : 'حقیقی' }}@endif</small>
                                        </div>
                                    </div>
                                </td>
                                <td class="vp-party-roles"><div class="vp-badges">@if($party->customer_id)<span class="vp-badge blue">مشتری</span>@endif @if($party->supplier_id)<span class="vp-badge green">تأمین‌کننده</span>@endif</div></td>
                                <td class="vp-party-contact"><bdi>{{ $phone ?: '—' }}</bdi></td>
                                <td class="vp-party-place">{{ implode(' / ', array_filter([$party->province, $party->city])) ?: '—' }}</td>
                                @if($customerAccess)<td class="vp-party-seller">{{ $party->seller_name ?: '—' }}</td>@endif
                                <td class="vp-party-state"><span class="vp-badge {{ $party->archived_at ? 'amber' : 'teal' }}">{{ $party->archived_at ? 'بایگانی' : 'فعال' }}</span></td>
                                <td class="vp-party-action">
                                    <details class="vp-menu" x-data @click.outside="$el.open=false" @keydown.escape.stop="$el.open=false; $el.querySelector('summary').focus()">
                                        <summary class="vp-btn vp-icon-btn" aria-label="عملیات {{ $party->name }}"><i data-lucide="ellipsis" aria-hidden="true"></i></summary>
                                        <div>
                                            <a href="{{ route('panel.parties.show',$party->id) }}" @click="remember()"><i data-lucide="contact-round" aria-hidden="true"></i> مشاهده پرونده</a>
                                            @if($canEdit)<a href="{{ route('panel.parties.edit',$party->id) }}" @click="remember()"><i data-lucide="pencil" aria-hidden="true"></i> ویرایش شخص</a>@endif
                                            @if($phone)<button type="button" @click="copy(@js($phone)); $el.closest('details').open=false"><i data-lucide="copy" aria-hidden="true"></i> کپی تماس</button>@endif
                                            @if(!$party->archived_at)
                                                @if($party->customer_id && $flags['sell'])<a href="{{ route('panel.sales.create',['customer'=>$party->customer_id]) }}"><i data-lucide="receipt-text" aria-hidden="true"></i> صدور فاکتور</a>@endif
                                                @if($party->supplier_id && $flags['buy'])<a href="{{ route('panel.inventory.documents.create',['kind'=>'purchase','supplier'=>$party->supplier_id]) }}"><i data-lucide="truck" aria-hidden="true"></i> ثبت خرید</a>@endif
                                                @if($party->customer_id && $flags['followup'])<a href="{{ route('panel.customers.show',['customerId'=>$party->customer_id,'followup'=>1]) }}"><i data-lucide="calendar-plus" aria-hidden="true"></i> ثبت پیگیری</a>@endif
                                                @if($party->customer_id && $flags['transfer'])<a href="{{ route('panel.customers.transfers') }}"><i data-lucide="arrow-left-right" aria-hidden="true"></i> انتقال مسئول</a>@endif
                                            @endif
                                        </div>
                                    </details>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="vp-list-foot">
                <small>{{ $parties->count() }} از {{ $total }} شخص</small>
                @if($parties->count() < $total)<button class="vp-btn" type="button" wire:key="party-more-{{ $limit }}" x-ref="more" x-init="observe($el)" wire:click="more" wire:loading.attr="disabled">بارگذاری بیشتر</button>@endif
            </div>
        @endif
        <p class="vp-toast" x-show="message" x-cloak x-text="message" role="status"></p>
        <span hidden data-party-limit="{{ $limit }}"></span>
    </section>
</div>
