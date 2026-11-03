<?php

$files = ['public/assets/img/dark-quora-community-wide.png', 'public/assets/img/dark-quora-community-globe.png'];

echo 'gd loaded: ' . (extension_loaded('gd') ? 'yes' : 'no') . "\n";
if (! extension_loaded('gd')) {
    echo 'dl() available: ' . (function_exists('dl') ? 'yes' : 'no') . "\n";
    if (function_exists('dl')) {
        echo 'dl(php_gd.dll): ' . var_export(@dl('php_gd.dll'), true) . "\n";
        echo 'gd after dl: ' . (extension_loaded('gd') ? 'yes' : 'no') . "\n";
    }
}
if (extension_loaded('gd')) {
    $info = gd_info();
    echo 'webp support: ' . ($info['WebP Support'] ?? 'unknown') . "\n";
}

foreach ($files as $f) {
    $size = getimagesize($f);
    echo $f . ' => ' . $size[0] . 'x' . $size[1] . '  (' . round(filesize($f) / 1024, 1) . " KB)\n";
}
