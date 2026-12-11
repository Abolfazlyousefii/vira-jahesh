<?php

namespace App\Console\Commands;

use App\Support\ProductionSecurityProfile;
use Illuminate\Console\Command;
use Illuminate\Encryption\Encrypter;

final class SecurityCheck extends Command
{
    protected $signature = 'vira:security-check';

    protected $description = 'Read-only production configuration checks; never prints secrets or changes data';

    public function handle(): int
    {
        $key = (string) config('app.key');
        $rawKey = str_starts_with($key, 'base64:') ? base64_decode(substr($key, 7), true) : $key;
        $link = public_path('storage');
        $checks = [
            'ENVIRONMENT' => [app()->environment('production'), 'محیط اجرای تولید انتخاب شده باشد.'],
            'DEBUG' => [config('app.debug') === false, 'نمایش جزئیات خطا خاموش باشد.'],
            'HTTPS_URL' => [app(ProductionSecurityProfile::class)->canonicalUrl() !== null, 'نشانی اصلی HTTPS و بدون مسیر، نام کاربری یا پارامتر باشد.'],
            'APP_KEY' => [is_string($rawKey) && Encrypter::supported($rawKey, config('app.cipher')), 'کلید معتبر موجود باشد؛ مقدار کلید نمایش داده نمی‌شود.'],
            'SESSION' => [config('session.driver') === 'database' && config('session.secure') === true && config('session.http_only') === true && config('session.encrypt') === true && config('session.domain') === null && config('session.serialization') === 'json' && config('session.same_site') === 'lax', 'نشست دیتابیسی، رمز‌شده و کوکی امن با دامنه محدود باشد.'],
            'PROXIES' => [count(array_filter((array) config('security.trusted_proxies'), fn ($proxy) => ! is_string($proxy) || ! ProductionSecurityProfile::validProxy($proxy))) === 0, 'فقط IP یا CIDR مشخص؛ بدون wildcard یا شبکه سراسری.'],
            'LOCAL_SHOP' => [! config('vira.original_shop.enabled'), 'اتصال محلی اسکریپت فروشگاه برای تولید خاموش باشد.'],
            'VITE' => [! file_exists(public_path('hot')), 'فایل اتصال توسعه Vite در انتشار وجود نداشته باشد.'],
            'ASSETS' => [is_file(public_path('build/manifest.json')), 'دارایی‌های نسخه انتشار ساخته شده باشند.'],
            'PUBLIC_FILES' => [! file_exists(public_path('.env')) && ! file_exists(public_path('.git')) && ! file_exists(public_path('database')) && ! file_exists(public_path('vendor')), 'راز، گیت، دیتابیس و vendor در مسیر عمومی نباشند.'],
            'STORAGE_LINK' => [(! file_exists($link) && ! is_link($link)) || (realpath($link) !== false && realpath($link) === realpath(storage_path('app/public'))), 'لینک storage فقط به تصاویر و فایل‌های عمومی اشاره کند.'],
        ];
        $connection = config('database.default');
        if (in_array($connection, ['mysql', 'mariadb', 'pgsql'], true)) {
            $checks['DB_ACCOUNT'] = [! in_array(strtolower((string) config('database.connections.'.$connection.'.username')), ['', 'root', 'postgres'], true), 'حساب دیتابیس اختصاصی و غیرمدیر باشد.'];
        }
        foreach ($checks as $code => [$passed, $message]) {
            $this->line(($passed ? '[PASS] ' : '[FAIL] ').$code.' — '.$message);
        }
        $this->line('این بررسی گواهی امنیت نیست؛ DocumentRoot، گواهی TLS، مجوز فایل، بکاپ و ممیزی وابستگی‌ها باید روی سرور جداگانه بررسی شوند.');

        return collect($checks)->contains(fn ($check) => ! $check[0]) ? self::FAILURE : self::SUCCESS;
    }
}
