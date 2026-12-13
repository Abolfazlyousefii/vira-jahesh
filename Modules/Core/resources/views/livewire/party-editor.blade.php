<div class="wd-workspace vp-parties vp-editor" x-data="{dirty:false,saving:false}" @input="dirty = true" @party-invalid.window="saving = false" @party-date-picked.window="dirty = true"
    @beforeunload.window="if (dirty && !saving) { $event.preventDefault(); $event.returnValue = '' }">
    @php
        $ready = count($sections) > 1;
        $roleCustomer = in_array($role, ['customer', 'both'], true);
        $roleSupplier = in_array($role, ['supplier', 'both'], true);
        $keys = array_keys($sections);
        $index = array_search($current, $keys, true);
        $populated = fn ($section) => match($section) {
            'identity' => filled($name),
            'contacts' => filled($phone) || collect($data['contacts'])->contains(fn ($row) => filled($row['value'] ?? null)),
            'trade' => collect([...$data['customer'], ...$data['supplier']])->contains(fn ($value) => filled($value)),
            'addresses' => collect($data['addresses'])->contains(fn ($row) => filled($row['address'] ?? null)),
            'related' => collect($data['related'])->contains(fn ($row) => filled($row['name'] ?? null)),
            'bank' => collect($data['bank'])->contains(fn ($row) => filled($row['account'] ?? null) || filled($row['iban'] ?? null)),
            default => collect($data[$section] ?? [])->contains(fn ($value) => filled($value)),
        };
        $completeCount = count(array_filter($keys, $populated));
    @endphp
    <a class="vp-back" href="{{ $partyId ? route('panel.parties.show', $partyId) : route('panel.parties') }}" @click="if (dirty && !confirm('تغییرات ذخیره نشده‌اند. از صفحه خارج می‌شوید؟')) $event.preventDefault(); else dirty = false"><i data-lucide="arrow-right" aria-hidden="true"></i> بازگشت {{ $partyId ? 'به پرونده' : 'به اشخاص و طرف‌حساب‌ها' }}</a>
    <header class="vp-heading">
        <div class="vp-title"><span class="vp-icon blue"><i data-lucide="user-round" aria-hidden="true"></i></span>
            <div><h1>{{ $editing ? 'ویرایش شخص' : ($partyId ? 'افزودن نقش مشتری' : 'افزودن شخص جدید') }}</h1><p>یک پرونده مشترک برای خرید، فروش و ارتباطات</p></div>
        </div>
        @if($ready)
            <div class="vp-segment" aria-label="روش ثبت">
                <button type="button" wire:click="$set('mode', 'quick')" aria-pressed="{{ $mode === 'quick' ? 'true' : 'false' }}"><i data-lucide="zap" aria-hidden="true"></i> ثبت سریع</button>
                <button type="button" wire:click="$set('mode', 'complete')" aria-pressed="{{ $mode === 'complete' ? 'true' : 'false' }}"><i data-lucide="file-text" aria-hidden="true"></i> ثبت کامل</button>
            </div>
        @endif
    </header>
    <form wire:submit="save" @submit="saving = true" class="vp-editor-grid">
        @if($ready && $mode === 'complete')
            <nav class="vp-card vp-steps" aria-label="بخش‌های پرونده">
                <header><h2>بخش‌های پرونده</h2><p>اطلاعات ضروری و تکمیلی</p></header>
                <div class="vp-progress"><span>{{ $completeCount }} از {{ count($sections) }} بخش دارای اطلاعات</span><small>تکمیل اختیاری</small><progress max="{{ count($sections) }}" value="{{ $completeCount }}"></progress></div>
                @foreach($sections as $sectionId => [$title, $icon, $color])
                    <button type="button" wire:click="$set('section', '{{ $sectionId }}')" @if($current === $sectionId) aria-current="step" @endif>
                        <span class="vp-icon {{ $color }}"><i data-lucide="{{ $icon }}" aria-hidden="true"></i></span><span>{{ $title }}</span>
                        <small class="{{ $populated($sectionId) ? 'vp-done' : '' }}" aria-label="{{ $populated($sectionId) ? 'دارای اطلاعات' : 'بخش '.($loop->iteration) }}">{{ $populated($sectionId) ? '✓' : $loop->iteration }}</small>
                    </button>
                @endforeach
            </nav>
        @endif

        <div class="vp-editor-main">
            <section class="vp-card vp-form-card" wire:key="party-section-{{ $current }}-{{ $mode }}">
                <header class="vp-section-head">
                    <div class="vp-title"><span class="vp-icon {{ $sections[$current][2] }}"><i data-lucide="{{ $sections[$current][1] }}" aria-hidden="true"></i></span>
                        <div><h2>{{ $sections[$current][0] }}</h2><p>{{ $sections[$current][3] }}</p></div>
                    </div>
                    @if(in_array($current, \Modules\Core\Support\PartyFields::REPEATED, true) && count($data[$current]) < 12)
                        <button class="vp-btn" type="button" wire:click="addRow('{{ $current }}')" wire:loading.attr="disabled"><i data-lucide="plus" aria-hidden="true"></i> {{ ['contacts'=>'افزودن تماس','addresses'=>'افزودن نشانی','related'=>'افزودن مخاطب','bank'=>'افزودن حساب'][$current] }}</button>
                    @endif
                </header>
                @if($errors->any())
                    <div class="vp-validation" role="alert">
                        <strong>برخی اطلاعات نیاز به بررسی دارند.</strong>
                        @if(!$errors->has('data.'.$current.'.*') && !$errors->hasAny(['name','phone','kind','role','avatar','document','documentTitle']))
                            <p>{{ $errors->first() }}</p>
                        @endif
                    </div>
                @endif
                @if($current === 'identity')
                    <fieldset class="vp-choice-group"><legend>نوع شخصیت</legend>
                        <div class="vp-cols">
                            @foreach(['person'=>['حقیقی','فرد یا صاحب کسب‌وکار','user-round','blue'],'business'=>['حقوقی','شرکت یا سازمان','building-2','violet']] as $value => [$label,$help,$icon,$color])
                                <label class="vp-choice"><input type="radio" name="party-kind" value="{{ $value }}" wire:model.live="kind">
                                    <span class="vp-icon {{ $color }}"><i data-lucide="{{ $icon }}" aria-hidden="true"></i></span><span><strong>شخص {{ $label }}</strong><small>{{ $help }}</small></span>
                                </label>
                            @endforeach
                        </div>
                        @error('kind')<small class="vp-error" role="alert">{{ $message }}</small>@enderror
                    </fieldset>
                    <fieldset class="vp-choice-group"><legend>نقش تجاری <span class="vp-error">*</span></legend>
                        <div class="vp-cols">
                            @foreach(['customer'=>['مشتری','فروش کالا یا خدمات به شخص','shopping-bag','blue'],'supplier'=>['تأمین‌کننده','خرید کالا یا خدمات از شخص','truck','green']] as $value => [$label,$help,$icon,$color])
                                @if(isset($roles[$value]))
                                    @php($selected = $role === $value || $role === 'both')
                                    @php($other = $value === 'customer' ? 'supplier' : 'customer')
                                    @php($nextRole = $selected ? $other : ($role === $other && isset($roles['both']) ? 'both' : $value))
                                    <button type="button" class="vp-choice" aria-pressed="{{ $selected ? 'true' : 'false' }}" @disabled(in_array($value, $existingRoles, true) || $role === $value)
                                        wire:click="setRole('{{ $nextRole }}')" @click="dirty = true">
                                        <span class="vp-icon {{ $color }}"><i data-lucide="{{ $icon }}" aria-hidden="true"></i></span><span><strong>{{ $label }}</strong><small>{{ $help }}</small></span><span class="vp-checkbox" aria-hidden="true">{{ $selected ? '✓' : '' }}</span>
                                    </button>
                                @endif
                            @endforeach
                        </div>
                        @error('role')<small class="vp-error" role="alert">{{ $message }}</small>@enderror
                    </fieldset>

                    <div class="vp-cols">
                        <label class="vp-field vp-field-wide"><span>نام نمایشی شخص <sup class="vp-error">*</sup></span><input wire:model="name" maxlength="120" placeholder="{{ $kind === 'business' ? 'مثلاً شرکت بازرگانی سپهر' : 'مثلاً علی رضایی' }}" @error('name') aria-invalid="true" @enderror>@error('name')<small class="vp-error" role="alert">{{ $message }}</small>@enderror</label>
                        @if(!$ready || $mode === 'quick')
                            @include('core::livewire.party-phone', ['required' => $roleCustomer])
                        @else
                            @include('core::livewire.party-fields', ['schema' => 'identity', 'prefix'=>'data.identity'])
                        @endif
                        @if($roleCustomer && $sellers->isNotEmpty())
                            <label class="vp-field"><span>مسئول فروش</span><select wire:model="seller"><option value="">طبق دسترسی فعلی</option>@foreach($sellers as $id=>$sellerName)<option value="{{ $id }}">{{ $sellerName }}</option>@endforeach</select>@error('seller')<small class="vp-error">{{ $message }}</small>@enderror</label>
                        @endif
                        <div class="vp-field"><span>کد اختصاصی شخص</span><div class="vp-readonly">@if($partyId)<bdi>{{ 'P-'.str_pad((string)$partyId,6,'0',STR_PAD_LEFT) }}</bdi>@else هنگام ثبت تخصیص می‌یابد @endif</div></div>
                    </div>
                    @if($ready && $mode === 'complete')
                        <div class="vp-upload">
                            @if($hasAvatar)<img class="vp-avatar" src="{{ route('panel.parties.avatar',$partyId) }}" alt="">@else<span class="vp-icon violet"><i data-lucide="image" aria-hidden="true"></i></span>@endif
                            <label class="vp-field"><span>تصویر شخص یا لوگو</span><small>JPEG، PNG، WebP · حداکثر ۲ مگابایت</small><input type="file" accept="image/jpeg,image/png,image/webp" wire:model="avatar">@error('avatar')<small class="vp-error" role="alert">{{ $message }}</small>@enderror</label>
                        </div>
                    @endif
                @elseif(in_array($current, \Modules\Core\Support\PartyFields::REPEATED, true))
                    @if($current === 'contacts')
                        <div class="vp-cols vp-field-margin">@include('core::livewire.party-phone', ['required' => $roleCustomer])</div>
                    @endif
                    @forelse($data[$current] as $rowIndex => $row)
                        <fieldset class="vp-row-fields" wire:key="{{ $current }}-row-{{ $rowIndex }}-{{ count($data[$current]) }}">
                            <div class="vp-row-head"><strong>{{ ['contacts'=>'راه ارتباطی','addresses'=>'نشانی','related'=>'مخاطب','bank'=>'حساب بانکی'][$current] }} {{ $rowIndex+1 }}</strong>
                                <button class="vp-btn vp-icon-btn vp-error" type="button" wire:click="removeRow('{{ $current }}', {{ $rowIndex }})" @click="dirty = true" aria-label="برداشتن ردیف {{ $rowIndex+1 }}"><i data-lucide="trash-2" aria-hidden="true"></i></button>
                            </div>
                            <div class="vp-cols">@include('core::livewire.party-fields', ['schema' => $current, 'prefix' => 'data.'.$current.'.'.$rowIndex])</div>
                        </fieldset>
                    @empty
                        <div class="vp-empty"><i data-lucide="{{ $sections[$current][1] }}" aria-hidden="true"></i><span>هنوز {{ ['contacts'=>'راه ارتباطی','addresses'=>'نشانی','related'=>'مخاطب','bank'=>'حساب بانکی'][$current] }} اضافه نشده است.</span></div>
                    @endforelse
                    @error('data.'.$current)<small class="vp-error" role="alert">{{ $message }}</small>@enderror
                @elseif($current === 'trade')
                    <p class="vp-info">شرایط و سقف اعتبار در این پرونده پیشنهادی‌اند. ثبت مالی و کنترل اعتبار از این فرم انجام نمی‌شود.</p>
                    @foreach(['customer'=>[$roleCustomer,'مشتری','blue','shopping-bag'],'supplier'=>[$roleSupplier,'تأمین‌کننده','green','truck']] as $trade => [$visible,$title,$color,$icon])
                        @if($visible)
                            <fieldset class="vp-row-fields {{ $color }}"><legend><span class="vp-icon {{ $color }}"><i data-lucide="{{ $icon }}" aria-hidden="true"></i></span> اطلاعات تجاری {{ $title }}</legend>
                                <div class="vp-cols">@include('core::livewire.party-fields', ['schema' => $trade, 'prefix' => 'data.'.$trade])</div>
                            </fieldset>
                        @endif
                    @endforeach
                @elseif($current === 'official')
                    <div class="vp-cols">@include('core::livewire.party-fields', ['schema' => 'official', 'prefix' => 'data.official'])</div>
                @elseif($current === 'notes')
                    <div class="vp-cols">@include('core::livewire.party-fields', ['schema' => 'notes', 'prefix' => 'data.notes'])</div>
                    <div class="vp-row-fields vp-cols">
                        <label class="vp-field"><span>عنوان مدرک</span><input wire:model="documentTitle" maxlength="160">@error('documentTitle')<small class="vp-error" role="alert">{{ $message }}</small>@enderror</label>
                        <label class="vp-field"><span>مدرک خصوصی</span><input wire:model="document" type="file" accept="application/pdf,image/jpeg,image/png,image/webp"><small>PDF، JPEG، PNG، WebP · حداکثر ۵ مگابایت</small>@error('document')<small class="vp-error" role="alert">{{ $message }}</small>@enderror</label>
                    </div>
                @endif
            </section>
            @if($ready && $mode === 'complete')
                <div class="vp-step-actions">
                    <button class="vp-btn" type="button" @disabled($index === 0) wire:click="$set('section','{{ $keys[max(0,$index-1)] }}')">مرحله قبل</button>
                    <small>بخش {{ $index+1 }} از {{ count($sections) }}</small>
                    <button class="vp-btn" type="button" @disabled($index === count($keys)-1) wire:click="$set('section','{{ $keys[min($index+1,count($keys)-1)] }}')">بخش بعد <i data-lucide="arrow-left" aria-hidden="true"></i></button>
                </div>
            @endif
        </div>

        <aside class="vp-card vp-save">
            <div class="vp-title"><span class="vp-icon violet"><i data-lucide="contact-round" aria-hidden="true"></i></span><div><h2>{{ $name ?: 'شخص جدید' }}</h2>
                <div class="vp-badges">@if($roleCustomer)<span class="vp-badge blue">مشتری</span>@endif @if($roleSupplier)<span class="vp-badge green">تأمین‌کننده</span>@endif</div></div></div>
            <div class="vp-save-actions">
                <button class="vp-btn vp-primary" type="submit" wire:loading.attr="disabled" wire:target="save,avatar,document"><i data-lucide="check" aria-hidden="true"></i><span wire:loading.remove wire:target="save">ثبت پرونده</span><span wire:loading wire:target="save">در حال ثبت…</span></button>
                <a class="vp-btn" href="{{ $partyId ? route('panel.parties.show', $partyId) : route('panel.parties') }}" @click="if (dirty && !confirm('تغییرات ذخیره نشده‌اند. از صفحه خارج می‌شوید؟')) $event.preventDefault(); else dirty = false">انصراف</a>
            </div>
            <p class="vp-info" wire:loading wire:target="avatar,document">در حال بارگذاری فایل…</p>
        </aside>
    </form>
</div>
