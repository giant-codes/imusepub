<?php

/**
 * Builds brand images from the transparent logo files in public/assets/img:
 *   imusepub-mark-transparent.png -> all 1:1 assets
 *   imusepub-logo.png -> the transparent rectangular wordmark
 *
 * Run: php -d extension=gd tools/build-brand-assets.php
 */
if (! extension_loaded('gd')) {
    fwrite(STDERR, "gd not loaded — run with: php -d extension=gd tools/build-brand-assets.php\n");
    exit(1);
}

$square = $argv[1] ?? 'public/assets/img/imusepub-mark-transparent.png';
$rectangle = $argv[2] ?? 'public/assets/img/imusepub-logo.png';
foreach ([$square, $rectangle] as $source) {
    if (! is_file($source)) {
        fwrite(STDERR, "missing source: $source\n");
        exit(1);
    }
}

$imgDir = 'public/assets/img';
$written = [];

function load(string $path): GdImage
{
    $bytes = @file_get_contents($path);
    $im = $bytes === false ? false : @imagecreatefromstring($bytes);
    if (! $im) { fwrite(STDERR, "cannot decode $path\n"); exit(1); }

    return $im;
}

/** Content bounding box, ignoring transparent pixels when present. */
function contentBox(GdImage $im): array
{
    $w = imagesx($im);
    $h = imagesy($im);
    $corner = imagecolorat($im, 0, 0);
    $cornerAlpha = ($corner >> 24) & 127;
    $br = ($corner >> 16) & 255;
    $bgc = ($corner >> 8) & 255;
    $bb = $corner & 255;
    $minX = $w; $minY = $h; $maxX = -1; $maxY = -1;
    for ($y = 0; $y < $h; $y++) {
        for ($x = 0; $x < $w; $x++) {
            $c = imagecolorat($im, $x, $y);
            $alpha = ($c >> 24) & 127;
            $visible = $alpha < 120 && ($cornerAlpha >= 120 || abs((($c >> 16) & 255) - $br) + abs((($c >> 8) & 255) - $bgc) + abs(($c & 255) - $bb) > 36);
            if ($visible) {
                if ($x < $minX) { $minX = $x; }
                if ($x > $maxX) { $maxX = $x; }
                if ($y < $minY) { $minY = $y; }
                if ($y > $maxY) { $maxY = $y; }
            }
        }
    }

    return $maxX < 0 ? [0, 0, $w, $h] : [$minX, $minY, $maxX - $minX + 1, $maxY - $minY + 1];
}

function canvas(int $w, int $h, int $r = 0, int $g = 0, int $b = 0): GdImage
{
    $im = imagecreatetruecolor($w, $h);
    imagealphablending($im, false);
    imagesavealpha($im, true);
    imagefill($im, 0, 0, imagecolorallocatealpha($im, $r, $g, $b, 127));

    return $im;
}

/** Scale a source region into a destination rect, cover-cropped or fitted. */
function place(GdImage $dst, GdImage $src, array $box, int $dx, int $dy, int $dw, int $dh, bool $cover = true): void
{
    imagealphablending($dst, false);
    imagesavealpha($dst, true);
    imagealphablending($src, false);
    imagesavealpha($src, true);
    [$sx, $sy, $sw, $sh] = $box;
    $scale = $cover ? max($dw / $sw, $dh / $sh) : min($dw / $sw, $dh / $sh);
    $tw = (int) round($sw * $scale);
    $th = (int) round($sh * $scale);
    imagecopyresampled($dst, $src, $dx + (int) (($dw - $tw) / 2), $dy + (int) (($dh - $th) / 2), $sx, $sy, $tw, $th, $sw, $sh);
}

function savePng(GdImage $im, string $path): void
{
    global $written;
    imagepng($im, $path, 8);
    $written[] = [$path, imagesx($im).'x'.imagesy($im), filesize($path)];
}

function saveJpg(GdImage $im, string $path, int $quality = 88): void
{
    global $written;
    imagejpeg($im, $path, $quality);
    $written[] = [$path, imagesx($im).'x'.imagesy($im), filesize($path)];
}

/** $pngs is [size => path]. Multi-resolution ICO with PNG payloads (Vista+). */
function writeIco(string $target, array $pngs): void
{
    global $written;
    ksort($pngs);
    $header = pack('vvv', 0, 1, count($pngs));
    $dir = '';
    $blob = '';
    $offset = 6 + count($pngs) * 16;
    foreach ($pngs as $size => $path) {
        $bytes = (string) file_get_contents($path);
        $dim = $size >= 256 ? 0 : $size;
        $dir .= pack('CCCCvvVV', $dim, $dim, 0, 0, 1, 32, strlen($bytes), $offset);
        $offset += strlen($bytes);
        $blob .= $bytes;
    }
    file_put_contents($target, $header.$dir.$blob);
    $written[] = [$target, implode('/', array_keys($pngs)), filesize($target)];
}

foreach (['public/assets/img', 'public/assets'] as $dir) {
    if (! is_dir($dir)) { mkdir($dir, 0755, true); }
}

$sq = load($square);
$sqBox = contentBox($sq);
$rec = load($rectangle);
$recBox = contentBox($rec);
// Trim the square to its shorter side so the mark stays centred and 1:1.
$side = min($sqBox[2], $sqBox[3]);
$sqBox = [$sqBox[0] + (int) (($sqBox[2] - $side) / 2), $sqBox[1] + (int) (($sqBox[3] - $side) / 2), $side, $side];
echo "square content: {$sqBox[2]}x{$sqBox[3]}   rectangle content: {$recBox[2]}x{$recBox[3]}\n";

/** Square icon, optionally inset inside a safe area (for maskable). */
function squareIcon(GdImage $src, array $box, int $size, float $fill = 1.0): GdImage
{
    $im = canvas($size, $size);
    $inner = (int) round($size * $fill);
    place($im, $src, $box, (int) (($size - $inner) / 2), (int) (($size - $inner) / 2), $inner, $inner, false);

    return $im;
}

// ---- 1:1 assets -----------------------------------------------------------------
$icoPngs = [];
foreach ([16, 32, 48, 96] as $size) {
    $icon = squareIcon($sq, $sqBox, $size);
    savePng($icon, "public/assets/img/favicon-{$size}x{$size}.png");
    if ($size <= 48) { $icoPngs[$size] = "public/assets/img/favicon-{$size}x{$size}.png"; }
    imagedestroy($icon);
}
writeIco('public/favicon.ico', $icoPngs);

foreach ([[180, 'apple-touch-icon.png', 1.0], [192, 'android-chrome-192x192.png', 1.0], [512, 'android-chrome-512x512.png', 1.0], [512, 'maskable-512x512.png', 0.78], [320, 'ios.png', 1.0], [480, 'android.png', 1.0]] as [$size, $name, $fill]) {
    $icon = squareIcon($sq, $sqBox, $size, $fill);
    savePng($icon, "public/assets/img/$name");
    imagedestroy($icon);
}

// ---- transparent rectangular logo and social card -------------------------------
$logoHeight = 108;
$logoWidth = (int) round($recBox[2] * ($logoHeight / $recBox[3]));
$logo = canvas($logoWidth, $logoHeight);
place($logo, $rec, $recBox, 0, 0, $logoWidth, $logoHeight, false);
savePng($logo, 'public/assets/img/imusepub-logo.png');
imagedestroy($logo);

$ogLogoWidth = 1040;
$ogLogoHeight = (int) round($recBox[3] * ($ogLogoWidth / $recBox[2]));
$og = canvas(1200, 630);
place($og, $rec, $recBox, (int) ((1200 - $ogLogoWidth) / 2), 172, $ogLogoWidth, $ogLogoHeight, false);

$font = null;
foreach (['C:/Windows/Fonts/arialbd.ttf', 'C:/Windows/Fonts/segoeuib.ttf', 'C:/Windows/Fonts/arial.ttf'] as $candidate) {
    if (is_file($candidate)) { $font = $candidate; break; }
}
if ($font !== null) {
    imagefilledrectangle($og, 300, 424, 900, 426, imagecolorallocate($og, 53, 245, 138));
    $white = imagecolorallocate($og, 240, 246, 242);
    $green = imagecolorallocate($og, 57, 229, 154);
    foreach ([['Dark web literacy, privacy and cybersecurity.', 500, $white], ['Research, context and fraud prevention.', 548, $green]] as [$line, $y, $color]) {
        $box = imagettfbbox(32, 0, $font, $line);
        imagettftext($og, 32, 0, (int) ((1200 - ($box[2] - $box[0])) / 2), $y, $color, $font, $line);
    }
}
saveJpg($og, 'public/assets/img/og-default.jpg', 88);
imagedestroy($og);

imagedestroy($sq);
imagedestroy($rec);

// ---- PWA manifest ---------------------------------------------------------------
file_put_contents('public/assets/img/site.webmanifest', json_encode([
    'name' => 'iMusePub',
    'short_name' => 'iMusePub',
    'description' => 'Community discussions on dark web literacy, privacy, cybersecurity, cryptocurrency security and fraud prevention.',
    'start_url' => '../../',
    'scope' => '../../',
    'display' => 'standalone',
    'background_color' => '#050806',
    'theme_color' => '#000000',
    'icons' => [
        ['src' => 'android-chrome-192x192.png?v=imusepub-37eb86', 'sizes' => '192x192', 'type' => 'image/png'],
        ['src' => 'android-chrome-512x512.png?v=imusepub-37eb86', 'sizes' => '512x512', 'type' => 'image/png'],
        ['src' => 'maskable-512x512.png?v=imusepub-37eb86', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
    ],
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
$written[] = ['public/assets/img/site.webmanifest', '-', filesize('public/assets/img/site.webmanifest')];

clearstatcache();
foreach ($written as [$path, $dims, $bytes]) {
    printf("%-48s %-12s %7.1f KB\n", $path, $dims, $bytes / 1024);
}
printf("\n%d files written\n", count($written));

