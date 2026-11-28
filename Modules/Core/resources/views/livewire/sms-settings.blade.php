<div class="v-workspace v-unified-workspace v-business-workspace">
    <div class="s-heading">
        <div>
            <span class="v-eyebrow">ارتباطات و ورود</span>
            <h1>تنظیمات پیامکی</h1>
            <p class="s-muted">اتصال سامانه پیامکی برای ارسال کد یک‌بارمصرف ورود پرسنل</p>
        </div>
    </div>

    <x-workspace.feedback :notice="$notice" />

    <form wire:submit="save" class="s-panel v-form-panel">
        <h2>درگاه ارسال پیامک</h2>
        <div class="v-form-grid">
            <x-workspace.field label="سامانه پیامکی">
                <select wire:model.live="provider">
                    @foreach($providers as $key => $item)
                        <option value="{{ $key }}">{{ $item['label'] }}</option>
                    @endforeach
                </select>
            </x-workspace.field>

            <x-workspace.field label="وضعیت ورود پیامکی">
                <label class="s-flex">
                    <input type="checkbox" wire:model="isEnabled">
                    <span>{{ $isEnabled ? 'ورود با کد پیامکی فعال باشد' : 'ورود با کد پیامکی غیرفعال باشد' }}</span>
                </label>
            </x-workspace.field>

            @foreach($credentialFields as $key => $field)
                <x-workspace.field :label="$field['label']" :name="'credentialsForm.'.$key">
                    <input
                        type="{{ $field['type'] ?? 'text' }}"
                        wire:model="credentialsForm.{{ $key }}"
                        maxlength="255"
                        autocomplete="{{ ($field['secret'] ?? false) ? 'new-password' : 'off' }}"
                        dir="ltr"
                        placeholder="{{ ($field['secret'] ?? false) && ($savedCredentialFlags[$key] ?? false) ? 'برای حفظ مقدار ذخیره‌شده خالی بگذارید' : '' }}"
                    >
                    @if(($field['secret'] ?? false) && ($savedCredentialFlags[$key] ?? false))
                        <small class="s-muted">اطلاعات محرمانه قبلی ذخیره شده است و نمایش داده نمی‌شود.</small>
                    @endif
                </x-workspace.field>
            @endforeach

            <x-workspace.field label="شناسه پترن تأییدشده (bodyId)" name="patternCode">
                <input wire:model="patternCode" maxlength="20" inputmode="numeric" dir="ltr" placeholder="مثلاً ۱۲۳۴۵">
                <small class="s-muted">پترن باید در پنل سامانه تأیید شده باشد و متغیر آن برای کد ورود استفاده شود.</small>
            </x-workspace.field>
        </div>

        <div class="v-form-footer">
            <button type="submit" class="s-btn s-mainbtn" wire:loading.attr="disabled" wire:target="save">
                <span wire:loading.remove wire:target="save">ذخیره تنظیمات پیامکی</span>
                <span wire:loading wire:target="save">در حال ذخیره…</span>
            </button>
            <span class="s-muted">اطلاعات محرمانه به‌صورت رمزنگاری‌شده در پایگاه داده نگهداری می‌شود.</span>
        </div>
    </form>

    <form wire:submit="sendTest" class="s-panel v-form-panel">
        <h2>آزمایش ارسال پترن</h2>
        <p class="s-muted">ابتدا تنظیمات را ذخیره کنید؛ سپس یک کد نمونه ۱۲۳۴۵۶ به شماره آزمایشی شما ارسال می‌شود. این عملیات ممکن است هزینه پیامک داشته باشد.</p>
        <div class="v-form-grid">
            <x-workspace.field label="شماره موبایل آزمایشی" name="testPhone">
                <input wire:model="testPhone" maxlength="20" inputmode="tel" dir="ltr" placeholder="0912xxxxxxx">
            </x-workspace.field>
        </div>
        <div class="v-form-footer">
            <button type="submit" class="s-btn" wire:loading.attr="disabled" wire:target="sendTest">
                <span wire:loading.remove wire:target="sendTest">ارسال پیامک آزمایشی</span>
                <span wire:loading wire:target="sendTest">در حال ارسال…</span>
            </button>
        </div>
        @error('testPhone')<p class="v-field-error" role="alert">{{ $message }}</p>@enderror
    </form>

    <section class="s-panel">
        <h2>روش ورود پرسنل</h2>
        <ul class="s-muted">
            <li>ورود با شماره موبایل و رمز عبور همچنان در دسترس است.</li>
            <li>در صورت فعال بودن این درگاه، پرسنل می‌توانند کد یک‌بارمصرف پیامکی دریافت کنند.</li>
            <li>کد ورود دو دقیقه اعتبار دارد و پس از پنج تلاش ناموفق قابل استفاده نیست.</li>
            <li>برای افزودن سرویس‌دهنده دیگر، یک درایور مطابق قرارداد داخلی سامانه ثبت می‌شود؛ منطق ورود تغییر نمی‌کند.</li>
        </ul>
    </section>
</div>
