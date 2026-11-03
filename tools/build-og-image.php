<?php

/**
 * Builds the static 1200x630 social card used for og:image / twitter:image.
 *
 * The previous value was an SVG, which several scrapers still ignore. Per-thread
 * generation is possible but needs GD enabled in php.ini (it is not, and dl() is
 * disabled), so this is a build-time static card for every page.
 *
 * Run with: php -d extension=gd tools/build-og-image.php
 */
if (! extension_loaded('gd')) {
    fwrite(STDERR, "gd not loaded — run with: php -d extension=gd tools/build-og-image.php\n");
    exit(1);
}

const W = 1200;
const H = 630;

$out = 'public/assets/img/og-default.jpg';
$src = 'public/assets/img/dark-quora-community-globe.png';

$card = imagecreatetruecolor(W, H);
imagealphablending($card, true);
imagesavealpha($card, true);

// Base wash, so the card still works if the art is missing.
imagefilledrectangle($card, 0, 0, W, H, imagecolorallocate($card, 3, 10, 7));

if (is_file($src)) {
    $art = imagecreatefrompng($src);
    $sw = imagesx($art);
    $sh = imagesy($art);

    // Scale to cover, then centre-crop.
    $scale = max(W / $sw, H / $sh);
    $dw = (int) round($sw * $scale);
    $dh = (int) round($sh * $scale);
    imagecopyresampled($card, $art, (int) ((W - $dw) / 2), (int) ((H - $dh) / 2), 0, 0, $dw, $dh, $sw, $sh);
    imagedestroy($art);

    // Darken so text stays legible.
    $shade = imagecolorallocatealpha($card, 2, 8, 5, 45);
    imagefilledrectangle($card, 0, 0, W, H, $shade);
}

// Brand text, only if a usable TTF is available.
$font = null;
foreach (['C:/Windows/Fonts/arialbd.ttf', 'C:/Windows/Fonts/segoeuib.ttf', 'C:/Windows/Fonts/arial.ttf'] as $candidate) {
    if (is_file($candidate)) { $font = $candidate; break; }
}

if ($font !== null) {
    $white = imagecolorallocate($card, 255, 255, 255);
    $green = imagecolorallocate($card, 57, 229, 154);
    imagettftext($card, 58, 0, 70, 300, $white, $font, 'Dark Quora');
    imagettftext($card, 26, 0, 74, 360, $green, $font, 'Questions, research and practical answers');
    imagettftext($card, 22, 0, 74, 404, $green, $font, 'from the darknet community');
}

imagejpeg($card, $out, 86);
imagedestroy($card);

clearstatcache();
printf("%s  %dx%d  %.1f KB\n", $out, W, H, filesize($out) / 1024);
