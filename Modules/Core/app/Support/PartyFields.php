<?php

namespace Modules\Core\Support;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Customers\Support\IranProvinces;
use Morilog\Jalali\Jalalian;
use Throwable;

final class PartyFields
{
    public const SECTIONS = [
        'identity' => ['هویت و نقش‌های تجاری', 'user-round', 'blue', 'نوع شخصیت و نقش‌های طرف‌حساب را مشخص کنید.'],
        'contacts' => ['اطلاعات تماس', 'phone', 'teal', 'راه‌های ارتباطی و تماس اصلی را مشخص کنید.'],
        'addresses' => ['نشانی‌ها و موقعیت مکانی', 'map-pin', 'violet', 'نشانی صورتحساب، ارسال و محل مراجعه را جدا تعریف کنید.'],
        'related' => ['افراد مرتبط', 'users-round', 'green', 'مخاطبان سفارش، تسویه و تحویل را ثبت کنید.'],
        'trade' => ['اطلاعات تجاری', 'briefcase-business', 'amber', 'تنظیمات خرید و فروش را برای هر نقش جدا وارد کنید.'],
        'bank' => ['اطلاعات بانکی', 'wallet-cards', 'blue', 'حساب‌های بانکی طرف‌حساب و حساب پیش‌فرض را مشخص کنید.'],
        'official' => ['مشخصات رسمی و مالیاتی', 'shield-check', 'rose', 'شناسه‌های رسمی متناسب با نوع شخصیت را ثبت کنید.'],
        'notes' => ['مدارک و توضیحات', 'files', 'slate', 'مدارک خصوصی، برچسب‌ها و یادداشت داخلی را نگه دارید.'],
    ];

    public const REPEATED = ['contacts', 'addresses', 'related', 'bank'];

    public static function fields(string $section, string $kind = 'person'): array
    {
        return match ($section) {
            'identity' => [
                ...($kind === 'business'
                    ? ['legal_name' => ['نام ثبتی شرکت'], 'company_type' => ['نوع شرکت']]
                    : ['first_name' => ['نام'], 'last_name' => ['نام خانوادگی']]),
                'trade_name' => ['نام تجاری / فروشگاه'], 'english_name' => ['نام انگلیسی', 'ltr'],
                'activity' => ['شغل / زمینه فعالیت'],
                'jalali_date' => [$kind === 'business' ? 'تاریخ تأسیس (شمسی)' : 'تاریخ تولد (شمسی)', 'jalali'],
                'website' => ['وب‌سایت', 'ltr'],
                'contact_preference' => ['روش ترجیحی ارتباط', 'select', ['phone' => 'تماس تلفنی', 'email' => 'ایمیل', 'social' => 'پیام‌رسان']],
            ],
            'contacts' => [
                'type' => ['نوع تماس', 'select', ['mobile' => 'موبایل', 'phone' => 'تلفن ثابت', 'fax' => 'فکس', 'email' => 'ایمیل', 'social' => 'شبکه اجتماعی', 'other' => 'سایر']],
                'label' => ['عنوان'], 'value' => ['شماره یا نشانی', 'ltr'], 'extension' => ['داخلی', 'digits'],
                'primary' => ['تماس اصلی', 'check'], 'printable' => ['تماس قابل چاپ', 'check'],
            ],
            'addresses' => [
                'label' => ['عنوان نشانی'], 'country' => ['کشور'], 'province' => ['استان', 'province'], 'city' => ['شهر'],
                'area' => ['منطقه / مسیر ویزیت'], 'postal' => ['کد پستی', 'ltr'], 'address' => ['نشانی کامل', 'textarea'],
                'recipient' => ['نام تحویل‌گیرنده'], 'recipient_phone' => ['شماره تحویل‌گیرنده', 'ltr'],
                'latitude' => ['عرض جغرافیایی', 'ltr'], 'longitude' => ['طول جغرافیایی', 'ltr'],
                'delivery_note' => ['توضیحات ارسال', 'textarea'], 'billing' => ['پیش‌فرض صورتحساب', 'check'],
                'shipping' => ['پیش‌فرض ارسال', 'check'],
            ],
            'related' => [
                'name' => ['نام مخاطب'], 'position' => ['سمت'], 'phone' => ['شماره تماس', 'ltr'], 'email' => ['ایمیل', 'ltr'],
                'type' => ['نوع ارتباط', 'select', ['primary' => 'اصلی', 'order' => 'سفارش', 'payment' => 'تسویه', 'delivery' => 'تحویل', 'other' => 'سایر']],
                'note' => ['یادداشت', 'textarea'],
            ],
            'customer' => [
                'group' => ['گروه مشتری'], 'region' => ['منطقه فروش'], 'source' => ['منبع آشنایی'],
                'terms' => ['شرایط پیشنهادی تسویه'], 'discount' => ['تخفیف پیشنهادی (درصد)', 'digits'],
                'credit_toman' => ['سقف اعتبار پیشنهادی (تومان)', 'digits'], 'due_days' => ['مهلت تسویه (روز)', 'digits'],
                'status' => ['وضعیت همکاری', 'select', ['active' => 'مجاز', 'review' => 'نیازمند بررسی', 'paused' => 'متوقف']],
            ],
            'supplier' => [
                'buyer' => ['مسئول خرید'], 'group' => ['گروه تأمین‌کننده'], 'supply' => ['زمینه تأمین'], 'brands' => ['برندهای قابل تأمین'],
                'terms' => ['شرایط پیشنهادی خرید'], 'due_days' => ['مهلت پرداخت (روز)', 'digits'], 'lead_days' => ['زمان تحویل (روز)', 'digits'],
                'status' => ['وضعیت همکاری', 'select', ['active' => 'مجاز', 'review' => 'نیازمند بررسی', 'paused' => 'متوقف']],
                'note' => ['توضیحات خرید', 'textarea'],
            ],
            'bank' => [
                'bank' => ['نام بانک'], 'branch' => ['شعبه'], 'holder' => ['صاحب حساب'], 'account' => ['شماره حساب', 'digits'],
                'iban' => ['شبا', 'ltr'], 'primary' => ['حساب پیش‌فرض', 'check'],
            ],
            'official' => [
                'identifier' => [$kind === 'business' ? 'شناسه ملی' : 'کد ملی', 'digits'],
                'economic' => ['شماره اقتصادی', 'digits'], 'registration' => ['شماره ثبت', 'digits'],
                'branch' => ['کد شعبه', 'digits'], 'foreign_id' => ['شناسه اتباع', 'digits'],
            ],
            'notes' => ['tags' => ['برچسب‌های تجاری'], 'note' => ['یادداشت داخلی', 'textarea']],
        };
    }

    public static function normalize(string $text): string
    {
        return mb_strtolower(strtr(WorkspaceAccess::digits($text), ['ي' => 'ی', 'ى' => 'ی', 'ك' => 'ک', '‌' => ' ']));
    }

    public static function validate(array $data, string $kind, array $sections): array
    {
        $rules = [];
        $labels = [];
        $allowed = [];
        foreach ($sections as $section) {
            $fields = self::fields($section, $kind);
            $repeated = in_array($section, self::REPEATED, true);
            $allowed[$section] = $data[$section] ?? [];
            $rules['data.'.$section] = $repeated ? 'array|list|max:12' : 'array:'.implode(',', array_keys($fields));
            if ($repeated) {
                $rules['data.'.$section.'.*'] = 'array:'.implode(',', array_keys($fields));
            }
            foreach ($fields as $key => [$label]) {
                $path = 'data.'.$section.($repeated ? '.*.' : '.').$key;
                $labels[$path] = $label;
                $type = $fields[$key][1] ?? '';
                $rules[$path] = match ($type) {
                    'check' => ['nullable', 'boolean'],
                    'select' => ['nullable', Rule::in(array_keys($fields[$key][2]))],
                    'digits' => ['nullable', 'regex:/^[0-9۰-۹٠-٩]{1,20}$/u'],
                    'textarea' => ['nullable', 'string', 'max:1500'],
                    default => ['nullable', 'string', 'max:190'],
                };
                $rules[$path] = match ($key) {
                    'credit_toman' => 'nullable|integer|between:0,100000000000000',
                    'discount' => 'nullable|integer|between:0,100',
                    'due_days', 'lead_days' => 'nullable|integer|between:0,3650',
                    'latitude' => 'nullable|numeric|between:-90,90',
                    'longitude' => 'nullable|numeric|between:-180,180',
                    'email' => 'nullable|email:rfc|max:190',
                    'website' => 'nullable|url:http,https|max:190',
                    default => $rules[$path],
                };
            }
            if ($repeated && is_array($allowed[$section])) {
                foreach ($allowed[$section] as &$row) {
                    if (is_array($row)) {
                        $row = self::clean($row, $fields);
                    }
                }
                unset($row);
            } elseif (is_array($allowed[$section])) {
                $allowed[$section] = self::clean($allowed[$section], $fields);
            }
        }
        $details = Validator::make(['data' => $allowed], $rules, [], $labels)->validate()['data'];
        $errors = [];
        foreach ($details['contacts'] ?? [] as $i => $row) {
            $value = $row['value'] ?? '';
            $valid = match ($row['type'] ?? 'other') {
                'mobile' => IranianMobile::isValid(IranianMobile::normalize($value)),
                'phone', 'fax' => self::phone($value),
                'email' => filter_var($value, FILTER_VALIDATE_EMAIL) !== false,
                default => $value !== '',
            };
            if (! $valid) {
                $errors["data.contacts.$i.value"] = 'راه ارتباطی معتبر وارد کنید.';
            }
            if (($row['type'] ?? '') === 'mobile' && $valid) {
                $details['contacts'][$i]['value'] = IranianMobile::normalize($value);
            }
        }
        $counts = array_count_values(array_map(fn ($row) => self::normalize($row['value'] ?? ''), $details['contacts'] ?? []));
        foreach ($details['contacts'] ?? [] as $i => $row) {
            if (($counts[self::normalize($row['value'] ?? '')] ?? 0) > 1 && filled($row['value'] ?? null)) {
                $errors["data.contacts.$i.value"] = 'این راه ارتباطی در همین پرونده تکرار شده است.';
            }
        }
        foreach ($details['addresses'] ?? [] as $i => $row) {
            if (blank($row['address'] ?? null)) {
                $errors["data.addresses.$i.address"] = 'نشانی را بنویسید.';
            }
            if (filled($row['recipient_phone'] ?? null) && ! self::phone($row['recipient_phone'])) {
                $errors["data.addresses.$i.recipient_phone"] = 'شماره تماس معتبر وارد کنید.';
            }
            if (filled($row['latitude'] ?? null) !== filled($row['longitude'] ?? null)) {
                $errors["data.addresses.$i.longitude"] = 'عرض و طول جغرافیایی را با هم وارد کنید.';
            }
            if (in_array($row['country'] ?? 'ایران', ['', 'ایران', 'IR'], true)) {
                if (filled($row['province'] ?? null) && ! in_array($row['province'], IranProvinces::all(), true)) {
                    $errors["data.addresses.$i.province"] = 'استان معتبری انتخاب کنید.';
                }
                if (filled($row['postal'] ?? null) && ! preg_match('/^[0-9]{10}$/D', $row['postal'])) {
                    $errors["data.addresses.$i.postal"] = 'کد پستی ایران باید ده رقم باشد.';
                }
            }
        }
        foreach ($details['related'] ?? [] as $i => $row) {
            if (blank($row['name'] ?? null)) {
                $errors["data.related.$i.name"] = 'نام مخاطب را وارد کنید.';
            }
            if (filled($row['phone'] ?? null) && ! self::phone($row['phone'])) {
                $errors["data.related.$i.phone"] = 'شماره تماس معتبر وارد کنید.';
            }
        }
        foreach ($details['bank'] ?? [] as $i => $row) {
            if (blank($row['bank'] ?? null) || (blank($row['account'] ?? null) && blank($row['iban'] ?? null))) {
                $errors["data.bank.$i.bank"] = 'نام بانک و شماره حساب یا شبا را وارد کنید.';
            }
            if (filled($row['iban'] ?? null)) {
                $iban = strtoupper(preg_replace('/\s+/', '', $row['iban']));
                if (! self::validIban($iban)) {
                    $errors["data.bank.$i.iban"] = 'شماره شبای ایران معتبر نیست.';
                }
                $details['bank'][$i]['iban'] = $iban;
            }
        }
        foreach (['contacts' => ['primary'], 'addresses' => ['billing', 'shipping'], 'bank' => ['primary']] as $group => $flags) {
            foreach ($flags as $flag) {
                $active = array_keys(array_filter($details[$group] ?? [], fn ($row) => $row[$flag] ?? false));
                if (count($active) > 1) {
                    $errors["data.$group.".$active[1].".$flag"] = 'فقط یک ردیف می‌تواند پیش‌فرض باشد.';
                }
            }
        }
        $identifier = $details['official']['identifier'] ?? '';
        if ($identifier !== '' && ! self::validIdentifier($identifier, $kind)) {
            $errors['data.official.identifier'] = 'رقم کنترل این شناسه معتبر نیست.';
        }
        if (filled($details['identity']['jalali_date'] ?? null)) {
            $date = $details['identity']['jalali_date'];
            try {
                if (! preg_match('/^[0-9]{4}\/[0-9]{2}\/[0-9]{2}$/D', $date)
                    || Jalalian::fromFormat('Y/m/d', $date)->format('Y/m/d') !== $date) {
                    $errors['data.identity.jalali_date'] = 'تاریخ شمسی معتبر وارد کنید.';
                }
                if (! isset($errors['data.identity.jalali_date'])) {
                    $details['identity']['date'] = Jalalian::fromFormat('Y/m/d', $date)->toCarbon()->toDateString();
                    unset($details['identity']['jalali_date']);
                }
            } catch (Throwable) {
                $errors['data.identity.jalali_date'] = 'تاریخ شمسی معتبر وارد کنید.';
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $details;
    }

    private static function clean(array $row, array $fields): array
    {
        $row = array_intersect_key($row, $fields);
        foreach ($row as $key => $value) {
            if (! is_string($value)) {
                continue;
            }
            $row[$key] = trim($value);
            if (in_array($fields[$key][1] ?? '', ['ltr', 'digits', 'jalali'], true)) {
                $row[$key] = WorkspaceAccess::digits($row[$key]);
            }
        }

        return $row;
    }

    private static function phone(string $value): bool
    {
        return preg_match('/^\+?[0-9()\s-]+$/D', $value) && strlen(preg_replace('/\D/', '', $value)) >= 5
            && strlen(preg_replace('/\D/', '', $value)) <= 15;
    }

    private static function validIban(string $iban): bool
    {
        if (! preg_match('/^IR[0-9]{24}$/D', $iban)) {
            return false;
        }
        $remainder = 0;
        foreach (str_split(substr($iban, 4).'1827'.substr($iban, 2, 2)) as $digit) {
            $remainder = ($remainder * 10 + (int) $digit) % 97;
        }

        return $remainder === 1;
    }

    private static function validIdentifier(string $value, string $kind): bool
    {
        $company = $kind === 'business';
        $length = $company ? 11 : 10;
        if (strlen($value) !== $length || ! ctype_digit($value) || count(array_unique(str_split($value))) === 1) {
            return false;
        }
        if ($company) {
            $sum = 0;
            $weights = [29, 27, 23, 19, 17];
            for ($i = 0; $i < 10; $i++) {
                $sum += ((int) $value[$i] + (int) $value[9] + 2) * $weights[$i % 5];
            }

            return ($sum % 11) % 10 === (int) $value[10];
        }
        $sum = 0;
        for ($i = 0; $i < 9; $i++) {
            $sum += (int) $value[$i] * (10 - $i);
        }
        $remainder = $sum % 11;

        return ($remainder < 2 ? $remainder : 11 - $remainder) === (int) $value[9];
    }
}
