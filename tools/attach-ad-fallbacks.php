<?php

declare(strict_types=1);

/**
 * Attach every existing marketplace media file to its owning creative as the reduced-motion
 * fallback, so the <source> in components/marketplace-ad.blade.php has something to point at.
 *
 * Ownership is resolved by the file a creative already references (gif_path), because the
 * storage filename is a fresh Str::uuid() from storePrivate and therefore never equals the
 * creative's public_id. Idempotent: an already-correct fallback_path is left alone.
 *
 * Usage: php tools/attach-ad-fallbacks.php [--execute]
 */

require __DIR__.'/../vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

$root = dirname(__DIR__);
putenv('LOCALAPPDATA=C:/Users/kikom/AppData/Local');
putenv('APP_CONFIG_CACHE='.$root.'/bootstrap/cache/config.php');
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$exec = in_array('--execute', $argv, true);
$all = in_array('--all', $argv, true);
$say = static function (string $l): void { echo $l, PHP_EOL; };

$files = collect(Storage::disk('local')->files('marketplace-ads'))
    ->map(static fn (string $p) => basename($p))
    ->all();
$creatives = DB::table('marketplace_ad_creatives')->select('id', 'public_id', 'gif_path', 'fallback_path')->get();
$say($exec ? 'EXECUTE' : 'DRY');
$say('- media files: '.count($files).' · creatives: '.$creatives->count());

$attached = 0;
$unchanged = 0;
$missingFile = 0;
$skipped = 0;
$referenced = [];
foreach ($creatives as $c) {
    if ($c->fallback_path) { $unchanged++; $referenced[basename($c->fallback_path)] = true; }
    if (! $c->gif_path) { continue; }
    $referenced[basename($c->gif_path)] = true;
}

// A file with no creative pointing at it cannot be resolved by ownership.
$orphans = array_values(array_filter($files, static fn (string $f) => ! isset($referenced[$f])));
$say('- files not referenced by any creative (cannot be matched by filename vs public_id either): '.count($orphans));
foreach ($orphans as $o) { $say('   orphan '.$o); }

foreach ($creatives as $c) {
    if ($c->fallback_path || ! $c->gif_path) { continue; }
    if (! Storage::disk('local')->exists($c->gif_path)) { $missingFile++; continue; }
    // Only the static primaries (the .webp stills) get a fallback by default: pointing a
    // fallback at an animated .gif would not change what a reduced-motion visitor sees, so
    // those wait for a generated static webp. --all sets every creative to its own file.
    $isStatic = strtolower(pathinfo($c->gif_path, PATHINFO_EXTENSION)) === 'webp';
    if (! $all && ! $isStatic) { $skipped++; continue; }
    $say('- creative '.$c->id.' ('.$c->public_id.') '.(($all || $isStatic) ? 'fallback := ' : '').basename($c->gif_path).' ['.($isStatic ? 'static webp' : 'animated gif').']');
    if ($exec) {
        DB::table('marketplace_ad_creatives')->where('id', $c->id)->update(['fallback_path' => $c->gif_path, 'updated_at' => now()]);
    }
    $attached++;
}
$say('- attached: '.$attached.' · skipped (animated primary, needs a generated still): '.$skipped.' · already set: '.$unchanged.' · gif file missing: '.$missingFile);
