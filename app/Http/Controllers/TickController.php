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

    private const FAILURE_WINDOW = 3600;

    private const SCHEDULE_LOG_TAIL_BYTES = 128 * 1024;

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
                        $this->recordExhaustedDatabaseRetry();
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

        $now = time();
        [$failures, $lastFailureAge, $completeLog] = $this->recentFailures($now);

        return response()->json([
            'due' => $due,
            'last_tick_age_seconds' => $heartbeat === false ? null : max(0, $now - $heartbeat),
            'maintenance' => $maintenance,
            'fails_last_hour' => $failures,
            'last_fail_age_seconds' => $lastFailureAge,
        ], $due === null || ! $completeLog ? 503 : 200, $headers);
    }

    private function scheduleLogPath(): string
    {
        // Web PHP may not have HOME. The current release points storage at the account's shared tree.
        $storage = realpath(storage_path());
        if ($storage !== false
            && basename(dirname($storage)) === 'shared'
            && basename(dirname($storage, 3)) === 'domains') {
            return dirname($storage, 4).'/logs/schedule.log';
        }

        $home = getenv('HOME') ?: getenv('USERPROFILE');

        return $home ? rtrim($home, '/\\').'/logs/schedule.log' : storage_path('logs/schedule.log');
    }

    private function recordExhaustedDatabaseRetry(): void
    {
        $path = $this->scheduleLogPath();
        // This stable lock is shared with pubtick.sh and survives rotation of the log itself.
        $lock = @fopen($path.'.lock', 'c');
        if ($lock === false) {
            Log::warning('Could not acquire the schedule log lock for the exhausted tick retry');

            return;
        }

        $line = 'FAIL '.gmdate('Y-m-d\TH:i:s\Z')." tick database retry exhausted\n";

        try {
            if (! flock($lock, LOCK_EX) || @file_put_contents($path, $line, FILE_APPEND) !== strlen($line)) {
                Log::warning('Could not record the exhausted tick retry in the schedule log');
            }
        } finally {
            fclose($lock);
        }
    }

    /** @return array{int, ?int, bool} Count, newest age, and whether the log covers the full hour. */
    private function recentFailures(int $now): array
    {
        $handle = @fopen($this->scheduleLogPath(), 'rb');
        if ($handle === false) {
            return [0, null, false];
        }

        try {
            $stat = fstat($handle);
            if ($stat === false) {
                return [0, null, false];
            }
            $size = $stat['size'];
            $start = max(0, $size - self::SCHEDULE_LOG_TAIL_BYTES);
            // Include the previous byte so a whole first line is kept if the cutoff lands on a boundary.
            $offset = max(0, $start - 1);
            if (fseek($handle, $offset) !== 0) {
                return [0, null, false];
            }
            $bytes = $size - $offset;
            $tail = stream_get_contents($handle, $bytes);
            if ($tail === false || strlen($tail) !== $bytes) {
                return [0, null, false];
            }
        } finally {
            fclose($handle);
        }

        if ($start > 0) {
            $firstNewline = strpos($tail, "\n");
            $tail = $firstNewline === false ? '' : substr($tail, $firstNewline + 1);
        }

        $cutoff = $now - self::FAILURE_WINDOW;
        $complete = $start === 0;
        $lastTick = null;
        $lastFailure = null;
        $count = 0;

        foreach (explode("\n", $tail) as $line) {
            if (preg_match('/^(TICK|FAIL) (\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z)(?:\s|$)/', $line, $match)) {
                $stamp = strtotime($match[2]);
                $eventTime = $stamp !== false && $stamp <= $now ? $stamp : null;
                if ($eventTime !== null && $eventTime < $cutoff) {
                    $complete = true;
                }
                if ($match[1] === 'TICK') {
                    $lastTick = $eventTime;

                    continue;
                }
            } elseif (preg_match('/^FAIL (?:cd resolution=|php missing=|artisan (?:php )?missing=|artisan file missing\s*$|publisher heartbeat write\s*$|publish rc=|schedule:run rc=)/', $line)) {
                // These older shell failures were undated and belong to the preceding TICK.
                $eventTime = $lastTick;
            } else {
                continue;
            }

            if ($eventTime !== null && $eventTime >= $cutoff) {
                $count++;
                $lastFailure = max($lastFailure ?? $eventTime, $eventTime);
            }
        }

        return [$count, $lastFailure === null ? null : $now - $lastFailure, $complete];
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
