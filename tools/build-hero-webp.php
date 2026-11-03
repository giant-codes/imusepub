<?php

/**
 * Builds WebP variants of the two auth hero images.
 *
 * GD is present in ext/ but commented out in php.ini, and dl() is disabled, so
 * run this with: php -d extension=gd tools/build-hero-webp.php
 */
if (! extension_loaded('gd')) {
    fwrite(STDERR, "gd not loaded — run with: php -d extension=gd tools/build-hero-webp.php\n");
    exit(1);
}

$jobs = [
    // desktop / tablet hero (globe scene)
    ['src' => 'public/assets/img/dark-quora-community-globe.png', 'out' => 'public/assets/img/dark-quora-community-globe', 'widths' => [836, 1672]],
    // narrow viewport banner (wide scene), matches the <=760px CSS breakpoint
    ['src' => 'public/assets/img/dark-quora-community-wide.png', 'out' => 'public/assets/img/dark-quora-community-wide', 'widths' => [780, 1560]],
    // landing / member-welcome hero art, rendered at 64-82% width in a 300-390px box
    ['src' => 'public/assets/img/dark-quora-hero.png', 'out' => 'public/assets/img/dark-quora-hero', 'widths' => [1024, 2048]],
    // member sidebar note, a ~250px-wide x 110px box
    ['src' => 'public/assets/img/dark-quora-hero.png', 'out' => 'public/assets/img/dark-quora-sidebar', 'widths' => [560, 1120]],
];

$total = 0;
$count = 0;
foreach ($jobs as $job) {
    $src = imagecreatefrompng($job['src']);
    if ($src === false) {
        fwrite(STDERR, 'cannot read '.$job['src']."\n");
        exit(1);
    }
    $sw = imagesx($src);
    $sh = imagesy($src);

    foreach ($job['widths'] as $width) {
        $height = (int) round($sh * $width / $sw);
        $dst = imagecreatetruecolor($width, $height);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $width, $height, $sw, $sh);

        $file = $job['out'].'-'.$width.'.webp';
        imagewebp($dst, $file, 82);
        imagedestroy($dst);

        $kb = filesize($file) / 1024;
        $total += $kb;
        $count++;
        printf("  %-58s %6.1f KB  (%dx%d)\n", $file, $kb, $width, $height);
    }
    imagedestroy($src);
}

printf("\n  %d files, %.1f KB total\n", $count, $total);
