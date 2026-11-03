<?php

/**
 * Re-encodes the header wordmark in place at a size that matches how it is actually
 * displayed (34px in the header, 44px on the auth pages), keeping the alpha channel.
 *
 * The source PNG is 2172x435 / ~725 KB and is requested on every page. At 2x the
 * largest display size it is ~36 KB with no visible difference.
 *
 * Run: php -d extension=gd tools/optimise-brand-images.php
 */
if (! extension_loaded('gd')) {
    fwrite(STDERR, "gd not loaded — run with: php -d extension=gd tools/optimise-brand-images.php\n");
    exit(1);
}

$targets = [
    'public/assets/img/dark-quora-logo.png' => 96,   // height in px (2x the 44px auth slot)
    'public/assets/img/dark-quora-mark.png' => 112,  // 2x the 56px activity-toast avatar
];

foreach ($targets as $path => $height) {
    if (! is_file($path)) {
        fwrite(STDERR, "missing: $path\n");
        continue;
    }
    $before = filesize($path);
    $src = imagecreatefrompng($path);
    $sw = imagesx($src);
    $sh = imagesy($src);
    if ($sh <= $height) {
        printf("%-42s already %dx%d, left alone\n", basename($path), $sw, $sh);
        imagedestroy($src);
        continue;
    }
    $width = (int) round($sw * ($height / $sh));
    $dst = imagecreatetruecolor($width, $height);
    imagealphablending($dst, false);
    imagesavealpha($dst, true);
    imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $width, $height, $sw, $sh);
    imagepng($dst, $path, 9);
    imagedestroy($src);
    imagedestroy($dst);
    clearstatcache();

    // Confirm the alpha channel survived the re-encode.
    $head = (string) file_get_contents($path, false, null, 24, 2);

    printf("%-42s %dx%d  %.1f KB -> %.1f KB  colourType=%d\n", basename($path), $width, $height, $before / 1024, filesize($path) / 1024, ord($head[1]));
}
