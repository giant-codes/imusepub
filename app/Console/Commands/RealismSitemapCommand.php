<?php

namespace App\Console\Commands;

use App\Services\Realism\RealismState;
use App\Services\SitemapBuilder;
use App\Support\SitemapLock;
use Illuminate\Console\Command;

/**
 * Regenerates only the sitemap child group(s) marked dirty by a publish, then the
 * index. Debounced so a burst of publishes writes each file once.
 */
class RealismSitemapCommand extends Command
{
    protected $signature = 'realism:sitemap {--force : Ignore the debounce window}';

    protected $description = 'Regenerate dirty sitemap groups';

    public function handle(SitemapBuilder $builder, RealismState $state): int
    {
        if (! $builder->enabled()) {
            $this->line('Sitemap disabled.');

            return self::SUCCESS;
        }

        $dirty = $state->dirtySitemapGroups();
        if ($dirty === []) {
            $this->line('Sitemap clean.');

            return self::SUCCESS;
        }

        $debounce = (int) config('realism.sitemap.debounce_minutes', 5);
        $dir = public_path();
        $written = 0;

        foreach ($dirty as $group => $markedAt) {
            if (! $this->option('force') && strtotime((string) $markedAt) > now()->subMinutes($debounce)->timestamp) {
                continue;
            }

            // One lock per child group, shared with the 03:40 generator. If held, leave
            // the dirty flag set so the next tick retries rather than interleaving.
            $ran = SitemapLock::run($group, function () use ($builder, $dir, $group): void {
                if ($group === 'main') {
                    $this->swap($dir, 'sitemap-main.xml', $builder->main());
                } elseif ($group === 'users') {
                    $this->swap($dir, 'sitemap-users.xml', $builder->users());
                } elseif ($group === 'replies') {
                    $count = (int) $builder->replyChunkCount();
                    if ($count === 0) {
                        $this->swap($dir, 'sitemap-replies-1.xml', $builder->replies(1));
                    } else {
                        for ($chunk = 1; $chunk <= $count; $chunk++) {
                            $this->swap($dir, 'sitemap-replies-'.$chunk.'.xml', $builder->replies($chunk));
                        }
                    }
                }
            });

            if (! $ran) {
                $this->line("  {$group}: lock held by another writer, retry next tick");

                continue;
            }

            $state->clearSitemap($group);
            $written++;
        }

        // Always refresh the index last so it can never advertise a missing child.
        SitemapLock::run('index', function () use ($builder, $dir): void {
            $this->swap($dir, 'sitemap.xml', $builder->index($builder->filesOnDisk()));
        });

        $this->info("Sitemap groups regenerated: {$written}.");

        return self::SUCCESS;
    }

    private function swap(string $dir, string $name, string $contents): void
    {
        $target = $dir.DIRECTORY_SEPARATOR.$name;
        $tmp = $target.'.tmp';
        @file_put_contents($tmp, $contents);
        if (! @rename($tmp, $target)) {
            @unlink($target);
            @rename($tmp, $target);
        }
    }
}
