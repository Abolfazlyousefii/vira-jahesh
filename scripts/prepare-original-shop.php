<?php

// Extract the user-supplied application privately without running its installer or scripts.
declare(strict_types=1);

$source = $argv[1] ?? '';
$target = dirname(__DIR__).'/storage/app/private/original-shop-1.19.8';
if (! is_file($source) || is_dir($target)) {
    throw new RuntimeException('Archive missing or destination already exists.');
}
$outer = new ZipArchive;
if ($outer->open($source) !== true) {
    throw new RuntimeException('Cannot open archive.');
}
$bytes = $outer->getFromName('main-1.19.8/script/webapp-v1.19.8.zip');
$outer->close();
if (! is_string($bytes) || hash('sha256', $bytes) !== '78522a3f89a6ac709249f3bdd2ec5ff45801adf60a3f1b2050d47159db50f37e') {
    throw new RuntimeException('Unexpected source archive.');
}
$temp = tempnam(sys_get_temp_dir(), 'vira-original-');
file_put_contents($temp, $bytes);
$zip = new ZipArchive;
$zip->open($temp);
for ($i = 0; $i < $zip->numFiles; $i++) {
    $name = $zip->getNameIndex($i);
    $zip->getExternalAttributesIndex($i, $system, $attributes);
    if (preg_match('~(^/|\\\\|(^|/)\.\.(/|$)|:|[\x00-\x1f])~', $name) || (($attributes >> 16) & 0170000) === 0120000) {
        throw new RuntimeException('Unsafe archive path.');
    }
}
mkdir($target, 0700, true);
$count = 0;
for ($i = 0; $i < $zip->numFiles; $i++) {
    $name = $zip->getNameIndex($i);
    if (str_ends_with($name, '/') || $name === '.env' || str_starts_with($name, '.git/')
        || preg_match('~^(storage/(logs|framework/(sessions|views|cache))/|bootstrap/cache/).*[^/]$~', $name)) {
        continue;
    }
    $path = $target.'/'.$name;
    if (! is_dir(dirname($path))) {
        mkdir(dirname($path), 0700, true);
    }
    file_put_contents($path, $zip->getFromIndex($i));
    $count++;
}
$zip->close();
unlink($temp);
foreach (['bootstrap/cache', 'storage/logs', 'storage/framework/sessions', 'storage/framework/views', 'storage/framework/cache/data'] as $directory) {
    if (! is_dir($target.'/'.$directory)) {
        mkdir($target.'/'.$directory, 0700, true);
    }
}
echo "Original application extracted privately: {$count} files. No database or credentials imported.\n";
