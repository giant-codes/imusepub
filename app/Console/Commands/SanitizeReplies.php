<?php

namespace App\Console\Commands;

use App\Services\MediaService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Bulk-sanitizes existing reply bodies.
 *
 * Replies used to render escaped, so their markup was shown verbatim. The fix sanitizes on
 * first render, which is fine for a page of 25 but pointless for 3.7 M rows. This walks the
 * table once. Safe to interrupt and re-run: sanitized_at marks progress.
 */
class SanitizeReplies extends Command
{
    protected $signature = 'seo:sanitize-replies {--chunk=500}';

    protected $description = 'Sanitize answer_comments bodies that have not been sanitized yet';

    public function handle(MediaService $media): int
    {
        if (! Schema::hasColumn('answer_comments', 'sanitized_at')) {
            $this->warn('answer_comments.sanitized_at is missing — run migrations.');

            return self::SUCCESS;
        }

        $chunk = max(50, (int) $this->option('chunk'));
        $remaining = DB::table('answer_comments')->whereNull('sanitized_at')->count();
        $this->line("pending: {$remaining}, chunk: {$chunk}");

        $started = microtime(true);
        $done = 0;
        $rounds = 0;

        while (true) {
            $batchStart = microtime(true);
            $rows = DB::table('answer_comments')->whereNull('sanitized_at')->orderBy('id')->limit($chunk)->get(['id', 'body']);
            if ($rows->isEmpty()) {
                break;
            }
            // One bulk statement to mark the chunk, then individual writes only for the few
            // rows that actually contain a tag. 500 separate UPDATEs per chunk was the cost.
            $tagged = $rows->filter(fn ($r) => str_contains((string) $r->body, '<'));
            DB::table('answer_comments')->whereIn('id', $rows->pluck('id')->all())->update(['sanitized_at' => now()]);
            foreach ($tagged as $row) {
                DB::table('answer_comments')->where('id', $row->id)->update([
                    'body' => $media->sanitizeHtml($row->body),
                ]);
            }
            $done += $rows->count();
            $rounds++;
            if ($rounds % 20 === 0) {
                $this->line(sprintf('  %d done, %d rounds, %.0fs', $done, $rounds, microtime(true) - $started));
            }
        }

        $left = DB::table('answer_comments')->whereNull('sanitized_at')->count();
        $this->info(sprintf('%d sanitized in %.1fs — remaining %d', $done, microtime(true) - $started, $left));

        return self::SUCCESS;
    }
}
