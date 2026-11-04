<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

$root = dirname(__DIR__);
foreach (['LOCALAPPDATA' => 'C:/Users/kikom/AppData/Local', 'APP_CONFIG_CACHE' => $root.'/bootstrap/cache/config.php'] as $k => $v) {
    putenv($k.'='.$v);
    $_ENV[$k] = $v;
    $_SERVER[$k] = $v;
}
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

echo 'questions=', DB::table('questions')->count(), PHP_EOL;
echo 'verified_at_set=', DB::table('questions')->whereNotNull('verified_at')->count(), PHP_EOL;
echo 'verification_rows=', DB::table('question_verifications')->count(), PHP_EOL;
echo 'has_verify_score_col=', Schema::hasColumn('questions', 'verify_score') ? 'yes' : 'no', PHP_EOL;
$st = DB::table('questions')->selectRaw('MIN(verify_score) mn, MAX(verify_score) mx, ROUND(AVG(verify_score),2) avg, COUNT(verify_score) c')->first();
echo 'score min=', $st->mn, ' max=', $st->mx, ' avg=', $st->avg, ' scored=', $st->c, PHP_EOL;
$dist = DB::table('questions')->selectRaw('verify_score s, COUNT(*) c')->groupBy('verify_score')->orderBy('verify_score')->get();
echo 'distribution: ', $dist->map(fn ($r) => $r->s.'=>'.$r->c)->implode(' '), PHP_EOL;
echo 'verified_at_10=', DB::table('questions')->whereNotNull('verified_at')->where('verify_score', 10)->count(), PHP_EOL;
