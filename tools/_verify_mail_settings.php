<?php

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\AdminAccount;
use App\Services\AdminSettings;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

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
ok($values['smtp_password'] !== '', 'SMTP password is configured');
ok($values['smtp_host'] === 'smtp.hostinger.com', 'default host is Hostinger');
ok($values['smtp_port'] === '587', 'default port is 587');
ok($values['smtp_encryption'] === 'tls', 'default encryption is tls');
if (! $settings->mailSettingsFromEnvironment() && $settings->get('smtp_password') !== null) {
    ok(DB::table('quesvi_admin_settings')->where('setting_key', 'smtp_password')->where('encrypted', 1)->exists(), 'database password is encrypted');
}

echo "== applied runtime mail config ==\n";
$settings->applyMailConfig();
$checks = [
    'mail.default' => 'smtp',
    'mail.mailers.smtp.host' => 'smtp.hostinger.com',
    'mail.mailers.smtp.port' => 587,
    'mail.mailers.smtp.scheme' => 'smtp',
    'mail.mailers.smtp.username' => 'info@darkquora.com',
    'mail.mailers.smtp.password' => $values['smtp_password'],
    'mail.from.address' => 'info@darkquora.com',
    'mail.from.name' => 'iMusePub',
];
foreach ($checks as $key => $expected) {
    ok(config($key) === $expected, $key.' matches effective settings');
}

echo "== admin settings page renders ==\n";
Auth::guard('admin')->setUser(AdminAccount::find(1));
app('view')->share('errors', new Illuminate\Support\ViewErrorBag);
try {
    $html = app(App\Http\Controllers\AdminSettingsController::class)->email($settings)->render();
    if ($settings->mailSettingsFromEnvironment()) {
        ok(str_contains($html, 'Email settings are managed by the hosting environment.'), 'form reports environment settings');
    } else {
        ok(str_contains($html, 'value="info@darkquora.com"'), 'form shows the site email');
        ok(str_contains($html, 'value="smtp.hostinger.com"'), 'form shows the Hostinger host');
        ok(str_contains($html, 'Configured — leave blank to keep current'), 'password is shown as configured');
    }
} catch (Throwable $e) {
    ok(false, 'page render threw: '.$e->getMessage());
}

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
