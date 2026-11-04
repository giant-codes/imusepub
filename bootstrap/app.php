<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo(fn () => app_url('login'));
        $middleware->redirectUsersTo(fn () => app_url('dashboard'));
        $middleware->alias([
            'member.verified' => \App\Http\Middleware\EnsureMemberVerified::class,
            'member.session' => \App\Http\Middleware\TrackMemberSession::class,
            'member.writable' => \App\Http\Middleware\EnsureMemberCanWrite::class,
            'admin.auth' => \App\Http\Middleware\EnsureAdminAccess::class,
        ]);
        $middleware->validateCsrfTokens(except: ['webhooks/telegram']);
        // compact-feed.js writes this one from the browser, so it must not be encrypted
        // (Laravel nulls raw cookies it cannot decrypt).
        $middleware->encryptCookies(except: ['dq_compact']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (\Illuminate\Auth\AuthenticationException $error, \Illuminate\Http\Request $request) {
            if (app_json_request($request)) {
                return response()->json(['error'=>'Please sign in to continue.', 'login_url'=>url('/login')], 401);
            }
        });
    })->create();

if (PHP_OS_FAMILY === 'Windows') {
    $app->addAbsoluteCachePathPrefix('C:\\')->addAbsoluteCachePathPrefix('C:/');
}

return $app;
