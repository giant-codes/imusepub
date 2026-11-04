<?php

declare(strict_types=1);

/**
 * Rephrase spec titles that clash with an existing question slug, so every source post still
 * publishes as its own discussion. Usage: php tools/_diversify_hub_specs.php <spec>
 */

require __DIR__.'/../vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

$root = dirname(__DIR__);
foreach (['LOCALAPPDATA' => 'C:/Users/kikom/AppData/Local', 'APP_CONFIG_CACHE' => $root.'/bootstrap/cache/config.php'] as $k => $v) {
    putenv($k.'='.$v);
    $_ENV[$k] = $v;
    $_SERVER[$k] = $v;
}
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$spec = $argv[1] ?? ($root.'/tools/data/cardinghub-specs.txt');
$taken = [];
foreach (DB::table('questions')->select('slug')->cursor() as $r) {
    $taken[(string) $r->slug] = true;
}

$alt = static function (string $t): ?string {
    $rules = [
        '/^What is the best (.+) carding method\?$/' => 'How does the $1 carding method work?',
        '/^What is the best carding method right now\?$/' => 'What carding method actually works right now?',
        '/^What are the best proxies for carding without getting flagged\?$/' => 'What proxies actually keep a carding session clean?',
        '/^What is the best OTP bot for bypassing 2FA\?$/' => 'Which OTP bot actually gets past 2FA?',
        '/^How do you get a reliable non-VBV card\?$/' => 'Where do you actually get a good non-VBV card?',
        '/^What are the best carding tools and checkers right now\?.*$/' => 'Which carding tools and checkers are worth paying for?',
    ];
    foreach ($rules as $re => $rep) {
        if (preg_match($re, $t) === 1) {
            return preg_replace($re, $rep, $t);
        }
    }

    return null;
};

$lines = file($spec) ?: [];
$out = [];
$changed = 0;
foreach ($lines as $line) {
    $trim = trim($line);
    if ($trim === '' || $trim[0] === '#') {
        $out[] = rtrim($line, "\r\n");
        continue;
    }
    $f = explode('|', $trim);
    $title = $f[1];
    $slug = Str::slug($title);
    if (isset($taken[$slug])) {
        $cand = $alt($title) ?? $title;
        if (Str::slug($cand) === $slug || isset($taken[Str::slug($cand)])) {
            $cand = $title.' in 2026';
        }
        $n = 2;
        while (isset($taken[Str::slug($cand)])) {
            $cand = $title.' ('.$n++ .')';
        }
        $f[1] = $cand;
        $slug = Str::slug($cand);
        $changed++;
    }
    $taken[$slug] = true;
    $out[] = implode('|', $f);
}
file_put_contents($spec, implode("\n", $out)."\n");
echo 'changed=', $changed, PHP_EOL;
