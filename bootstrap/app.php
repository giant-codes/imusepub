<?php

use App\Http\Middleware\EnsureAdminAccess;
use App\Http\Middleware\EnsureMemberCanWrite;
use App\Http\Middleware\EnsureMemberVerified;
use App\Http\Middleware\TrackMemberSession;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands([__DIR__.'/../app/Console/Commands'])
    ->withMiddleware(function (Middleware $middleware): void {
        // §1.3: the live site sits behind Cloudflare, so X-Forwarded-Proto / -Host must be
        // honoured or every request looks like plain http from an unknown host.
        $middleware->trustProxies(at: '*', headers: \Illuminate\Http\Request::HEADER_X_FORWARDED_FOR
            | \Illuminate\Http\Request::HEADER_X_FORWARDED_HOST
            | \Illuminate\Http\Request::HEADER_X_FORWARDED_PORT
            | \Illuminate\Http\Request::HEADER_X_FORWARDED_PROTO
            | \Illuminate\Http\Request::HEADER_X_FORWARDED_PREFIX);
        $middleware->redirectGuestsTo(fn () => app_url('login'));
        $middleware->redirectUsersTo(fn () => app_url('dashboard'));
        $middleware->alias([
            'member.verified' => EnsureMemberVerified::class,
            'member.session' => TrackMemberSession::class,
            'member.writable' => EnsureMemberCanWrite::class,
            'admin.auth' => EnsureAdminAccess::class,
        ]);
        $middleware->validateCsrfTokens(except: ['webhooks/telegram']);
        // compact-feed.js writes this one from the browser, so it must not be encrypted
        // (Laravel nulls raw cookies it cannot decrypt).
        $middleware->encryptCookies(except: ['dq_compact']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (AuthenticationException $error, Request $request) {
            if (app_json_request($request)) {
                return response()->json(['error' => 'Please sign in to continue.', 'login_url' => url('/login')], 401);
            }
        });
        $exceptions->render(function (NotFoundHttpException $error, Request $request) {
            $acceptsHtml = str_contains(strtolower($request->header('Accept', '')), 'text/html');
            if (! in_array($request->method(), ['GET', 'HEAD'], true)
                || ! $acceptsHtml
                || app_json_request($request)
                || $request->is('api/*')
                || $request->is('webhooks/*')) {
                return null;
            }

            return redirect()->to(app_url(), 302);
        });
    })->create();

if (PHP_OS_FAMILY === 'Windows') {
    $app->addAbsoluteCachePathPrefix('C:\\')->addAbsoluteCachePathPrefix('C:/');
}

return $app;
