<?php

/**
 * Compresses the hero PNG fallback in place.
 *
 * The PNG now only serves as a fallback (the <picture> and the CSS image-set both
 * prefer WebP), so 1.26 MB is not worth shipping. Tries progressive strategies and
 * stops at the first under budget, keeping the dimensions unchanged so the
 * width/height attributes and object-fit framing stay valid.
 *
 * Run with: php -d extension=gd tools/compress-hero-png.php
 */
if (! extension_loaded('gd')) {
    fwrite(STDERR, "gd not loaded — run with: php -d extension=gd tools/compress-hero-png.php\n");
    exit(1);
}

$path = 'public/assets/img/dark-quora-hero.png';
$budget = 200 * 1024;

if (! is_file($path)) {
    fwrite(STDERR, "$path missing\n");
    exit(1);
}

$before = filesize($path);
printf("before: %.1f KB (%dx%d)\n", $before / 1024, ...array_slice(getimagesize($path), 0, 2));

$src = imagecreatefrompng($path);
$w = imagesx($src);
$h = imagesy($src);

$attempts = [
    ['label' => 'palette 256, dither', 'colors' => 256, 'level' => 9],
    ['label' => 'palette 128, dither', 'colors' => 128, 'level' => 9],
    ['label' => 'palette 64,  dither', 'colors' => 64, 'level' => 9],
];

$best = null;
foreach ($attempts as $a) {
    $im = imagecreatetruecolor($w, $h);
    imagealphablending($im, false);
    imagesavealpha($im, true);
    imagecopy($im, $src, 0, 0, 0, 0, $w, $h);

    imagetruecolortopalette($im, true, $a['colors']);
    ob_start();
    imagepng($im, null, $a['level']);
    $bytes = ob_get_clean();
    imagedestroy($im);

    printf("  %-22s %8.1f KB\n", $a['label'], strlen($bytes) / 1024);
    if ($best === null || strlen($bytes) < strlen($best['bytes'])) {
        $best = ['bytes' => $bytes, 'label' => $a['label']];
    }
    if (strlen($bytes) <= $budget) {
        break;
    }
}

file_put_contents($path, $best['bytes']);
clearstatcache();
$after = filesize($path);
printf("after : %.1f KB (%.0f%% smaller, strategy: %s)\n", $after / 1024, (1 - $after / $before) * 100, $best['label']);
printf("under 200 KB: %s\n", $after <= $budget ? 'YES' : 'NO');
