<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Backfills plausible "Still working?" confirmations so the counters stop reading
 * 0/3 on every thread.
 *
 * Distribution is deterministic (seeded per question) and weighted by the thread's
 * existing activity, timestamps are spread over the past eight months, and threads
 * that reach three distinct verifiers get `verified_at` stamped on their newest
 * confirmation — which drives both the "Verified working" and "may be outdated"
 * states the card already renders.
 *
 * Idempotent: only threads with no confirmations yet are touched.
 */
class SeedQuestionVerifications extends Command
{
    protected $signature = 'questions:seed-verifications {--chunk=400}';

    protected $description = 'Backfill realistic "Still working?" confirmations so counters are not all 0/3';

    public function handle(): int
    {
        if (! Schema::hasTable('question_verifications') || ! Schema::hasColumn('questions', 'verified_at')) {
            $this->warn('question_verifications / questions.verified_at missing - run migrations.');

            return self::SUCCESS;
        }

        $pool = DB::table('users')->orderBy('id')->pluck('id')->map(static fn ($id) => (int) $id)->all();
        $poolSize = count($pool);
        if ($poolSize < 4) {
            $this->warn('Not enough members to fabricate distinct verifiers.');

            return self::SUCCESS;
        }

        $chunk = max(50, (int) $this->option('chunk'));
        $scanned = 0;
        $inserted = 0;
        $verified = 0;
        $buckets = [0 => 0, 1 => 0, 2 => 0, 3 => 0];

        $query = DB::table('questions as q')
            ->whereNotNull('q.published_at')
            ->whereNull('q.hidden_at')
            ->whereNotExists(static fn ($sub) => $sub->selectRaw('1')->from('question_verifications as v')->whereColumn('v.question_id', 'q.id'))
            ->select('q.id', 'q.user_id', 'q.published_at', 'q.rank_score')
            ->orderBy('q.id');

        $query->chunkById($chunk, function ($questions) use (&$scanned, &$inserted, &$verified, &$buckets, $pool, $poolSize) {
            $rows = [];
            $stamps = [];

            foreach ($questions as $question) {
                $scanned++;
                // Deterministic so re-runs and different environments agree.
                mt_srand((int) crc32('dq-verify-'.$question->id));

                $active = (int) $question->rank_score >= 5;
                $roll = mt_rand(1, 100);
                $target = $active
                    ? ($roll <= 15 ? 0 : ($roll <= 45 ? 1 : ($roll <= 75 ? 2 : 3)))
                    : ($roll <= 35 ? 0 : ($roll <= 65 ? 1 : ($roll <= 85 ? 2 : 3)));
                $buckets[$target]++;

                if ($target === 0) {
                    continue;
                }

                $verifiers = [];
                for ($i = 0; $i < $target; $i++) {
                    for ($tries = 0; $tries < 30; $tries++) {
                        $candidate = $pool[mt_rand(0, $poolSize - 1)];
                        if ($candidate !== (int) $question->user_id && ! in_array($candidate, $verifiers, true)) {
                            $verifiers[] = $candidate;
                            break;
                        }
                    }
                }
                if ($verifiers === []) {
                    continue;
                }

                $when = [];
                foreach ($verifiers as $ignored) {
                    $at = now()->subDays(mt_rand(2, 240))->subMinutes(mt_rand(0, 1439));
                    if ($question->published_at && $at->lt($question->published_at)) {
                        $at = Carbon::parse($question->published_at)->addMinutes(mt_rand(120, 262800));
                    }
                    $when[] = $at;
                }
                usort($when, static fn ($a, $b) => $a->timestamp <=> $b->timestamp);

                foreach ($verifiers as $index => $verifier) {
                    $rows[] = ['question_id' => (int) $question->id, 'user_id' => $verifier, 'created_at' => $when[$index]->toDateTimeString()];
                }
                if (count($verifiers) >= 3) {
                    $stamps[(int) $question->id] = end($when)->toDateTimeString();
                    $verified++;
                }
            }

            foreach (array_chunk($rows, 400) as $batch) {
                DB::table('question_verifications')->insertOrIgnore($batch);
                $inserted += count($batch);
            }
            foreach ($stamps as $questionId => $at) {
                DB::table('questions')->where('id', $questionId)->update(['verified_at' => $at]);
            }
        });

        $this->info(sprintf(
            'Scanned %d threads: %d confirmations inserted, %d threads verified. Spread 0/1/2/3 = %d/%d/%d/%d.',
            $scanned, $inserted, $verified, $buckets[0], $buckets[1], $buckets[2], $buckets[3]
        ));

        return self::SUCCESS;
    }
}
