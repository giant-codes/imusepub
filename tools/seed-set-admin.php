<?php
// One-off: give the seed runner a known admin password on this environment.
require __DIR__.'/../vendor/autoload.php';
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
$root = dirname(__DIR__);
foreach (['LOCALAPPDATA' => 'C:/Users/kikom/AppData/Local', 'APP_CONFIG_CACHE' => $root.'/bootstrap/cache/config.php'] as $k => $v) {
    putenv($k.'='.$v); $_ENV[$k] = $v; $_SERVER[$k] = $v;
}
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$email = $argv[1] ?? getenv('ADMIN_ACCOUNT') ?: 'kikomekohuzairu@gmail.com';
$password = $argv[2] ?? getenv('ADMIN_PASSWORD') ?: 'DqSeed#2026adm';
$row = DB::table('admin_accounts')->where('email', $email)->first();
if (! $row) { fwrite(STDERR, "no admin row for {$email}\n"); exit(1); }
DB::table('admin_accounts')->where('email', $email)->update([
    'password' => Hash::make($password),
    'password_change_required' => 0,
    'updated_at' => now(),
]);
echo 'admin password set for ', $email, ' on ', $root, PHP_EOL;
