<?php

namespace App\Services\Realism;

use App\Support\Realism\Weighted;
use Illuminate\Support\Carbon;

/**
 * Decides the shape of a scheduled item: how many answers, replies, likes and how
 * the activity is spread over time. No fixed counts — every value is drawn from a
 * weighted band in config/realism.php.
 */
class DistributionEngine
{
    /** Number of answers for one item. Never zero (>=1) so no question is answer-less. */
    public function answerCount(): int
    {
        $picked = Weighted::pick($this->expand(config('realism.answers_per_item')), 2);
        if ($picked === '6-10') {
            return Weighted::int(6, 10);
        }

        return max(1, (int) $picked);
    }

    /** Replies under one answer. */
    public function repliesForAnswer(): int
    {
        return (int) Weighted::pick($this->expand(config('realism.replies_per_answer')), 0);
    }

    /** Question likes, scaled to how busy the item is. */
    public function questionLikes(int $answers): int
    {
        if ($answers <= 1) {
            return (int) Weighted::pick($this->expand(config('realism.orphan_likes')), 1);
        }

        $base = (int) Weighted::pick($this->expand(config('realism.question_likes')), 1);
        $scale = (float) config('realism.likes_scale_per_answer', 0.6);

        return (int) max(1, round($base * (1 + $answers * $scale * Weighted::fraction())));
    }

    /** Likes on a single answer or reply. */
    public function answerLikes(int $answers): int
    {
        $base = (int) Weighted::pick($this->expand(config('realism.answer_likes_band')), 1);
        if ($answers <= 1) {
            $base = min($base, 2);
        }

        return (int) max(0, $base + Weighted::int(0, $answers));
    }

    /** Seconds from the question to its first answer, drawn from the configured bands. */
    public function firstAnswerGapSeconds(): int
    {
        $weights = [];
        foreach ((array) config('realism.first_answer_gap', []) as $band => $fraction) {
            $weights[max(1, (int) round(((float) $fraction) * 1000))] = $band;
        }
        $band = (string) Weighted::pick($weights ?: [35 => '1_6h'], '1_6h');

        return match ($band) {
            'same_minute' => Weighted::int(0, 59),
            'under_1h' => Weighted::int(120, 59 * 60),
            '1_6h' => Weighted::int(3600, 6 * 3600),
            '6_24h' => Weighted::int(6 * 3600, 24 * 3600),
            '1_3d' => Weighted::int(24 * 3600, 3 * 24 * 3600),
            default => Weighted::int(3 * 24 * 3600, 7 * 24 * 3600),
        };
    }

    /** Seconds from one child to the next. */
    public function childGapSeconds(int $firstGap): int
    {
        [$lo, $hi] = config('realism.child_gap_scale', [0.15, 1.35]);
        $scale = $lo + Weighted::fraction() * ($hi - $lo);
        $base = max(60, (int) round($firstGap * $scale));

        return $base + Weighted::int(0, 120);
    }

    public function opReplies(): bool
    {
        return Weighted::chance((float) config('realism.op_reply_chance', 0.30));
    }

    public function opSelfAnswer(): bool
    {
        return Weighted::chance((float) config('realism.self_answer_chance', 0.05));
    }

    public function isCorrectable(): bool
    {
        return Weighted::chance((float) config('realism.mix.correctable_chance', 0.08));
    }

    /** Jittered batch size around the configured target. */
    public function batchSize(?int $target = null): int
    {
        $target ??= (int) config('realism.batch.target_size', 10);
        $jitter = (float) config('realism.batch_jitter', 0.60);
        $low = (int) floor($target * (1 - $jitter));
        $high = (int) ceil($target * (1 + $jitter));

        return max(1, Weighted::int($low, $high));
    }

    /** Nudge an anchor onto a plausible local hour / weekend. */
    public function curve(Carbon $anchor): Carbon
    {
        return \App\Support\Realism\DiurnalClock::applyCurve($anchor);
    }

    /** Random moment inside the anchor's hour. */
    public function scatter(Carbon $anchor): Carbon
    {
        return \App\Support\Realism\DiurnalClock::scatterWithinHour($anchor);
    }

    /**
     * Bands are authored `weight => value`; keep them in that shape and drop any
     * zero-weight entries so a value weighted 0 is genuinely never drawn.
     *
     * @param  array<int|string,int|string>|null  $band
     * @return array<int, int|string>
     */
    private function expand(?array $band): array
    {
        $out = [];
        foreach (($band ?? []) as $weight => $value) {
            if ((int) $weight > 0) {
                $out[(int) $weight] = $value;
            }
        }

        return $out;
    }
}
