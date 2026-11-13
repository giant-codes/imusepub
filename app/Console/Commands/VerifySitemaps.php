<?php

namespace App\Console\Commands;

use App\Services\SitemapBuilder;
use Illuminate\Console\Command;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Fetches the generated sitemap set and fails on anything a crawler would choke on.
 *
 * Checks: every index `<loc>` has a file on disk and returns 200; every URL inside
 * every child is on the canonical apex (no `www.`); no URL appears twice across the
 * set; each child parses as a `<urlset>` and is under the cap; every URL is 200.
 * Exits non-zero with the failures listed, so a deploy step can gate on it.
 */
class VerifySitemaps extends Command
{
    protected $signature = 'sitemap:verify
        {--path= : Directory holding the generated files (defaults to public/)}
        {--base= : Expected base URL (defaults to the canonical apex)}
        {--remote= : Verify the deployed host over HTTP instead of the local disk; the value is the base to use}
        {--sample=0 : Verify only N URLs per child file (0 = every URL)}
        {--timeout=20 : Per-request timeout in seconds}
        {--concurrency=16 : Parallel fetches}';

    protected $description = 'Fetch the generated sitemaps and fail on missing, duplicate, off-host or non-200 URLs';

    /** @var list<string> */
    private array $failures = [];

    public function handle(SitemapBuilder $builder): int
    {
        $dir = rtrim((string) ($this->option('path') ?: public_path()), '/\\');
        $base = rtrim((string) ($this->option('base') ?: $builder->origin()), '/');
        // Local disk proves nothing about production: verify what the host actually serves.
        if ($this->input->hasParameterOption('--remote')) {
            $value = $this->option('remote');
            $base = rtrim(is_string($value) && $value !== '' ? $value : (string) config('app.url'), '/');

            return $this->verifyRemote($builder, $base);
        }

        $indexPath = $dir.DIRECTORY_SEPARATOR.'sitemap.xml';

        if (! is_file($indexPath)) {
            $this->error("No sitemap.xml in {$dir}");

            return self::FAILURE;
        }

        $index = (string) file_get_contents($indexPath);
        $this->assertParses($index, 'sitemapindex', 'sitemap.xml');

        $locs = $this->locs($index);
        $this->line(sprintf('index: %d entries', count($locs)));

        if ($locs === []) {
            $this->failures[] = 'sitemap.xml lists no sitemaps';
        }

        // 1. index entries must exist on disk and answer 200
        $seen = [];
        $children = [];

        foreach ($locs as $loc) {
            $this->assertOnHost($loc, $base);

            $name = basename((string) parse_url($loc, PHP_URL_PATH));

            if ($name === '' || ! is_file($dir.DIRECTORY_SEPARATOR.$name)) {
                $this->failures[] = "index points at missing file: {$name}";

                continue;
            }

            if (isset($seen[$loc])) {
                $this->failures[] = "index lists {$loc} twice";
            }

            $seen[$loc] = true;
            $children[] = [$loc, $name];
        }

        foreach ($this->fetchAll(array_column($children, 0)) as $url => $status) {
            if ($status !== 200) {
                $this->failures[] = "HTTP {$status} for {$url}";
            }
        }

        // 2. children: parse, host, cap, uniqueness
        $urlSeen = [];
        $toFetch = [];

        foreach ($children as [$loc, $name]) {
            $xml = (string) file_get_contents($dir.DIRECTORY_SEPARATOR.$name);
            $this->assertParses($xml, 'urlset', $name);

            $count = $builder->urlsIn($xml);

            if ($count > SitemapBuilder::MAX_URLS) {
                $this->failures[] = "{$name} holds {$count} urls (cap ".SitemapBuilder::MAX_URLS.')';
            }

            $urls = $this->locs($xml);
            $sample = (int) $this->option('sample');

            foreach ($urls as $i => $url) {
                $this->assertOnHost($url, $base);

                if (isset($urlSeen[$url])) {
                    $this->failures[] = "duplicate url across the set: {$url} (in {$name})";
                }

                $urlSeen[$url] = $name;

                if ($sample === 0 || $i < $sample) {
                    $toFetch[$url] = true;
                }
            }

            $this->line(sprintf('  %-24s %6d urls', $name, $count));
        }

        foreach ($this->fetchAll(array_keys($toFetch)) as $url => $status) {
            if ($status !== 200) {
                $this->failures[] = "HTTP {$status} for {$url}";
            }
        }

        $this->line(sprintf('checked %d urls (%d fetched)', count($urlSeen), count($toFetch)));

        return $this->finish();
    }

    /**
     * Verify the DEPLOYED host over HTTP: the index, every <loc> in it, and every URL inside
     * each child. Nothing is read from disk — a local pass proves nothing about production.
     */
    private function verifyRemote(SitemapBuilder $builder, string $base): int
    {
        $this->line("remote base: {$base}");

        $indexUrl = $base.'/sitemap.xml';
        $indexBodies = $this->fetchBodies([$indexUrl]);
        [$status, $index] = $indexBodies[$indexUrl] ?? [0, ''];

        if ($status !== 200) {
            $this->failures[] = "HTTP {$status} for {$indexUrl}";
        }

        $this->assertParses($index, 'sitemapindex', $indexUrl);

        $locs = $this->locs($index);
        $this->line(sprintf('index: %d entries', count($locs)));

        if ($locs === []) {
            $this->failures[] = "{$indexUrl} lists no sitemaps";
        }

        $seen = [];

        foreach ($locs as $loc) {
            $this->assertOnHost($loc, $base);

            if (isset($seen[$loc])) {
                $this->failures[] = "index lists {$loc} twice";
            }

            $seen[$loc] = true;
        }

        // Fetch each child once and keep the body, so the URLs checked inside it are the ones
        // the host actually served rather than a second, possibly different, response.
        $urlSeen = [];
        $toFetch = [];
        $sample = (int) $this->option('sample');

        foreach ($this->fetchBodies($locs) as $loc => [$status, $xml]) {
            $name = basename((string) parse_url($loc, PHP_URL_PATH));

            if ($status !== 200) {
                $this->failures[] = "HTTP {$status} for {$loc}";

                continue;
            }

            $this->assertParses($xml, 'urlset', $name);

            $count = $builder->urlsIn($xml);

            if ($count > SitemapBuilder::MAX_URLS) {
                $this->failures[] = "{$name} holds {$count} urls (cap ".SitemapBuilder::MAX_URLS.')';
            }

            foreach ($this->locs($xml) as $i => $url) {
                $this->assertOnHost($url, $base);

                if (isset($urlSeen[$url])) {
                    $this->failures[] = "duplicate url across the set: {$url} (in {$name})";
                }

                $urlSeen[$url] = $name;

                if ($sample === 0 || $i < $sample) {
                    $toFetch[$url] = true;
                }
            }

            $this->line(sprintf('  %-24s %6d urls', $name, $count));
        }

        foreach ($this->fetchAll(array_keys($toFetch)) as $url => $status) {
            if ($status !== 200) {
                $this->failures[] = "HTTP {$status} for {$url}";
            }
        }

        $this->line(sprintf('checked %d urls (%d fetched)', count($urlSeen), count($toFetch)));

        return $this->finish();
    }

    /** Shared exit: report the tail of the failure list and pick the status code. */
    private function finish(): int
    {

        if ($this->failures !== []) {
            $this->newLine();

            foreach (array_slice($this->failures, -40) as $failure) {
                $this->error($failure);
            }

            $this->error(sprintf('%d failure(s)', count($this->failures)));

            return self::FAILURE;
        }

        $this->info('sitemap set verified');

        return self::SUCCESS;
    }

    /**
     * Same concurrency and retry shape as fetchAll, but keeps the body: the remote check
     * needs the served XML, not just the status code.
     *
     * @param  list<string>  $urls
     * @return array<string, array{0: int, 1: string}> url => [status, body]
     */
    private function fetchBodies(array $urls): array
    {
        $out = [];
        $concurrency = max(1, (int) $this->option('concurrency'));
        $timeout = max(5, (int) $this->option('timeout'));

        foreach (array_chunk($urls, $concurrency) as $chunk) {
            try {
                $responses = Http::pool(function (Pool $pool) use ($chunk, $timeout): array {
                    $requests = [];

                    foreach ($chunk as $i => $url) {
                        $requests[] = $pool->as((string) $i)->timeout($timeout)->get($url);
                    }

                    return $requests;
                });
            } catch (Throwable) {
                $responses = [];
            }

            foreach ($chunk as $i => $url) {
                $response = $responses[$i] ?? null;
                $status = is_object($response) && method_exists($response, 'status') ? (int) $response->status() : 0;

                if ($status === 0) {
                    try {
                        $response = Http::timeout($timeout)->get($url);
                        $status = (int) $response->status();
                    } catch (Throwable $e) {
                        $status = 599;
                        $this->failures[] = "{$url} threw ".get_class($e).': '.$e->getMessage();
                    }
                }

                $out[$url] = [$status, is_object($response) && method_exists($response, 'body') ? (string) $response->body() : ''];
            }
        }

        return $out;
    }

    /**
     * Fetch every URL with bounded concurrency. Returns url => status code.
     *
     * @param  list<string>  $urls
     * @return array<string, int>
     */
    private function fetchAll(array $urls): array
    {
        $out = [];
        $concurrency = max(1, (int) $this->option('concurrency'));
        $timeout = max(5, (int) $this->option('timeout'));

        foreach (array_chunk($urls, $concurrency) as $chunk) {
            try {
                $responses = Http::pool(function (Pool $pool) use ($chunk, $timeout): array {
                    $requests = [];

                    foreach ($chunk as $i => $url) {
                        $requests[] = $pool->as((string) $i)->timeout($timeout)->head($url);
                    }

                    return $requests;
                });
            } catch (Throwable) {
                $responses = [];
            }

            foreach ($chunk as $i => $url) {
                $response = $responses[$i] ?? null;
                $status = is_object($response) && method_exists($response, 'status') ? (int) $response->status() : 0;

                // Some hosts answer HEAD poorly for static XML; retry GET before failing.
                if ($status !== 200) {
                    try {
                        $status = (int) Http::timeout($timeout)->get($url)->status();
                    } catch (Throwable $e) {
                        $status = $status === 0 ? 599 : $status;
                        // Keep the reason: "599" alone tells a human nothing.
                        $this->failures[] = "{$url} threw ".get_class($e).': '.$e->getMessage();
                    }
                }

                $out[$url] = $status;
            }
        }

        return $out;
    }

    /** @return list<string> */
    private function locs(string $xml): array
    {
        preg_match_all('#<loc>([^<]+)</loc>#', $xml, $matches);

        return array_map(static fn (string $v): string => html_entity_decode($v, ENT_XML1), $matches[1]);
    }

    private function assertParses(string $xml, string $root, string $file): void
    {
        if (! str_contains($xml, '<'.$root.' ') && ! str_contains($xml, '<'.$root.'>')) {
            $this->failures[] = "{$file} is not a <{$root}>";
        }

        $previous = libxml_use_internal_errors(true);
        $document = simplexml_load_string($xml);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if ($document === false) {
            $this->failures[] = "{$file} is not valid XML";
        }
    }

    private function assertOnHost(string $url, string $base): void
    {
        if ($url !== $base && ! str_starts_with($url, $base.'/')) {
            $this->failures[] = "off-host url: {$url} (expected {$base})";
        }

        if (str_contains($url, '//www.')) {
            $this->failures[] = "www url: {$url}";
        }
    }
}
