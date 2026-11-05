<?php

namespace App\Console\Commands;

use App\Services\SitemapBuilder;
use Illuminate\Console\Command;

/**
 * Writes the sitemaps into public/ so they are served as static files.
 *
 * Run after bulk content changes, or on a schedule. The controller routes stay
 * in place as a fallback for when the files have not been generated yet.
 */
class GenerateSitemaps extends Command
{
    protected $signature = 'seo:sitemaps';

    protected $description = 'Generate sitemap.xml, sitemap-main.xml and sitemap-replies-N.xml into public/';

    public function handle(SitemapBuilder $builder): int
    {
        if (! $builder->enabled()) {
            $this->warn('Indexing or the sitemap is disabled in settings.');

            return self::SUCCESS;
        }

        $dir = public_path();
        $totalStart = microtime(true);

        $files = [];
        $started = microtime(true);
        $files['sitemap-main.xml'] = $builder->main();
        $this->report('sitemap-main.xml', $files['sitemap-main.xml'], $started);

        $chunks = 0;
        for ($i = 1; $i <= 200; $i++) {
            $started = microtime(true);
            $name = 'sitemap-replies-'.$i.'.xml';
            $xml = $builder->replies($i);
            // An empty chunk means the end; stops us paying for a COUNT(*) of the whole set.
            if (substr_count($xml, '<loc>') === 0) {
                break;
            }
            $files[$name] = $xml;
            $chunks = $i;
            $this->report($name, $xml, $started);
        }

        $started = microtime(true);
        $files['sitemap.xml'] = $builder->index($chunks);
        $this->report('sitemap.xml', $files['sitemap.xml'], $started);

        foreach ($files as $name => $contents) {
            file_put_contents($dir.DIRECTORY_SEPARATOR.$name, $contents);
        }

        // A shrinking reply set leaves earlier sitemap-replies-N.xml files behind, and those
        // stale URLs point at answers that may since have been hidden (404s). Drop the leftovers.
        foreach (glob($dir.DIRECTORY_SEPARATOR.'sitemap-replies-*.xml') ?: [] as $existing) {
            if (! isset($files[basename($existing)])) {
                @unlink($existing);
                $this->line('  removed stale '.basename($existing));
            }
        }

        $this->info(sprintf('%d files written to public/ in %.1fs', count($files), microtime(true) - $totalStart));

        return self::SUCCESS;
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
