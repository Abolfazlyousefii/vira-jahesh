<?php

namespace Modules\Storefront\Support;

final class SiteSettings
{
    /** Reviewed equivalents of the original script's information/socials/others forms. */
    public static function sections(): array
    {
        return [
            'general' => ['label' => 'اطلاعات سایت', 'fields' => [
                'title' => ['عنوان وب‌سایت', 'text', 120],
                'description' => ['توضیحات کوتاه', 'textarea', 1000],
                'phone' => ['تلفن', 'text', 30], 'fax' => ['فکس', 'text', 30],
                'email' => ['ایمیل', 'email', 160], 'postal_code' => ['کد پستی', 'text', 10],
                'province' => ['استان', 'text', 100], 'city' => ['شهر', 'text', 100],
                'address' => ['نشانی', 'textarea', 1000], 'footer' => ['متن پایین سایت', 'textarea', 300],
            ]],
            'branding' => ['label' => 'لوگو و آیکون', 'fields' => [
                'logo' => ['لوگوی فروشگاه', 'file', 5120], 'icon' => ['آیکون مرورگر', 'file', 5120],
            ]],
            'socials' => ['label' => 'شبکه‌های اجتماعی', 'fields' => [
                'instagram' => ['اینستاگرام', 'url', 500], 'telegram' => ['تلگرام', 'url', 500],
                'whatsapp' => ['واتساپ', 'url', 500], 'linkedin' => ['لینکدین', 'url', 500],
                'aparat' => ['آپارات', 'url', 500], 'youtube' => ['یوتیوب', 'url', 500],
            ]],
            'seo' => ['label' => 'موتورهای جست‌وجو', 'fields' => [
                'keywords' => ['کلمات کلیدی سایت', 'text', 500],
                'allow_indexing_main_page' => ['نمایش صفحه اصلی در موتورهای جست‌وجو', 'indexing', 0],
                'allow_indexing_product_page' => ['نمایش صفحات کالا در موتورهای جست‌وجو', 'indexing', 0],
            ]],
        ];
    }

    public static function keys(): array
    {
        return array_merge(...array_values(array_map(fn ($section) => array_keys($section['fields']), self::sections())));
    }
}
