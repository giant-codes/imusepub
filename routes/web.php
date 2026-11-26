<?php
use App\Http\Controllers\AuthController;
use App\Http\Controllers\SocialAuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\TelegramController;
use Illuminate\Support\Facades\Route;

Route::get('/_tick/status', [\App\Http\Controllers\TickController::class, 'status'])
    ->withoutMiddleware('web')->name('tick.status');
Route::get('/_tick/{secret}', \App\Http\Controllers\TickController::class)->name('tick');
Route::get('/', [\App\Http\Controllers\QuesviController::class, 'index'])->name('root');
Route::get('downloads/imusepub.mobileconfig', static function () {
    $iconPath = public_path('assets/img/apple-touch-icon.png');
    abort_unless(is_file($iconPath), 500, 'The iMusePub profile icon is unavailable.');

    $icon = chunk_split(base64_encode((string) file_get_contents($iconPath)), 68, "\n");
    $profileUuid = '7F8E90F7-62C0-4E59-9D45-E3A84B8AD4D1';
    $webClipUuid = 'F1C2BC04-704E-4E55-AD2B-1A08EA3F13BE';
    $webClipUrl = app_url();

    $xml = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<!DOCTYPE plist PUBLIC "-//Apple//DTD PLIST 1.0//EN" "http://www.apple.com/DTDs/PropertyList-1.0.dtd">
<plist version="1.0">
<dict>
    <key>PayloadContent</key>
    <array>
        <dict>
            <key>FullScreen</key><true/>
            <key>Icon</key><data>
{$icon}            </data>
            <key>IgnoreManifestScope</key><true/>
            <key>IsRemovable</key><true/>
            <key>Label</key><string>iMusePub</string>
            <key>PayloadDescription</key><string>Add iMusePub to your Home Screen.</string>
            <key>PayloadDisplayName</key><string>iMusePub</string>
            <key>PayloadIdentifier</key><string>com.imusepub.webclip.v1</string>
            <key>PayloadType</key><string>com.apple.webClip.managed</string>
            <key>PayloadUUID</key><string>{$webClipUuid}</string>
            <key>PayloadVersion</key><integer>1</integer>
            <key>Precomposed</key><true/>
            <key>URL</key><string>{$webClipUrl}</string>
        </dict>
    </array>
    <key>PayloadDescription</key><string>Install the iMusePub Home Screen shortcut.</string>
    <key>PayloadDisplayName</key><string>iMusePub</string>
    <key>PayloadIdentifier</key><string>com.imusepub.profile.webclip.v1</string>
    <key>PayloadOrganization</key><string>iMusePub</string>
    <key>PayloadType</key><string>Configuration</string>
    <key>PayloadUUID</key><string>{$profileUuid}</string>
    <key>PayloadVersion</key><integer>1</integer>
</dict>
</plist>
XML;

    return response($xml, 200, [
        'Content-Type' => 'application/x-apple-aspen-config; charset=utf-8',
        'Content-Disposition' => 'attachment; filename="iMusePub.mobileconfig"',
        'Cache-Control' => 'no-store, max-age=0',
        'X-Content-Type-Options' => 'nosniff',
    ]);
})->name('install.imusepub.ios');
require __DIR__.'/admin.php';
require __DIR__.'/quesvi.php';
Route::middleware('guest')->group(function () {
    Route::get('auth/{provider}/{mode}', [SocialAuthController::class, 'redirect'])
        ->whereIn('provider', ['google', 'github', 'telegram'])->whereIn('mode', ['login', 'signup'])
        ->middleware('throttle:20,1')->name('social.redirect');
    Route::get('auth/{provider}/callback', [SocialAuthController::class, 'callback'])
        ->whereIn('provider', ['google', 'github', 'telegram'])
        ->middleware('throttle:20,1')->name('social.callback');
    Route::get('login', [AuthController::class, 'loginForm'])->name('login');
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:15,1');
    Route::get('signup', [AuthController::class, 'signupForm'])->name('register');
    Route::post('signup', [AuthController::class, 'signup'])->middleware('throttle:6,1');
});
Route::get('forgot', [AuthController::class, 'forgotForm'])->name('password.request');
Route::post('forgot', [AuthController::class, 'forgot'])->middleware('throttle:6,1');
Route::get('reset', [AuthController::class, 'resetForm'])->name('password.reset');
Route::post('reset', [AuthController::class, 'reset'])->middleware('throttle:6,1');
Route::get('verify', [AuthController::class, 'verify'])->name('verification.verify');
Route::post('logout', [AuthController::class, 'logout'])->name('logout');
Route::middleware(['auth', 'member.session'])->group(function () {
    Route::get('resend-verification', [AuthController::class, 'verificationForm'])->name('verification.notice');
    Route::post('resend-verification', [AuthController::class, 'resendVerification'])->middleware('throttle:3,1');
});
Route::middleware(['auth', 'member.session', 'member.verified'])->group(function () {
    Route::match(['get', 'post'], 'dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('home', function (\Illuminate\Http\Request $request) {
        $query = $request->getQueryString();

        return redirect(app_url('dashboard'.($query ? '?'.$query : '')));
    })->name('home.legacy');
    Route::post('home', [DashboardController::class, 'index'])->name('home.post');
    require __DIR__.'/dashboard.php';
    require __DIR__.'/content.php';
    require __DIR__.'/communities.php';
    require __DIR__.'/qa-write.php';
});
require __DIR__.'/qa-public.php';
Route::post('webhooks/telegram', [TelegramController::class, 'webhook'])->name('telegram.webhook');

// Question permalinks live at the site root, e.g. /what-is-a-drop. Registered last so
// every named route above wins; /q/{id}/{slug} stays alive as a 301 into these.
Route::get('{slug}', [\App\Http\Controllers\QuesviController::class, 'showBySlug'])
    ->where('slug', '[A-Za-z0-9\-]+')->name('questions.slug');
