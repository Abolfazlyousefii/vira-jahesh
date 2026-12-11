<?php

namespace App\Console\Commands;

use App\Support\EncryptedDatabaseBackup;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class DatabaseBackup extends Command
{
    protected $signature = 'vira:backup {operation : init-key, create, or verify} {--file= : Archive for verification}';

    protected $description = 'بکاپ رمز‌شده SQLite و آزمون بازیابی ایزوله؛ فقط خط فرمان';

    public function handle(EncryptedDatabaseBackup $backup): int
    {
        $key = (string) config('backup.key_file');
        $directory = (string) config('backup.directory');
        try {
            switch ($this->argument('operation')) {
                case 'init-key':
                    if ($key === '') {
                        throw new \RuntimeException;
                    }
                    $backup->initializeKey($key);
                    $this->info('کلید مستقل ایجاد شد؛ نسخهٔ امن آن را جدا نگهداری کنید. مقدار کلید نمایش داده نمی‌شود.');
                    break;
                case 'create':
                    $connection = DB::connection();
                    if ($connection->getDriverName() !== 'sqlite') {
                        $this->error('این نسخه فقط SQLite را پشتیبانی می‌کند؛ برای MySQL هنوز بکاپ اجرا نمی‌شود.');

                        return self::FAILURE;
                    }
                    $file = $backup->create($connection->getPdo(), $key, $directory);
                    $backup->verify($file, $key, $directory);
                    $this->info('بکاپ رمز‌شده ساخته شد و آزمون بازیابی دیتابیس موفق بود.');
                    $this->line(basename($file));
                    break;
                case 'verify':
                    $backup->verify((string) $this->option('file'), $key, $directory);
                    $this->info('رمزگشایی و سلامت دیتابیس در فضای موقت تأیید شد؛ دیتابیس اصلی تغییر نکرد.');
                    break;
                default:
                    $this->error('عملیات باید init-key، create یا verify باشد.');

                    return self::INVALID;
            }

            return self::SUCCESS;
        } catch (Throwable) {
            $this->error('عملیات بکاپ ناموفق بود. تنظیم مسیر خصوصی، کلید مستقل، فضای دیسک، سقف حافظه و سلامت فایل را بررسی کنید. هیچ بازیابی روی دیتابیس اصلی انجام نشد.');

            return self::FAILURE;
        }
    }
}
