<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Signed tick endpoint: GET /_tick/<secret>.
 *
 * The host cron has never fired, so this is the production scheduler: an external driver (or the
 * panel, if the line is ever saved) hits it. The secret is compared with hash_equals, a 60 second
 * cache window makes a second call inside the minute a no-op, and the publisher runs under flock
 * on the same lock file pubtick.sh uses so a web tick and a cron tick cannot overlap.
 *
 * noindex via X-Robots-Tag; it is not a question/tag/user so the sitemap never lists it.
 */
class TickController extends Controller
{
    private const WINDOW = 60;

    /** Must match pubtick.sh's /tmp/imusepub-publish.lock on Linux (sys_get_temp_dir() == /tmp). */
    private function lockFile(): string
    {
        return rtrim(sys_get_temp_dir(), '/\\').DIRECTORY_SEPARATOR.'imusepub-publish.lock';
    }

    public function __invoke(string $secret)
    {
        $expected = (string) config('services.tick.secret');
        if ($expected === '' || ! hash_equals($expected, $secret)) {
            abort(404);
        }

        $headers = [
            'X-Robots-Tag' => 'noindex, nofollow',
            'Cache-Control' => 'no-store, max-age=0',
            'Content-Type' => 'text/plain; charset=utf-8',
        ];

        // 60s rate guard — atomic add, so two concurrent hits cannot both start work.
        if (! Cache::add('imusepub:tick', now()->getTimestamp(), self::WINDOW)) {
            return response('noop window<'.self::WINDOW.'s'."\n", 200, $headers);
        }

        // Same lock file as pubtick.sh, so a web tick and a cron tick are mutually exclusive.
        $handle = @fopen($this->lockFile(), 'c');
        if ($handle === false) {
            Cache::forget('imusepub:tick');

            return response("error: cannot open lockfile\n", 500, $headers);
        }
        if (! flock($handle, LOCK_EX | LOCK_NB)) {
            fclose($handle);
            Cache::forget('imusepub:tick');

            return response("noop flock held\n", 200, $headers);
        }

        $before = (int) DB::table('scheduled_discussions')->where('status', 'published')->count();

        try {
            Artisan::call('discussions:publish-scheduled');
            $out = trim(Artisan::output());
        } catch (\Throwable $e) {
            Cache::forget('imusepub:tick');
            flock($handle, LOCK_UN);
            fclose($handle);
            Log::error('tick route failed', ['exception' => $e]);

            return response('error: '.$e->getMessage()."\n", 500, $headers);
        }

        $published = (int) DB::table('scheduled_discussions')->where('status', 'published')->count() - $before;

        flock($handle, LOCK_UN);
        fclose($handle);

        return response('published='.$published.' '.$out."\n", 200, $headers);
    }
}
