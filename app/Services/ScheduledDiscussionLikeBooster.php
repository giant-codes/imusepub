<?php

namespace App\Services;

use App\Support\RankScore;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ScheduledDiscussionLikeBooster
{
    /** Apply all currently due content items in one bounded batch. */
    public function applyDueBatch(array $boostIds): int
    {
        $boostIds = array_values(array_unique(array_filter(array_map('intval', $boostIds))));
        if ($boostIds === []) {
            return 0;
        }

        return DB::transaction(function () use ($boostIds): int {
            $now = now();
            $boosts = DB::table('content_monthly_like_boosts')
                ->whereIn('id', $boostIds)
                ->where('next_boost_at', '<=', $now)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            if ($boosts->isEmpty()) {
                return 0;
            }

            $idsByType = ['question' => [], 'answer' => [], 'comment' => []];
            foreach ($boosts as $boost) {
                if (array_key_exists($boost->content_type, $idsByType)) {
                    $idsByType[$boost->content_type][] = (int) $boost->content_id;
                }
            }

            $questionIdsByTarget = [];
            foreach (DB::table('questions')->whereIn('id', $idsByType['question'])->pluck('id', 'id') as $id => $questionId) {
                $questionIdsByTarget['question:'.$id] = (int) $questionId;
            }
            foreach (DB::table('answers')->whereIn('id', $idsByType['answer'])->pluck('question_id', 'id') as $id => $questionId) {
                $questionIdsByTarget['answer:'.$id] = (int) $questionId;
            }
            foreach (DB::table('answer_comments as c')->join('answers as a', 'a.id', '=', 'c.answer_id')
                ->whereIn('c.id', $idsByType['comment'])->pluck('a.question_id', 'c.id') as $id => $questionId) {
                $questionIdsByTarget['comment:'.$id] = (int) $questionId;
            }

            $adjustments = [];
            $updates = [];
            $questionIdsToRecompute = [];
            $orphanIds = [];
            $applied = 0;

            foreach ($boosts as $boost) {
                $targetKey = $boost->content_type.':'.$boost->content_id;
                $questionId = $questionIdsByTarget[$targetKey] ?? null;
                if ($questionId === null) {
                    $orphanIds[] = (int) $boost->id;
                    continue;
                }

                $anchor = Carbon::parse($boost->anchor_at ?: $boost->next_boost_at);
                $monthNumber = max(1, (int) $boost->next_month_number);
                $next = $anchor->copy()->addMonthsNoOverflow($monthNumber);
                $lastBoostedAt = null;
                $itemBoostCount = 0;

                while ($next->lessThanOrEqualTo($now)) {
                    $adjustments[] = [
                        'content_type' => $boost->content_type,
                        'content_id' => (int) $boost->content_id,
                        'adjustment' => 15,
                        'admin_id' => null,
                        'reason' => 'Monthly like boost (+15) on '.$next->format('Y-m-d').'.',
                        'created_at' => $now,
                    ];
                    $lastBoostedAt = $next->copy();
                    $monthNumber++;
                    $next = $anchor->copy()->addMonthsNoOverflow($monthNumber);
                    $itemBoostCount++;
                }

                if ($itemBoostCount === 0) {
                    continue;
                }

                $updates[] = [
                    'id' => (int) $boost->id,
                    'next_boost_at' => $next->format('Y-m-d H:i:s'),
                    'next_month_number' => $monthNumber,
                    'last_boosted_at' => $lastBoostedAt->format('Y-m-d H:i:s'),
                    'total_boosts' => (int) $boost->total_boosts + $itemBoostCount,
                ];
                if ($boost->content_type === 'question') {
                    $questionIdsToRecompute[] = $questionId;
                }
                $applied += $itemBoostCount;
            }

            foreach (array_chunk($adjustments, 1000) as $chunk) {
                DB::table('content_like_adjustments')->insert($chunk);
            }
            if ($orphanIds !== []) {
                DB::table('content_monthly_like_boosts')->whereIn('id', $orphanIds)->delete();
            }
            foreach (array_chunk($updates, 300) as $chunk) {
                $this->updateTrackers($chunk, $now);
            }
            RankScore::recomputeMany($questionIdsToRecompute);

            return $applied;
        });
    }

    /** Apply all due anniversaries for one tracker row. */
    public function applyDue(int $boostId): int
    {
        return $this->applyDueBatch([$boostId]);
    }

    private function updateTrackers(array $updates, Carbon $now): void
    {
        $ids = [];
        $sets = [];
        $bindings = [];
        foreach ([
            'next_boost_at' => 'next_boost_at',
            'next_month_number' => 'next_month_number',
            'last_boosted_at' => 'last_boosted_at',
            'total_boosts' => 'total_boosts',
        ] as $column => $valueKey) {
            $case = 'CASE id';
            foreach ($updates as $update) {
                $case .= ' WHEN ? THEN ?';
                $bindings[] = $update['id'];
                $bindings[] = $update[$valueKey];
                $ids[$update['id']] = $update['id'];
            }
            $sets[] = $column.' = '.$case.' ELSE '.$column.' END';
        }

        $sets[] = 'updated_at = ?';
        $bindings[] = $now->format('Y-m-d H:i:s');
        $idList = array_values($ids);
        $bindings = array_merge($bindings, $idList);
        DB::update(
            'UPDATE content_monthly_like_boosts SET '.implode(', ', $sets).' WHERE id IN ('.implode(',', array_fill(0, count($idList), '?')).')',
            $bindings
        );
    }
}
