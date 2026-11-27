<?php

declare(strict_types=1);

$private = dirname(__DIR__).'/storage/app/private';
$root = $private.'/original-shop-1.19.8';
if (is_file($root.'/.env')) {
    throw new RuntimeException('Original shop already configured; refusing to overwrite.');
}
$pdo = new PDO('mysql:host=127.0.0.1;port=3318;charset=utf8mb4', 'root', trim(file_get_contents($private.'/original-shop-db-password')), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$password = bin2hex(random_bytes(32));
$pdo->exec('CREATE DATABASE vira_original_shop CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$pdo->exec("CREATE USER 'vira_shop'@'127.0.0.1' IDENTIFIED BY ".$pdo->quote($password));
$pdo->exec("GRANT ALL PRIVILEGES ON vira_original_shop.* TO 'vira_shop'@'127.0.0.1'");
$env = [
    'APP_NAME' => 'ViraOriginalShop', 'APP_ENV' => 'local', 'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
    'APP_DEBUG' => 'false', 'APP_URL' => 'http://127.0.0.1:8029', 'LOG_CHANNEL' => 'single',
    'DB_CONNECTION' => 'mysql', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => '3318',
    'DB_DATABASE' => 'vira_original_shop', 'DB_USERNAME' => 'vira_shop', 'DB_PASSWORD' => $password,
    'CACHE_DRIVER' => 'file', 'SESSION_DRIVER' => 'file', 'SESSION_COOKIE' => 'vira_original_shop_session',
    'QUEUE_CONNECTION' => 'database', 'MAIL_MAILER' => 'log', 'BROADCAST_DRIVER' => 'log',
    'ADMIN_ROUTE_PREFIX' => 'manage',
];
file_put_contents($root.'/.env', implode("\n", array_map(fn ($key, $value) => $key.'='.$value, array_keys($env), array_values($env)))."\n");
echo "Isolated original shop configured. Secrets stored privately; Vira DB untouched.\n";
