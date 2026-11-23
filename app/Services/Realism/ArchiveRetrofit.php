<?php

namespace App\Services\Realism;

use App\Support\LikeCount;
use App\Support\RankScore;
use App\Support\Realism\Weighted;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Applies the archive retrofit for one question: B2 timestamps, B3 answer reshape,
 * B3b comment reduction. All hiding is soft (removed_at + hidden_at). Callers own
 * the transaction boundaries and snapshots.
 */
class ArchiveRetrofit
{
    /** @var array<string,int> body_hash => occurrences (answers + comments) */
    private array $dup = [];

    public function dupMap(): array
    {
        return $this->dup;
    }

    /** Load hash -> count for both tables once per run. */
    public function loadDuplicates(): void
    {
        $this->dup = [];
        foreach (['answers', 'answer_comments'] as $table) {
            $rows = DB::select("SELECT body_hash h, COUNT(*) c FROM $table WHERE body_hash IS NOT NULL GROUP BY body_hash HAVING COUNT(*) > 1");
            foreach ($rows as $r) {
                $this->dup[$r->h] = max($this->dup[$r->h] ?? 0, (int) $r->c);
            }
        }
    }

    // -- selection ------------------------------------------------------

    /**
     * Percentile rank (0..1) per id. Higher value => higher rank.
     *
     * @param  array<int,int|float>  $values  id => value
     * @return array<int,float>
     */
    private function percentiles(array $values): array
    {
        $n = count($values);
        if ($n <= 1) {
            return array_map(fn () => 1.0, $values);
        }
        asort($values);
        $out = [];
        $i = 0;
        foreach (array_keys($values) as $id) {
            $out[$id] = $i / ($n - 1);
            $i++;
        }

        return $out;
    }

    /**
     * Keep the highest-scoring `target` rows; hide the rest.
     * score = length*0.5 + likes*0.3 + rarity*0.2 + jitter(0..0.08)
     *
     * @param  list<object{id:int,body_len:int,like_count:int,body_hash:?string}>  $rows
     * @param  list<array{min:int|string,max:int|string|null,weight:int|string}>  $band
     * @return array{keep:list<int>,hide:list<int>}
     */
    public function plan(array $rows, array $band): array
    {
        $n = count($rows);
        if ($n <= 1) {
            return ['keep' => array_map(fn ($r) => (int) $r->id, $rows), 'hide' => [], 'drawn' => $n, 'available' => $n];
        }

        $len = [];
        $likes = [];
        $rarity = [];
        foreach ($rows as $r) {
            $id = (int) $r->id;
            $len[$id] = (int) $r->body_len;
            $likes[$id] = (int) $r->like_count;
            $rarity[$id] = 1 / max(1, $this->dup[$r->body_hash ?? ''] ?? 1);
        }
        $lp = $this->percentiles($len);
        $kp = $this->percentiles($likes);
        $rp = $this->percentiles($rarity);
        $w = (array) config('realism.archive.score_weights');
        $jitter = (float) config('realism.archive.score_jitter');
        $damp = (float) config('realism.archive.length_damp');
        $dampOver = (int) config('realism.archive.length_damp_threshold');

        $scored = [];
        $mult = (array) config('realism.archive.bucket_multipliers', []);
        $multKey = fn (int $l): string => $l < 120 ? '<120' : ($l < 200 ? '120-199' : ($l < 400 ? '200-399' : '400+'));
        foreach ($rows as $r) {
            $id = (int) $r->id;
            $lenFactor = $len[$id] > $dampOver ? $damp : 1.0;
            $base = ($w['length'] ?? 0.38) * ($lp[$id] ?? 0) * $lenFactor
                + ($w['likes'] ?? 0.30) * ($kp[$id] ?? 0)
                + ($w['rarity'] ?? 0.27) * ($rp[$id] ?? 0)
                + (random_int(0, 1000) / 1000) * $jitter;
            $scored[$id] = $base * (float) ($mult[$multKey($len[$id])] ?? 1.0);
        }
        arsort($scored);

        $target = $this->target($n, $band);
        $ordered = array_keys($scored);
        $keep = array_slice($ordered, 0, $target);
        $hide = array_slice($ordered, $target);

        $result = $this->applyDiversity($rows, $len, $keep, $ordered, $target);

        return $result + ['drawn' => $target, 'available' => $n];
    }

    /**
     * Comments of one answer through the same resolver as answers (1.4). The draw is
     * independent of the available count — only the band bounds clamp it.
     *
     * @param  list<array{min:int|string,max:int|string|null,weight:int|string}>  $band
     * @return array{keep:list<int>,hide:list<int>,drawn:int,available:int}
     */
    public function planComments(int $answerId, array $band): array
    {
        return $this->plan($this->comments($answerId), $band);
    }

    /**
     * @param  list<object>  $rows
     * @param  array<int,int>  $len
     * @param  list<int>  $keep
     * @param  list<int>  $ordered
     * @return array{keep:list<int>,hide:list<int>}
     */
    private function applyDiversity(array $rows, array $len, array $keep, array $ordered, int $target): array
    {
        $hide = array_slice($ordered, $target);
        // Diversity: with >=3 kept, at least one must sit in a different length bucket
        // than the top scorer, so a question never ends up with three identical shapes.
        if (count($keep) >= 3) {
            $topBucket = $this->bucket($len[$keep[0]]);
            $others = array_filter(array_slice($keep, 1), fn ($id) => $this->bucket($len[$id]) !== $topBucket);
            if ($others === []) {
                foreach ($hide as $pos => $id) {
                    if ($this->bucket($len[$id]) !== $topBucket) {
                        // swap with the lowest-scoring kept row that shares the top bucket
                        $victim = null;
                        for ($i = count($keep) - 1; $i >= 1; $i--) {
                            if ($this->bucket($len[$keep[$i]]) === $topBucket) {
                                $victim = $i;
                                break;
                            }
                        }
                        if ($victim !== null) {
                            $keep[$victim] = $id;
                        }
                        break;
                    }
                }
            }
        }

        return ['keep' => array_values($keep), 'hide' => array_values(array_diff($ordered, $keep))];
    }

    private function bucket(int $len): int
    {
        return $len < 120 ? 0 : ($len < 200 ? 1 : ($len < 400 ? 2 : 3));
    }

    /**
     * Draw a kept-count from the band. Own weighted walk (not Weighted::pick) because the
     * band table legitimately repeats weights (e.g. two '14' bands) and may contain 0 —
     * both of which collapse or vanish in a weight-keyed array.
     *
     * @param  list<array{min:int|string,max:int|string|null,weight:int|string}>  $band
     */
    public function target(int $count, array $band): int
    {
        if ($count <= 1 || $band === []) {
            return $count;
        }
        $total = 0;
        foreach ($band as $b) {
            if (! is_array($b) || ! array_key_exists('min', $b) || ! array_key_exists('max', $b)) {
                throw new \InvalidArgumentException('Band row lacks min/max: '.json_encode($b).' — refusing to resolve to $count.');
            }
            // Fractional weights (1.5, 0.5) must survive: scale x10 and never floor to 1.
            $total += max(1, (int) round(((float) $b['weight']) * 10));
        }
        $roll = random_int(1, $total);
        $run = 0;
        foreach ($band as $b) {
            $run += max(1, (int) round(((float) $b['weight']) * 10));
            if ($roll <= $run) {
                $min = (int) $b['min'];
                $max = $b['max'] === null ? $count : (int) $b['max'];

                // Floor at 0, not 1: the comment band's 0-share must survive. An answer
                // band never draws 0 anyway, so this is safe for both.
                return max(0, min($count, Weighted::int($min, max($min, $max))));
            }
        }

        return max(0, min($count, 1));
    }

    // -- candidates -----------------------------------------------------

    /** @return list<object> */
    public function answers(int $questionId): array
    {
        return DB::table('answers as a')
            ->where('a.question_id', $questionId)
            ->whereNull('a.removed_at')->whereNull('a.hidden_at')->whereNotNull('a.published_at')
            ->selectRaw('a.id, a.body_hash, LENGTH(TRIM(a.body)) AS body_len')
            ->selectRaw(LikeCount::answerExpr('a').' AS like_count')
            ->get()->all();
    }

    /** @return list<object> */
    public function comments(int $answerId): array
    {
        return DB::table('answer_comments as c')
            ->where('c.answer_id', $answerId)
            ->whereNull('c.removed_at')->whereNull('c.hidden_at')
            ->selectRaw('c.id, c.body_hash, LENGTH(TRIM(c.body)) AS body_len')
            ->selectRaw(LikeCount::commentExpr('c').' AS like_count')
            ->get()->all();
    }

    // -- snapshots ------------------------------------------------------

    /** @param  list<int>  $ids */
    public function snapshot(string $run, string $type, array $ids, string $step, bool $slim = true): void
    {
        if ($ids === []) {
            return;
        }
        $now = now();
        $payload = [];
        foreach ($ids as $id) {
            if ($slim) {
                // b3/b3b only touch removed_at + hidden_at on rows that were visible, so the
                // id alone can undo them. Full rows are reserved for column rewrites (b4/b6).
                $payload[] = ['run_id' => $run, 'entity_type' => $type, 'entity_id' => (int) $id, 'row_snapshot' => json_encode(['id' => (int) $id]), 'step' => $step, 'created_at' => $now];
            } else {
                $table = $type === 'question' ? 'questions' : ($type === 'answer' ? 'answers' : 'answer_comments');
                $row = DB::table($table)->where('id', $id)->first();
                if ($row !== null) {
                    $payload[] = ['run_id' => $run, 'entity_type' => $type, 'entity_id' => (int) $id, 'row_snapshot' => json_encode((array) $row, JSON_THROW_ON_ERROR), 'step' => $step, 'created_at' => $now];
                }
            }
        }
        foreach (array_chunk($payload, 500) as $batch) {
            DB::table('archive_realism_snapshots')->insert($batch);
        }
    }

    // -- B2 timestamps --------------------------------------------------

    /** Repair same-second child groups forward from the parent. */
    public function spreadChildren(int $questionId, Carbon $parentAt, Carbon $now): int
    {
        $moved = 0;
        $prev = $parentAt->copy();
        $rows = DB::table('answers')->where('question_id', $questionId)
            ->whereNull('removed_at')->orderBy('published_at')->orderBy('id')->get(['id', 'published_at']);

        foreach ($rows as $r) {
            $at = Carbon::parse((string) $r->published_at);
            if ($at->lessThanOrEqualTo($prev)) {
                $at = $prev->copy()->addSeconds(random_int(30, 300));
            }
            if ($at->greaterThan($now)) {
                $at = $now->copy();
                if ($at->lessThanOrEqualTo($prev)) {
                    $at = $prev->copy()->addSecond();
                }
            }
            if ($at->format('Y-m-d H:i:s') !== (string) $r->published_at) {
                DB::table('answers')->where('id', $r->id)->update(['published_at' => $at, 'created_at' => $at]);
                $moved++;
            }
            $prev = $at->copy();
            $moved += $this->spreadComments((int) $r->id, $at, $now);
        }

        return $moved;
    }

    /** Comments follow their answer, never precede it. */
    public function spreadComments(int $answerId, Carbon $parentAt, Carbon $now): int
    {
        $moved = 0;
        $prev = $parentAt->copy();
        $rows = DB::table('answer_comments')->where('answer_id', $answerId)
            ->whereNull('removed_at')->orderBy('created_at')->orderBy('id')->get(['id', 'created_at']);

        foreach ($rows as $r) {
            $at = Carbon::parse((string) $r->created_at);
            if ($at->lessThanOrEqualTo($prev)) {
                $at = $prev->copy()->addSeconds(random_int(20, 200));
            }
            if ($at->greaterThan($now)) {
                $at = $now->copy();
                if ($at->lessThanOrEqualTo($prev)) {
                    $at = $prev->copy()->addSecond();
                }
            }
            if ($at->format('Y-m-d H:i:s') !== (string) $r->created_at) {
                DB::table('answer_comments')->where('id', $r->id)->update(['created_at' => $at]);
                $moved++;
            }
            $prev = $at->copy();
        }

        return $moved;
    }

    /** Spread one day's question cluster across 06:00-23:00, diurnal-weighted. */
    public function spreadDay(string $date): int
    {
        $rows = DB::table('questions')->whereNotNull('imported_author_id')
            ->whereDate('published_at', $date)->whereNull('hidden_at')
            ->orderBy('id')->get(['id']);
        $n = $rows->count();
        if ($n <= 1) {
            foreach ($rows as $r) {
                $this->enforceQuestionEquality((int) $r->id);
            }

            return $n;
        }

        $tz = (string) config('app.timezone');
        $start = Carbon::parse($date.' 06:00:00', $tz);
        $span = 17 * 3600;

        $fracs = [];
        for ($i = 0; $i < $n; $i++) {
            $fracs[] = $this->diurnalFraction();
        }
        sort($fracs);

        $i = 0;
        foreach ($rows as $r) {
            $at = $start->copy()->addSeconds((int) round($fracs[$i] * $span));
            DB::table('questions')->where('id', $r->id)->update([
                'published_at' => $at, 'created_at' => $at, 'updated_at' => $at,
            ]);
            RankScore::recompute((int) $r->id);
            $i++;
        }

        return $n;
    }

    public function enforceQuestionEquality(int $questionId): void
    {
        $row = DB::table('questions')->where('id', $questionId)->first(['published_at', 'created_at', 'updated_at']);
        if ($row === null || $row->published_at === null) {
            return;
        }
        if ((string) $row->created_at !== (string) $row->published_at || (string) $row->updated_at !== (string) $row->published_at) {
            DB::table('questions')->where('id', $questionId)->update([
                'created_at' => $row->published_at, 'updated_at' => $row->published_at,
            ]);
        }
    }

    private function diurnalFraction(): float
    {
        $curve = (array) config('realism.diurnal', []);
        $hours = range(6, 23);
        $weights = array_map(fn ($h) => max(1, (int) ($curve[$h] ?? 10)), $hours);
        $total = array_sum($weights);
        $roll = random_int(1, $total);
        $run = 0;
        foreach ($hours as $i => $h) {
            $run += $weights[$i];
            if ($roll <= $run) {
                return ($i + random_int(0, 999) / 1000) / count($hours);
            }
        }

        return 0.5;
    }

    // -- B3 / B3b -------------------------------------------------------

    /**
     * Hide answers and their comments. Both flags are stamped so existing
     * `hidden_at IS NULL` filters stay correct; removed_at is authoritative.
     *
     * @param  list<int>  $ids
     */
    public function hideAnswers(array $ids, string $run): int
    {
        if ($ids === []) {
            return 0;
        }
        $commentIds = DB::table('answer_comments')->whereIn('answer_id', $ids)
            ->whereNull('removed_at')->pluck('id')->all();
        $this->snapshot($run, 'answer', $ids, 'b3.hide');
        $this->snapshot($run, 'comment', $commentIds, 'b3.hide_parent');

        $now = now();
        DB::table('answers')->whereIn('id', $ids)->update(['removed_at' => $now, 'hidden_at' => $now]);
        if ($commentIds !== []) {
            DB::table('answer_comments')->whereIn('id', $commentIds)->update(['removed_at' => $now, 'hidden_at' => $now]);
        }

        return count($ids);
    }

    /** @param  list<int>  $ids */
    public function hideComments(array $ids, string $run): int
    {
        if ($ids === []) {
            return 0;
        }
        $this->snapshot($run, 'comment', $ids, 'b3b.hide');
        $now = now();
        DB::table('answer_comments')->whereIn('id', $ids)->update(['removed_at' => $now, 'hidden_at' => $now]);

        return count($ids);
    }
}
