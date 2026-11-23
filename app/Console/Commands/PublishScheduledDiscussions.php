<?php

namespace App\Console\Commands;

use App\Services\Realism\RealismLint;
use App\Services\ScheduledDiscussionPublisher;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class PublishScheduledDiscussions extends Command
{
    protected $signature = 'discussions:publish-scheduled {--ignore-min-batch : Publish this tick even when below the accumulation minimum}';

    protected $description = 'Publish due scheduled discussion threads';

    public function handle(ScheduledDiscussionPublisher $publisher, RealismLint $lint): int
    {
        $due = DB::table('scheduled_discussions')
            ->where('status', 'scheduled')
            ->where('scheduled_at', '<=', now())
            ->orderBy('scheduled_at');

        $oldest = (clone $due)->min('scheduled_at');
        $ids = (clone $due)->limit(50)->pluck('id');
        $min = (int) config('realism.batch.min_batch', 5);
        $hold = (int) config('realism.batch.max_hold_minutes', 20);
        $overdue = $oldest !== null && Carbon::parse((string) $oldest)->lt(now()->subMinutes($hold));

        // Accumulate small ticks into a realistic batch, but never hold longer than the cap.
        if (! $this->option('ignore-min-batch') && $ids->count() < $min && ! $overdue) {
            $this->info(sprintf('Holding: %d due (< %d); oldest %s.', $ids->count(), $min, $oldest ?? 'none'));

            return self::SUCCESS;
        }

        $published = 0;
        $failed = 0;
        $questionIds = [];

        foreach ($ids as $id) {
            if ($publisher->publish((int) $id)) {
                $published++;
                $qid = (int) DB::table('scheduled_discussions')->where('id', $id)->value('published_question_id');
                if ($qid > 0) {
                    $questionIds[] = $qid;
                }
            } else {
                $failed++;
            }
        }

        $this->info("Published {$published} scheduled discussion(s); {$failed} failed or skipped.");

        if ($questionIds !== []) {
            $result = $lint->lintBatch($questionIds);
            $bad = array_filter($result['checks'], fn ($c) => ! $c['ok'] && ! $c['skipped']);
            if ($bad === []) {
                $this->info('Realism lint: passed ('.count($questionIds).' item(s)).');
            } else {
                $this->warn('Realism lint: '.implode(', ', array_keys($bad)).' — '.implode(' ', array_map(fn ($c) => $c['detail'], $bad)));
            }
        }

        // Warm the activity card here rather than on the first visitor after a publish.
        if ($published > 0) {
            try {
                app(\App\Services\CommunityActivityFeed::class)->refresh();
            } catch (\Throwable $e) {
                $this->warn('activity card warm failed: '.$e->getMessage());
            }
        }

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}


