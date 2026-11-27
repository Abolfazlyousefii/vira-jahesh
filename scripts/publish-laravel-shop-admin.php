<?php

/** Publish verified static admin assets and a private adapted original head. */
declare(strict_types=1);

$root = dirname(__DIR__);
$stage = $root.'/storage/app/private/legacy-shop-1.19.8';
$output = $root.'/public/legacy-shop-admin';
$compat = $stage.'/compat/admin';
$apply = in_array('--apply', $argv, true);
foreach (array_slice($argv, 1) as $argument) {
    if (str_starts_with($argument, '--stage=')) {
        $stage = substr($argument, 8);
    } elseif (str_starts_with($argument, '--output=')) {
        $output = substr($argument, 9);
    } elseif (str_starts_with($argument, '--compat=')) {
        $compat = substr($argument, 9);
    } elseif ($argument !== '--apply') {
        fwrite(STDERR, "Unknown option.\n");
        exit(2);
    }
}

try {
    $manifest = json_decode(file_get_contents($stage.'/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
    $stageReal = realpath($stage);
    $files = [];
    $master = null;
    foreach ($manifest['files'] as $file) {
        $path = $file['path'];
        $isMaster = $path === 'resources/views/back/layouts/master.blade.php';
        if (! $isMaster && ! str_starts_with($path, 'public/back/')) {
            continue;
        }
        if (! $isMaster && ! in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['css', 'js', 'json', 'map', 'png', 'jpg', 'jpeg', 'gif', 'svg', 'webp', 'ico', 'woff', 'woff2', 'ttf', 'eot', 'otf'], true)) {
            continue;
        }
        $absolute = realpath($stage.'/'.$path);
        if (str_contains($path, '..') || str_contains($path, '\\') || preg_match('/[\x00-\x1f\x7f]/', $path)
            || ! $absolute || ! $stageReal || ! str_starts_with($absolute, $stageReal.DIRECTORY_SEPARATOR)
            || ! is_file($absolute) || is_link($stage.'/'.$path)
            || filesize($absolute) !== $file['size'] || ! hash_equals($file['sha256'], hash_file('sha256', $absolute))) {
            throw new RuntimeException('Invalid staged file.');
        }
        if ($isMaster) {
            $master = file_get_contents($absolute);
        } else {
            $files[] = ['source' => $absolute, 'path' => substr($path, strlen('public/')), 'sha256' => $file['sha256']];
        }
    }
    if ($master === null || $files === [] || ! str_contains($master, '<!-- Scripts -->')) {
        throw new RuntimeException('Original admin layout or assets are missing.');
    }
    echo 'Verified '.count($files)." static admin assets.\n";
    if (! $apply) {
        echo "Dry run; no files written.\n";
        exit(0);
    }
    if (file_exists($output) || file_exists($compat) || is_link($output) || is_link($compat)) {
        throw new RuntimeException('Output exists; refusing to overwrite.');
    }
    mkdir($output, 0700, true);
    mkdir($compat, 0700, true);
    foreach ($files as $file) {
        $target = $output.'/'.$file['path'];
        if (! is_dir(dirname($target))) {
            mkdir(dirname($target), 0700, true);
        }
        if (! copy($file['source'], $target)) {
            throw new RuntimeException('Asset copy failed; publication incomplete.');
        }
    }
    // Retain the original theme head/CSS; no legacy user serialization, routes,
    // updater, authentication, vendor PHP, or custom admin JS is executed.
    $head = substr($master, 0, strpos($master, '<!-- Scripts -->'));
    $head = str_replace(['lang="en"', "asset('back/", "'back.partials.meta'", "'back.partials.global-css'"],
        ['lang="fa" dir="rtl"', "asset('legacy-shop-admin/back/", "'websiteadmin::legacy.meta'", "'websiteadmin::legacy.fonts'"], $head);
    $shell = $head."\n@livewireStyles\n<link rel=\"stylesheet\" href=\"{{ asset('vira-site-admin.css') }}\">\n</head>\n";
    $shell .= "@include('websiteadmin::legacy.body')\n</html>\n";
    file_put_contents($compat.'/shell.blade.php', $shell);
    file_put_contents($output.'/asset-manifest.json', json_encode(['files' => array_map(fn ($file) => array_diff_key($file, ['source' => true]), $files)], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    echo "Admin theme published; adapted shell stays private.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'Admin publication aborted: '.$error->getMessage()."\n");
    exit(1);
}
