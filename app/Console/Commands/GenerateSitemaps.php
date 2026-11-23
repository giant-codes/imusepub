<?php

namespace App\Console\Commands;

use App\Services\SitemapBuilder;
use App\Support\SitemapLock;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Writes the sitemaps into public/ so they are served as static files.
 *
 * The whole set is built in memory, checked for coverage, staged next to the target, and
 * only then moved into place — children first, the index last. A run that dies at any point
 * before the moves leaves the previously served set untouched, and because the index is
 * always moved last it can never advertise a child that is not already there.
 */
class GenerateSitemaps extends Command
{
    protected $signature = 'sitemap:generate
        {--path= : Output directory (defaults to public/)}
        {--verify : Run sitemap:verify against the freshly written set}
        {--sample=0 : Passed to sitemap:verify when --verify is used}
        {--strict : Fail when reply coverage is short of the eligible row count}
        {--timeout=20 : Passed to sitemap:verify when --verify is used}
        {--chunk= : Reply URLs per file (defaults to SitemapBuilder::REPLY_CHUNK)}
        {--offset : Use the legacy skip()/take() paging instead of keyset}
        {--benchmark : Print per-group timings and query counts at the end}';

    protected $aliases = ['seo:sitemaps'];

    protected $description = 'Generate sitemap.xml + sitemap-main.xml, sitemap-users.xml and sitemap-replies-N.xml';

    public function handle(SitemapBuilder $builder): int
    {
        if (! $builder->enabled()) {
            $this->warn('Indexing or the sitemap is disabled in settings.');

            return self::SUCCESS;
        }

        $dir = rtrim((string) ($this->option('path') ?: public_path()), '/\\');

        if (! is_dir($dir) && ! mkdir($dir, 0755, true) && ! is_dir($dir)) {
            $this->error("Cannot create output directory {$dir}");

            return self::FAILURE;
        }

        if ($chunk = (int) $this->option('chunk')) {
            $builder->replyChunk = $chunk;
        }

        $totalStart = microtime(true);
        $benchmark = (bool) $this->option('benchmark');

        if ($benchmark) {
            DB::enableQueryLog();
        }

        // 1. Build everything, gate it, stage it and swap it in. Anything thrown in here is a
        // failed run, and a failed run must leave what is already being served alone.
        try {
            $files = [];
            $timings = [];

            $started = microtime(true);
            $main = $builder->main();
            $timings['main'] = microtime(true) - $started;
            $this->report('sitemap-main.xml', $main, $started);

            // An empty group is omitted rather than shipped as an empty urlset.
            if ($builder->urlsIn($main) > 0) {
                $files['sitemap-main.xml'] = $main;
            }

            $started = microtime(true);
            $users = $builder->users();
            $timings['users'] = microtime(true) - $started;
            $this->report('sitemap-users.xml', $users, $started);

            if ($builder->urlsIn($users) > 0) {
                $files['sitemap-users.xml'] = $users;
            }

            // Keyset chaining: each chunk starts after the previous chunk's last id, so a
            // chunk never re-scans the rows before it the way `skip()`/`take()` does.
            $legacy = (bool) $this->option('offset');
            $afterId = 0;
            $timings['replies'] = 0.0;

            for ($i = 1; $i <= 200; $i++) {
                $started = microtime(true);
                $name = 'sitemap-replies-'.$i.'.xml';

                if ($legacy) {
                    $xml = $builder->replies($i);
                } else {
                    $rows = $builder->replyWindow($afterId, $builder->replyChunk);
                    $xml = $builder->repliesXml($rows);
                }

                $count = $builder->urlsIn($xml);
                $timings['replies'] = $timings['replies'] + (microtime(true) - $started);

                // An empty chunk means the end; stops us paying for a COUNT(*) of the whole set.
                if ($count === 0) {
                    break;
                }

                if (! $legacy) {
                    $last = $rows->last();
                    $afterId = $last === null ? $afterId : (int) $last->id;
                }

                $files[$name] = $xml;
                $this->report($name, $xml, $started);
            }

            foreach ($files as $name => $contents) {
                $builder->assertWithinCap($name, $contents);
            }

            // 2. Coverage gate BEFORE anything is published. A run killed at 60%, or one that
            // came up short because the table moved under it, must leave the complete set that is
            // already being served alone rather than replace it with a short one.
            $replyWritten = 0;
            foreach ($files as $name => $contents) {
                if (str_starts_with((string) $name, 'sitemap-replies-')) {
                    $replyWritten += $builder->urlsIn($contents);
                }
            }

            $eligible = $builder->freshReplyCount();
            $short = $replyWritten !== $eligible;

            if ($short) {
                $this->warn(sprintf(
                    'reply coverage: %d urls written for %d eligible rows (%+d) — content moved during the run',
                    $replyWritten,
                    $eligible,
                    $replyWritten - $eligible,
                ));
            } else {
                $this->line(sprintf('reply coverage: %d urls = %d eligible rows', $replyWritten, $eligible));
            }

            if ($short && (bool) $this->option('strict')) {
                $this->warn('  strict: nothing was published; the live set is untouched');

                return self::FAILURE;
            }

            // 3. Stage the finished set next to the target, then move it in. Every published file
            // is therefore a complete one (the web server cannot catch a half-written chunk), and
            // the moves are renames rather than rewrites. The index is staged last and moved last.
            $stage = $dir.DIRECTORY_SEPARATOR.'sitemap-staging';
            $staged = [];

            $this->resetDirectory($stage);

            foreach ($files as $name => $contents) {
                $this->stage($stage, $name, $contents);
            }

            // The index describes the staging listing: not a count, and not the live
            // directory, which still holds the previous run's leftovers at this point.
            $staged = $builder->filesOnDisk($stage);
            $this->stage($stage, 'sitemap.xml', $builder->index($staged));

            foreach ($staged as $name) {
                // Shared per-group lock with the 5-minute realism job: skip a group whose
                // file another writer is mid-swap on; it will pick the change up next tick.
                SitemapLock::run(SitemapLock::name($name), fn () => $this->swap($stage.DIRECTORY_SEPARATOR.$name, $dir.DIRECTORY_SEPARATOR.$name));
            }

            SitemapLock::run('index', fn () => $this->swap($stage.DIRECTORY_SEPARATOR.'sitemap.xml', $dir.DIRECTORY_SEPARATOR.'sitemap.xml'));
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());
            $this->warn('  nothing was published; the live set is untouched');

            return self::FAILURE;
        }

        // 4. Only now drop leftovers. The previous index was live until the swap above, so
        // purging first would have 404'd children it still listed.
        // `sitemap*.xml`, not `sitemap-*.xml`: the index has no hyphen, and it is the one
        // artefact that must never survive a run it was not written by.
        foreach (glob($dir.DIRECTORY_SEPARATOR.'sitemap*.xml') ?: [] as $existing) {
            $name = basename($existing);

            if ($name !== 'sitemap.xml' && ! in_array($name, $staged, true)) {
                @unlink($existing);
                $this->line('  removed stale '.$name);
            }
        }

        @rmdir($stage);

        $total = array_sum(array_map($builder->urlsIn(...), $files));

        $this->info(sprintf(
            '%d files (%d urls) published to %s in %.1fs; index lists %d',
            count($files) + 1,
            $total,
            $dir,
            microtime(true) - $totalStart,
            count($staged),
        ));

        if ($benchmark) {
            $this->newLine();
            $this->line('benchmark (seconds)');
            foreach ($timings as $group => $seconds) {
                $this->line(sprintf('  %-10s %8.2f', $group, $seconds));
            }
            $this->line(sprintf('  %-10s %8.2f', 'total', microtime(true) - $totalStart));
            $this->line(sprintf('  %-10s %8d', 'queries', count(DB::getQueryLog())));
        }

        if ((bool) $this->option('verify')) {
            $code = (int) $this->call('sitemap:verify', [
                '--path' => $dir,
                '--sample' => $this->option('sample'),
                '--timeout' => $this->option('timeout'),
            ]);

            if ($code !== 0) {
                return $code;
            }
        }

        return self::SUCCESS;
    }

    /** Empty and recreate the staging directory, so a previous crash cannot leak a file in. */
    private function resetDirectory(string $dir): void
    {
        foreach (glob($dir.DIRECTORY_SEPARATOR.'*') ?: [] as $existing) {
            if (is_file($existing)) {
                @unlink($existing);
            }
        }

        if (! is_dir($dir) && ! mkdir($dir, 0755, true) && ! is_dir($dir)) {
            throw new RuntimeException("Cannot create staging directory {$dir}");
        }
    }

    private function stage(string $dir, string $name, string $contents): void
    {
        if (file_put_contents($dir.DIRECTORY_SEPARATOR.$name, $contents) === false) {
            throw new RuntimeException("Failed to stage {$name}");
        }
    }

    /**
     * Move a staged file into place, replacing any previous copy.
     *
     * rename() is atomic per file on one filesystem, which is what makes the swap safe to
     * serve through: a reader sees either the whole old file or the whole new one. Windows
     * refuses the replace while a handle is open on the target, so a failed rename falls back
     * to unlink+rename and finally copy+unlink.
     */
    private function swap(string $from, string $to): void
    {
        if (@rename($from, $to)) {
            return;
        }

        if (@unlink($to) && @rename($from, $to)) {
            return;
        }

        if (@copy($from, $to) && @unlink($from)) {
            return;
        }

        throw new RuntimeException('Could not publish '.basename($to));
    }

    private function report(string $name, string $contents, float $started): void
    {
        $this->line(sprintf(
            '  %-26s %8.1f KB  %3d urls  %5.1fs',
            $name,
            strlen($contents) / 1024,
            substr_count($contents, '<loc>'),
            microtime(true) - $started,
        ));
    }
}
