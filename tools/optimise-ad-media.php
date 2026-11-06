<?php

declare(strict_types=1);

/**
 * Back-fill light WebP siblings for existing marketplace ad creatives.
 *
 * Ad uploads now auto-generate an animated WebP (served first) and a still WebP (reduced
 * motion) from the uploaded GIF. Creatives uploaded before that simply have no sibling, so this
 * tool walks them and fills the gap with the same converter. Safe to rerun: a creative that
 * already has a webp_path is skipped unless --force is passed.
 *
 * Usage: C:/xampp/php/php.exe tools/optimise-ad-media.php [--dry] [--force]
 */

require __DIR__.'/../vendor/autoload.php';

use App\Services\MarketplaceAdWebp;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

$root = dirname(__DIR__);
foreach (['LOCALAPPDATA' => 'C:/Users/kikom/AppData/Local', 'APP_CONFIG_CACHE' => $root.'/bootstrap/cache/config.php'] as $k => $v) {
    putenv($k.'='.$v);
    $_ENV[$k] = $v;
    $_SERVER[$k] = $v;
}
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$dry = in_array('--dry', $argv, true);
$force = in_array('--force', $argv, true);

$converter = app(MarketplaceAdWebp::class);
echo 'animated driver: ', $converter->animatedDriver() ?? 'none', PHP_EOL;
echo 'still writer (gd): ', $converter->stillAvailable() ? 'yes' : 'no', PHP_EOL;
if ($converter->animatedDriver() === null && ! $converter->stillAvailable()) {
    echo "No converter found. Enable the PHP gd extension (uncomment extension=gd in php.ini),\n";
    echo "and/or install cwebp or ffmpeg, then rerun. Nothing is changed without one.\n";
}

$disk = Storage::disk('local');
$rows = DB::table('marketplace_ad_creatives')->orderBy('id')->get();
$processed = 0;
$skipped = 0;
$gifTotal = 0;
$webpTotal = 0;

foreach ($rows as $row) {
    if (! $row->gif_path || ! $disk->exists($row->gif_path)) {
        $skipped++;
        continue;
    }
    if (strtolower(pathinfo($row->gif_path, PATHINFO_EXTENSION)) !== 'gif') {
        $skipped++;
        continue;
    }
    if (! $force && ($row->webp_path ?? null)) {
        $skipped++;
        continue;
    }

    $gifAbs = $disk->path($row->gif_path);
    $gifBytes = (int) filesize($gifAbs);
    $gifTotal += $gifBytes;

    $webpRel = null;
    $webpBytes = 0;
    $stillRel = $row->still_path ?? null;

    if ($converter->animatedDriver() !== null) {
        $candidate = 'marketplace-ads/'.Str::uuid().'.webp';
        $candidateAbs = $disk->path($candidate);
        if (! $dry && $converter->writeAnimated($gifAbs, $candidateAbs) && $converter->smallerThan($candidateAbs, $gifAbs)) {
            $webpRel = $candidate;
            $webpBytes = (int) filesize($candidateAbs);
        }
    }
    if ($dry && $webpRel === null) {
        $webpBytes = $gifBytes;
    }

    if ($converter->stillAvailable() && ! $stillRel) {
        $candidate = 'marketplace-ads/'.Str::uuid().'.webp';
        $candidateAbs = $disk->path($candidate);
        if (! $dry && $converter->writeStill($gifAbs, $candidateAbs)) {
            $stillRel = $candidate;
        }
    }

    $webpTotal += $webpBytes;
    $processed++;
    printf("ad #%d %-40s gif=%7d webp=%7d (%3.0f%% saved)%s\n",
        $row->id, Str::limit((string) $row->name, 38, ''), $gifBytes, $webpBytes,
        $gifBytes > 0 ? 100 * (1 - $webpBytes / $gifBytes) : 0,
        $stillRel ? ' +still' : '');

    if (! $dry) {
        DB::table('marketplace_ad_creatives')->where('id', $row->id)->update([
            'webp_path' => $webpRel ?? $row->webp_path,
            'webp_bytes' => $webpBytes,
            'still_path' => $stillRel,
            'updated_at' => now(),
        ]);
    }
}

printf("%s ads=%d skipped=%d gif_bytes=%d webp_bytes=%d\n",
    $dry ? '[dry]' : '[done]', $processed, $skipped, $gifTotal, $webpTotal);
