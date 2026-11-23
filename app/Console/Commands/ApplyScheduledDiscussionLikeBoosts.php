<?php

namespace App\Console\Commands;

use App\Services\ScheduledDiscussionLikeBooster;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class ApplyScheduledDiscussionLikeBoosts extends Command
{
    protected $signature = 'discussions:boost-likes';

    protected $description = 'Add monthly like boosts to published discussion items';

    public function handle(ScheduledDiscussionLikeBooster $booster): int
    {
        $ids = DB::table('content_monthly_like_boosts')
            ->where('next_boost_at', '<=', now())
            ->orderBy('next_boost_at')
            ->limit(5000)
            ->pluck('id');

        $applied = 0;
        $failed = 0;
        foreach ($ids->chunk(500) as $batch) {
            try {
                $applied += $booster->applyDueBatch($batch->map(fn ($id) => (int) $id)->all());
            } catch (Throwable $exception) {
                $failed++;
                Log::error('Scheduled discussion monthly like boost failed.', [
                    'boost_ids' => $batch->all(),
                    'exception' => $exception,
                ]);
            }
        }

        $this->info("Applied {$applied} monthly like boost(s); {$failed} failed.");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
