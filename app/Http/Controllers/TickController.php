<?php

namespace App\Http\Controllers;

use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Signed tick endpoint: GET /_tick/<secret>.
 *
 * This backs up the host cron. The secret is compared with hash_equals, a 60 second cache window
 * makes a second call inside the minute a no-op, and the publisher runs under flock on the same
 * lock file pubtick.sh uses so a web tick and a cron tick cannot overlap.
 *
 * noindex via X-Robots-Tag; it is not a question/tag/user so the sitemap never lists it.
 */
class TickController extends Controller
{
    private const WINDOW = 60;

    private const CACHE_KEY = 'imusepub:tick';

    /** Must match pubtick.sh's /tmp/imusepub-publish.lock on Linux (sys_get_temp_dir() == /tmp). */
    private function lockFile(): string
    {
        return rtrim(sys_get_temp_dir(), '/\\').DIRECTORY_SEPARATOR.'imusepub-publish.lock';
    }

    public function __invoke(string $secret)
    {
        if (! $this->matchesSecret($secret)) {
            abort(404);
        }

        $headers = [
            'X-Robots-Tag' => 'noindex, nofollow',
            'Cache-Control' => 'no-store, max-age=0',
            'Content-Type' => 'text/plain; charset=utf-8',
        ];

        // Same lock file as pubtick.sh, so a web tick and a cron tick are mutually exclusive.
        $handle = @fopen($this->lockFile(), 'c');
        if ($handle === false) {
            return response("error: cannot open lockfile\n", 500, $headers);
        }

        try {
            if (! flock($handle, LOCK_EX | LOCK_NB)) {
                return response("noop flock held\n", 200, $headers);
            }

            $startedAt = now()->toImmutable();
            $before = null;
            $out = null;
            $canRetry = true;

            while (true) {
                try {
                    if ($before === null) {
                        if (Cache::has(self::CACHE_KEY)) {
                            return response('noop window<'.self::WINDOW.'s'."\n", 200, $headers);
                        }

                        $before = $this->publishedCount();
                    }

                    // If post-publish accounting fails, retry it without running the command again.
                    if ($out === null) {
                        Artisan::call('discussions:publish-scheduled');
                        $out = trim(Artisan::output());
                    }

                    $published = $this->publishedCount() - $before;

                    // Record the window only on success so a failed attempt does not mask a retry.
                    Cache::put(self::CACHE_KEY, $startedAt->getTimestamp(), $startedAt->addSeconds(self::WINDOW));

                    return response('published='.$published.' '.$out."\n", 200, $headers);
                } catch (QueryException $e) {
                    if (! $canRetry) {
                        Log::warning('tick route database unavailable after retry', ['exception' => $e]);

                        return response("error: database temporarily unavailable\n", 503, $headers);
                    }

                    $canRetry = false;
                    usleep(300_000);
                }
            }
        } catch (Throwable $e) {
            Log::error('tick route failed', ['exception' => $e]);

            return response("error: tick failed\n", 500, $headers);
        } finally {
            fclose($handle);
        }
    }

    public function status(Request $request): JsonResponse
    {
        $headers = [
            'X-Robots-Tag' => 'noindex, nofollow',
            'Cache-Control' => 'no-store, max-age=0',
        ];

        if (! $this->matchesSecret($request->bearerToken() ?? '')) {
            return response()->json(['message' => 'Not Found'], 404, $headers);
        }

        $heartbeat = @filemtime(storage_path('logs/pubtick-heartbeat'));
        $maintenance = app()->isDownForMaintenance();

        try {
            $due = DB::table('scheduled_discussions')
                ->where('status', 'scheduled')
                ->where('scheduled_at', '<=', now())
                ->count();
        } catch (QueryException) {
            $due = null;
        }

        return response()->json([
            'due' => $due,
            'last_tick_age_seconds' => $heartbeat === false ? null : max(0, time() - $heartbeat),
            'maintenance' => $maintenance,
        ], $due === null ? 503 : 200, $headers);
    }

    private function matchesSecret(string $secret): bool
    {
        $expected = (string) config('services.tick.secret');

        return $expected !== '' && hash_equals($expected, $secret);
    }

    private function publishedCount(): int
    {
        return (int) DB::table('scheduled_discussions')->where('status', 'published')->count();
    }
}
