<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class BackfillMonthlyLikeBoosts extends Command
{
    protected $signature = 'discussions:backfill-monthly-like-boosts {--recent : Only enroll items created or published within the last two days}';

    protected $description = 'Enroll published questions, answers, and replies for monthly like boosts';

    private const CHUNK_SIZE = 3000;

    public function handle(): int
    {
        $now = now();
        $recent = (bool) $this->option('recent');
        $cutoff = $now->copy()->subDays(2);
        $this->info($recent
            ? 'Enrolling recent published discussion items.'
            : 'Enrolling all existing published discussion items in resumable database-side ID ranges.');

        if (! $recent) {
            $total = $this->backfillAllInIdRanges($now);
            $this->info("Monthly like boost enrollment complete. Added {$total} tracker(s).");

            return self::SUCCESS;
        }

        $total = 0;
        foreach (['question', 'answer', 'comment'] as $type) {
            $processed = 0;
            $added = 0;
            $lastReportAt = 0;
            $query = $this->queryFor($type, $now, $recent ? $cutoff : null);

            $query->chunkById(self::CHUNK_SIZE, function ($rows) use ($type, $now, &$processed, &$added, &$lastReportAt): void {
                $validCommentIds = null;
                if ($type === 'comment') {
                    $ids = $rows->pluck('id')->map(fn ($id) => (int) $id)->all();
                    $validCommentIds = array_fill_keys(DB::table('answer_comments as c')
                        ->join('answers as a', 'a.id', '=', 'c.answer_id')
                        ->join('questions as q', 'q.id', '=', 'a.question_id')
                        ->whereIn('c.id', $ids)
                        ->whereNull('c.hidden_at')
                        ->whereNotNull('a.published_at')->where('a.published_at', '<=', $now)->whereNull('a.hidden_at')
                        ->whereNotNull('q.published_at')->where('q.published_at', '<=', $now)->whereNull('q.hidden_at')
                        ->pluck('c.id')->map(fn ($id) => (int) $id)->all(), true);
                }

                $records = [];
                foreach ($rows as $row) {
                    if ($validCommentIds !== null && ! isset($validCommentIds[(int) $row->id])) {
                        continue;
                    }

                    $anchor = Carbon::parse($row->created_at);
                    $monthNumber = max(1, (int) $row->elapsed_months + 1);
                    $next = $anchor->copy()->addMonthsNoOverflow($monthNumber);
                    while ($next->lessThanOrEqualTo($now)) {
                        $monthNumber++;
                        $next = $anchor->copy()->addMonthsNoOverflow($monthNumber);
                    }

                    $records[] = [
                        'content_type' => $type,
                        'content_id' => (int) $row->id,
                        'anchor_at' => $anchor->format('Y-m-d H:i:s'),
                        'next_boost_at' => $next->format('Y-m-d H:i:s'),
                        'next_month_number' => $monthNumber,
                        'last_boosted_at' => null,
                        'total_boosts' => 0,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                if ($records !== []) {
                    $added += DB::table('content_monthly_like_boosts')->insertOrIgnore($records);
                }
                $processed += count($rows);
                if ($processed - $lastReportAt >= 50000 || count($rows) < self::CHUNK_SIZE) {
                    $this->line("  {$type}: enrolled {$added} of {$processed} item(s) checked so far.");
                    $lastReportAt = $processed;
                }
            }, $type === 'question' ? 'q.id' : ($type === 'answer' ? 'a.id' : 'c.id'), 'id');

            $total += $added;
            $this->info("{$type}: enrolled {$added} item(s).");
        }

        $this->info("Monthly like boost enrollment complete. Added {$total} tracker(s).");

        return self::SUCCESS;
    }

    private function backfillAllInIdRanges(Carbon $now): int
    {
        $nowText = $now->format('Y-m-d H:i:s');
        $rangeSize = 25000;
        $total = 0;

        foreach (['question', 'answer', 'comment'] as $type) {
            [$table, $source, $eligibilityBindings] = match ($type) {
                'question' => [
                    'questions',
                    'SELECT q.id, q.created_at FROM questions AS q WHERE q.published_at IS NOT NULL AND q.published_at <= ? AND q.hidden_at IS NULL AND q.id > ? AND q.id <= ?',
                    [$nowText],
                ],
                'answer' => [
                    'answers',
                    'SELECT a.id, a.created_at FROM answers AS a JOIN questions AS q ON q.id = a.question_id WHERE a.published_at IS NOT NULL AND a.published_at <= ? AND a.hidden_at IS NULL AND q.published_at IS NOT NULL AND q.published_at <= ? AND q.hidden_at IS NULL AND a.id > ? AND a.id <= ?',
                    [$nowText, $nowText],
                ],
                default => [
                    'answer_comments',
                    'SELECT c.id, c.created_at FROM answer_comments AS c JOIN answers AS a ON a.id = c.answer_id JOIN questions AS q ON q.id = a.question_id WHERE c.hidden_at IS NULL AND a.published_at IS NOT NULL AND a.published_at <= ? AND a.hidden_at IS NULL AND q.published_at IS NOT NULL AND q.published_at <= ? AND q.hidden_at IS NULL AND c.id > ? AND c.id <= ?',
                    [$nowText, $nowText],
                ],
            };
            $maxId = (int) DB::table($table)->max('id');
            $this->info("{$type}: scanning IDs through {$maxId}.");
            $typeAdded = 0;

            for ($afterId = 0; $afterId < $maxId; $afterId += $rangeSize) {
                $throughId = min($maxId, $afterId + $rangeSize);
                $sql = 'INSERT IGNORE INTO content_monthly_like_boosts '
                    .'(content_type, content_id, anchor_at, next_boost_at, next_month_number, last_boosted_at, total_boosts, created_at, updated_at) '
                    .'SELECT ?, anniversary.id, anniversary.created_at, '
                    .'TIMESTAMPADD(MONTH, CASE WHEN anniversary.candidate_date <= ? THEN anniversary.candidate_month + 1 ELSE anniversary.candidate_month END, anniversary.created_at), '
                    .'CASE WHEN anniversary.candidate_date <= ? THEN anniversary.candidate_month + 1 ELSE anniversary.candidate_month END, NULL, 0, ?, ? '
                    .'FROM (SELECT candidate.id, candidate.created_at, candidate.candidate_month, '
                    .'TIMESTAMPADD(MONTH, candidate.candidate_month, candidate.created_at) AS candidate_date '
                    .'FROM (SELECT source_rows.id, source_rows.created_at, '
                    .'GREATEST(1, TIMESTAMPDIFF(MONTH, source_rows.created_at, ?) + 1) AS candidate_month '
                    .'FROM ('.$source.') AS source_rows) AS candidate) AS anniversary '
                    .'LEFT JOIN content_monthly_like_boosts AS existing ON existing.content_type = ? AND existing.content_id = anniversary.id '
                    .'WHERE existing.id IS NULL';
                $bindings = array_merge(
                    [$type, $nowText, $nowText, $nowText, $nowText, $nowText],
                    $eligibilityBindings,
                    [$afterId, $throughId, $type]
                );
                $typeAdded += DB::affectingStatement($sql, $bindings);

                if ($throughId % 250000 === 0 || $throughId === $maxId) {
                    $this->line("  {$type}: reached ID {$throughId}; enrolled {$typeAdded} item(s) so far.");
                }
            }

            $total += $typeAdded;
            $this->info("{$type}: enrolled {$typeAdded} item(s).");
        }

        return $total;
    }

    private function queryFor(string $type, Carbon $now, ?Carbon $cutoff)
    {
        $query = match ($type) {
            'question' => DB::table('questions as q')
                ->whereNotNull('q.published_at')->where('q.published_at', '<=', $now)->whereNull('q.hidden_at')
                ->select('q.id as id', 'q.created_at')
                ->selectRaw('TIMESTAMPDIFF(MONTH, q.created_at, ?) AS elapsed_months', [$now->format('Y-m-d H:i:s')])
                ->whereNotExists(fn ($subquery) => $subquery->selectRaw('1')->from('content_monthly_like_boosts as mb')
                    ->where('mb.content_type', 'question')->whereColumn('mb.content_id', 'q.id')),
            'answer' => DB::table('answers as a')
                ->join('questions as q', 'q.id', '=', 'a.question_id')
                ->whereNotNull('a.published_at')->where('a.published_at', '<=', $now)->whereNull('a.hidden_at')
                ->whereNotNull('q.published_at')->where('q.published_at', '<=', $now)->whereNull('q.hidden_at')
                ->select('a.id as id', 'a.created_at')
                ->selectRaw('TIMESTAMPDIFF(MONTH, a.created_at, ?) AS elapsed_months', [$now->format('Y-m-d H:i:s')])
                ->whereNotExists(fn ($subquery) => $subquery->selectRaw('1')->from('content_monthly_like_boosts as mb')
                    ->where('mb.content_type', 'answer')->whereColumn('mb.content_id', 'a.id')),
            default => DB::table('answer_comments as c')
                ->whereNull('c.hidden_at')
                ->select('c.id as id', 'c.created_at')
                ->selectRaw('TIMESTAMPDIFF(MONTH, c.created_at, ?) AS elapsed_months', [$now->format('Y-m-d H:i:s')])
                ->whereNotExists(fn ($subquery) => $subquery->selectRaw('1')->from('content_monthly_like_boosts as mb')
                    ->where('mb.content_type', 'comment')->whereColumn('mb.content_id', 'c.id')),
        };

        if ($cutoff !== null) {
            $contentAlias = match ($type) {
                'question' => 'q',
                'answer' => 'a',
                default => 'c',
            };
            $query->where(function ($recentQuery) use ($type, $contentAlias, $cutoff): void {
                $recentQuery->where($contentAlias.'.created_at', '>=', $cutoff);
                if ($type !== 'comment') {
                    $recentQuery->orWhere($contentAlias.'.published_at', '>=', $cutoff);
                }
            });
        }

        return $query;
    }
}
