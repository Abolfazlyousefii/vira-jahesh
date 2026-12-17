<dialog class="acct-journal-picker jd-shortcuts" wire:ignore.self x-ref="shortcuts" data-commerce-dialog aria-labelledby="jd-keys"
    @close="restore()" @click="if ($event.target === $el) $el.close()">
    <header class="acct-card-head">
        <h2 id="jd-keys">میانبرهای سند دستی</h2>
        <button class="acct-button acct-entry-icon" type="button" autofocus @click="$refs.shortcuts.close()" aria-label="بستن میانبرها"><i data-lucide="x" aria-hidden="true"></i></button>
    </header>
    <dl>
        @foreach([
            'Enter'=>'فیلد بعدی یا انتخاب نتیجهٔ یکتا',
            'Shift + Enter'=>'فیلد قبلی در جدول',
            'Alt + Enter'=>'درج زیر ردیف فعال',
            'Alt + ↑ / ↓'=>'جابه‌جایی ردیف فعال',
            'F4'=>'کپی ردیف دارای حساب',
            'F3'=>'حذف ردیف فعال با امکان بازیابی',
            'Alt + B'=>'تکمیل اختلاف در ردیف فعالِ بدون مبلغ',
            'F9'=>'گردش معین در برگهٔ جدید',
            'F2 / Ctrl + S'=>'ذخیرهٔ پیش‌نویس',
            'Ctrl + Enter'=>'مرور سند بدون ثبت قطعی',
            'Esc'=>'بستن پنجره',
        ] as $keys=>$text)
            <div><dt>{{ $text }}</dt><dd><kbd dir="ltr">{{ $keys }}</kbd></dd></div>
        @endforeach
    </dl>
</dialog>
