<?php
declare(strict_types=1);
require __DIR__.'/../vendor/autoload.php';
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
$root = dirname(__DIR__);
foreach (['LOCALAPPDATA' => 'C:/Users/kikom/AppData/Local', 'APP_CONFIG_CACHE' => $root.'/bootstrap/cache/config.php'] as $k => $v) {
    putenv($k.'='.$v); $_ENV[$k] = $v; $_SERVER[$k] = $v;
}
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$tags = ['carding','method','sites','cashout','risk','cloud','bins','3d secure','glossary','definitions',
    'beginners','windows','opsec','identity','tools','web-app','fullz','banks','archive','legal','drops',
    'scams','crypto','bitcoin','privacy','malware','network','security','hardware','linux','web',
    'threat intelligence','ai','forensics','money','markets','community','data','osint','emv','skimming',
    'clones','history','dark web','payments','fraud','checkers','comms','practice','defence','incident','source'];
$miss = [];
foreach (array_unique($tags) as $t) {
    $s = Str::slug($t);
    if (! DB::table('topics')->where('slug', $s)->exists()) { $miss[] = $t.' -> '.$s; }
}
echo 'missing topics: ', count($miss), PHP_EOL;
foreach ($miss as $m) { echo '  MISS ', $m, PHP_EOL; }

echo PHP_EOL, 'users total=', DB::table('users')->count(), PHP_EOL;
echo 'earliest 8 users:', PHP_EOL;
foreach (DB::table('users')->orderBy('id')->limit(8)->get(['id', 'username', 'email', 'created_at', 'email_verified_at']) as $u) {
    echo '  ', $u->id, ' | ', $u->username, ' | ', $u->email, ' | ', $u->created_at, ' | verified=', $u->email_verified_at ?? '-', PHP_EOL;
}
echo 'latest 5 users:', PHP_EOL;
foreach (DB::table('users')->orderByDesc('id')->limit(5)->get(['id', 'username', 'email', 'created_at']) as $u) {
    echo '  ', $u->id, ' | ', $u->username, ' | ', $u->email, ' | ', $u->created_at, PHP_EOL;
}
echo 'user_profile_details countries sample:', PHP_EOL;
foreach (DB::table('user_profile_details')->selectRaw('country_code, COUNT(*) n')->groupBy('country_code')->orderByDesc('n')->limit(12)->get() as $r) {
    echo '  ', $r->country_code, '=', $r->n, PHP_EOL;
}
