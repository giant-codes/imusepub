<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * One cache lock per sitemap child group, shared by the daily generator and the
 * 5-minute realism job, so the two writers can never interleave on the same file.
 */
final class SitemapLock
{
    /** Group name for a sitemap filename: main | users | replies | index | other. */
    public static function name(string $file): string
    {
        $base = basename($file);
        if ($base === 'sitemap.xml') {
            return 'index';
        }
        if (str_starts_with($base, 'sitemap-replies-')) {
            return 'replies';
        }
        if (preg_match('/^sitemap-([a-z]+)\.xml$/', $base, $m) === 1) {
            return $m[1];
        }

        return 'other';
    }

    /**
     * Run $fn while holding the group lock. Returns false without running when another
     * writer already holds it (non-blocking), so the caller can retry on the next tick.
     */
    public static function run(string $group, callable $fn): bool
    {
        $lock = Cache::lock('sitemap:group:'.$group, 180);
        if (! $lock->get()) {
            return false;
        }

        try {
            $fn();

            return true;
        } finally {
            $lock->release();
        }
    }
}
