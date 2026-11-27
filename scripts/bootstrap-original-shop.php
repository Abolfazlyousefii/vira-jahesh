<?php

declare(strict_types=1);
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;

$root = dirname(__DIR__).'/storage/app/private/original-shop-1.19.8';
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (config('database.connections.mysql.database') !== 'vira_original_shop' || (int) config('database.connections.mysql.port') !== 3318) {
    throw new RuntimeException('Refusing to initialize an unexpected database.');
}
if (User::count() > 0) {
    throw new RuntimeException('Already initialized.');
}
foreach (['ProvinceSeeder', 'CitySeeder', 'PermissionSeeder', 'RoleSeeder'] as $seeder) {
    Artisan::call('db:seed', ['--class' => 'Database\\Seeders\\'.$seeder, '--force' => true]);
}
User::withoutEvents(fn () => User::create([
    'first_name' => 'مدیریت', 'last_name' => 'ویرا', 'username' => 'vira-internal-bootstrap',
    'password' => Hash::make(bin2hex(random_bytes(40))),
    'level' => 'creator', 'verified_at' => now(),
]));
file_put_contents($root.'/storage/installed', 'Local original-script installation');
Artisan::call('theme:config');
option_update('info_site_title', 'ویرا');
option_update('app_debug_mode', 'off');
echo "Original application initialized with original geography and permission seeders; no demo products or transactions.\n";
