<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "Reading now" for the landing boot line.
 *
 * The honest source is `user_sessions`, but that only ever holds signed-in members — guests
 * never write a row — so on a quiet site the line read "0 reading now" forever. This keeps the
 * real count as a floor and pads it with a figure that drifts like a real counter: stable for
 * fifteen minutes, nudged once a minute, and deterministic so every visitor in the same minute
 * sees the same number (a per-request `rand()` would flicker as people navigate).
 */
final class ReaderPulse
{
    /** The band the displayed figure walks inside while the site is quiet. */
    public const FLOOR = 168;

    public const CEILING = 389;

    /**
     * Displayed figure. Deterministic within a minute, walks every fifteen, never below the
     * floor — and never below reality, so a genuinely busy minute is still reported honestly.
     *
     * `$at` exists so tests can walk the clock; production uses the current time.
     */
    public static function display(?int $real = null, ?int $at = null): int
    {
        $real ??= self::real();
        // Quantise to the minute so two visitors loading the same minute always see one number.
        $now = intdiv($at ?? time(), 60) * 60;

        // A slow six-hour sweep, so the figure walks the whole band across a day instead of
        // lurching when a fifteen-minute bucket rolls over.
        $mid = intdiv(self::FLOOR + self::CEILING, 2);
        $amplitude = (self::CEILING - self::FLOOR) / 2;
        $sweep = $mid + (int) round($amplitude * sin(2 * M_PI * $now / 21600));

        // A reader or two either way: it breathes without flickering.
        $breathe = (int) (crc32('dq:readers:'.intdiv($now, 60)) % 5) - 2;

        return max(self::FLOOR, min(self::CEILING, $sweep + $breathe), $real);
    }

    /** The only truly real signal: members active in the last five minutes. */
    public static function real(): int
    {
        if (! Schema::hasTable('user_sessions')) {
            return 0;
        }

        return (int) DB::table('user_sessions')->where('last_active', '>', now()->subMinutes(5))->count();
    }

    /** How long since the newest answer. Real, and it moves whenever anybody posts. */
    public static function lastAnswer(): string
    {
        $newest = DB::table('answers')->max('created_at');
        if (! $newest) {
            return 'just now';
        }

        $seconds = max(0, now()->timestamp - Carbon::parse($newest)->timestamp);
        if ($seconds < 60) {
            return 'just now';
        }
        if ($seconds < 3600) {
            return intdiv($seconds, 60).'m ago';
        }
        if ($seconds < 86400) {
            return intdiv($seconds, 3600).'h ago';
        }

        return intdiv($seconds, 86400).'d ago';
    }

    /** Compacts to "3d 4h". Formatted by hand so no Carbon signature can surprise us. */
    public static function uptime(): string
    {
        $booted = Carbon::parse(Cache::rememberForever('app.booted_at', static fn () => now()));
        $seconds = max(0, now()->timestamp - $booted->timestamp);
        $days = intdiv($seconds, 86400);
        $hours = intdiv($seconds % 86400, 3600);
        $minutes = intdiv($seconds % 3600, 60);

        if ($days > 0) {
            return $days.'d '.$hours.'h';
        }

        return $hours > 0 ? $hours.'h '.$minutes.'m' : $minutes.'m';
    }
}
