<?php

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\AdminAccount;
use App\Services\AdminSettings;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

$fail = 0;
$pass = 0;
function ok(bool $cond, string $label): void
{
    global $fail, $pass;
    if ($cond) { $pass++; echo "  PASS  $label\n"; } else { $fail++; echo "  FAIL  $label\n"; }
}

$settings = app(AdminSettings::class);
$values = $settings->mailValues();

echo "== stored settings ==\n";
foreach ($values as $key => $value) {
    echo '  '.$key.' = '.($key === 'smtp_password' ? '(hidden, len '.strlen($value).')' : $value)."\n";
}

echo "== defaults / persistence ==\n";
ok($values['sender_email'] === 'info@darkquora.com', 'default sender email is info@darkquora.com');
ok($values['smtp_username'] === 'info@darkquora.com', 'default SMTP username is info@darkquora.com');
ok($values['smtp_password'] === 'Asiat@2904', 'default SMTP password matches');
ok($values['smtp_host'] === 'smtp.hostinger.com', 'default host is Hostinger');
ok($values['smtp_port'] === '587', 'default port is 587');
ok($values['smtp_encryption'] === 'tls', 'default encryption is tls');
ok(DB::table('quesvi_admin_settings')->where('setting_key', 'smtp_password')->where('encrypted', 1)->exists(), 'password stored encrypted in the database');
ok($settings->get('smtp_password') === 'Asiat@2904', 'password decrypts through the settings service');

echo "== applied runtime mail config ==\n";
$settings->applyMailConfig();
$checks = [
    'mail.default' => 'smtp',
    'mail.mailers.smtp.host' => 'smtp.hostinger.com',
    'mail.mailers.smtp.port' => 587,
    'mail.mailers.smtp.scheme' => 'smtp',
    'mail.mailers.smtp.auto_tls' => true,
    'mail.mailers.smtp.username' => 'info@darkquora.com',
    'mail.mailers.smtp.password' => 'Asiat@2904',
    'mail.mailers.smtp.timeout' => 30,
    'mail.from.address' => 'info@darkquora.com',
    'mail.from.name' => 'Dark Quora',
];
foreach ($checks as $key => $expected) {
    ok(config($key) === $expected, $key.' = '.var_export(config($key), true));
}

echo "== admin settings page renders ==\n";
Auth::guard('admin')->setUser(AdminAccount::find(1));
app('view')->share('errors', new Illuminate\Support\ViewErrorBag);
try {
    $html = app(App\Http\Controllers\AdminSettingsController::class)->email($settings)->render();
    ok(str_contains($html, 'value="info@darkquora.com"'), 'form is pre-filled with the site email');
    ok(str_contains($html, 'value="smtp.hostinger.com"'), 'form is pre-filled with the Hostinger host');
    ok(str_contains($html, 'Configured — leave blank to keep current'), 'password is shown as configured');
} catch (Throwable $e) {
    ok(false, 'page render threw: '.$e->getMessage());
}

echo "== live SMTP delivery attempt ==\n";
try {
    Mail::raw("Dark Quora SMTP check at ".now()->toDateTimeString(), function ($message) {
        $message->to('kikomekohuzairu@gmail.com')->subject('Dark Quora SMTP settings check');
    });
    echo "  PASS  live send handed to smtp.hostinger.com\n";
    $pass++;
} catch (Throwable $e) {
    echo '  FAIL  live send: '.get_class($e).': '.$e->getMessage()."\n";
    $fail++;
}

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
