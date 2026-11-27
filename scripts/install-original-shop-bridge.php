<?php

declare(strict_types=1);

$private = dirname(__DIR__).'/storage/app/private';
$runtime = $private.'/original-shop-1.19.8';
$bridge = $private.'/original-shop-bridge';
foreach (['tickets', 'leases'] as $directory) {
    if (! is_dir($bridge.'/'.$directory)) {
        mkdir($bridge.'/'.$directory, 0700, true);
    }
}
if (! is_file($bridge.'/secret')) {
    file_put_contents($bridge.'/secret', bin2hex(random_bytes(32)));
}
copy(__DIR__.'/original-shop/ViraBridgeGate.php', $runtime.'/app/Http/Middleware/ViraBridgeGate.php');
copy(__DIR__.'/original-shop/bridge-routes.php', $runtime.'/routes/vira-bridge.php');
copy(__DIR__.'/original-shop/vira-return.blade.php', $runtime.'/resources/views/back/partials/vira-return.blade.php');
$layout = $runtime.'/resources/views/back/layouts/master.blade.php';
$layoutText = file_get_contents($layout);
if (! str_contains($layoutText, "@include('back.partials.vira-return')")) {
    file_put_contents($layout, str_replace('</body>', "@include('back.partials.vira-return')\n</body>", $layoutText));
}
$routes = $runtime.'/routes/web.php';
$text = file_get_contents($routes);
if (! str_contains($text, "require __DIR__.'/vira-bridge.php'")) {
    file_put_contents($routes, $text."\nrequire __DIR__.'/vira-bridge.php';\n");
}
$kernel = $runtime.'/app/Http/Kernel.php';
$text = file_get_contents($kernel);
if (! str_contains($text, 'ViraBridgeGate::class')) {
    $text = str_replace('\\App\\Http\\Middleware\\Viewer::class,', '\\App\\Http\\Middleware\\Viewer::class,'."\n            ".'\\App\\Http\\Middleware\\ViraBridgeGate::class,', $text);
    file_put_contents($kernel, $text);
}
echo "Original shop authentication adapter installed. Original settings controllers/views unmodified.\n";
