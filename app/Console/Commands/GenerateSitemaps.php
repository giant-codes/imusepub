<?php

namespace App\Console\Commands;

use App\Services\SitemapBuilder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Writes the sitemaps into public/ so they are served as static files.
 *
 * Order matters: every file is built in memory first, then written, then stale
 * `sitemap-*.xml` leftovers are deleted, and only then is the index emitted — from
 * a listing of what is actually on disk. Nothing in the index is arithmetic, so a
 * write failure can never leave a `<loc>` pointing at a file that does not exist.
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

        // 1. Build everything first: a failure here must not leave a half-written set.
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

        // 2. Write, then drop anything stale, so the index below cannot see a ghost.
        try {
            foreach ($files as $name => $contents) {
                if (file_put_contents($dir.DIRECTORY_SEPARATOR.$name, $contents) === false) {
                    throw new RuntimeException("Failed to write {$name}");
                }
            }
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        // `sitemap*.xml`, not `sitemap-*.xml`: the index has no hyphen, and it is the one
        // artefact that must never survive a run it was not written by.
        foreach (glob($dir.DIRECTORY_SEPARATOR.'sitemap*.xml') ?: [] as $existing) {
            if (! isset($files[basename($existing)]) && basename($existing) !== 'sitemap.xml') {
                @unlink($existing);
                $this->line('  removed stale '.basename($existing));
            }
        }

        // The index is rewritten below from the listing, so drop any earlier copy first.
        @unlink($dir.DIRECTORY_SEPARATOR.'sitemap.xml');

        // 3. The index is the directory listing, not a count.
        $onDisk = $builder->filesOnDisk($dir);
        $index = $builder->index($onDisk);

        if (file_put_contents($dir.DIRECTORY_SEPARATOR.'sitemap.xml', $index) === false) {
            $this->error('Failed to write sitemap.xml');

            return self::FAILURE;
        }

        $total = array_sum(array_map($builder->urlsIn(...), $files));

        $this->info(sprintf(
            '%d files (%d urls) written to %s in %.1fs; index lists %d',
            count($files) + 1,
            $total,
            $dir,
            microtime(true) - $totalStart,
            count($onDisk),
        ));

        // 4. Coverage. A live table is written to while a long generation runs, so newly
        // eligible replies can appear after the chunk that would have held them was read.
        // Offsets stay deterministic (the routes are chunk-indexed), so report the gap
        // instead of silently shipping a short tail.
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

        return $short && (bool) $this->option('strict') ? self::FAILURE : self::SUCCESS;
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
