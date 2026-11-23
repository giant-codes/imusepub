<?php

namespace App\Console\Commands;

use App\Services\Realism\ArchiveRetrofit;
use App\Support\LikeCount;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * b3c: rebalance kept length buckets toward the global target. Where a question's kept set
 * has no answer from an under-target bucket, swap the lowest-scoring kept answer from an
 * over-target bucket for the highest-scoring hidden answer in an under-target one.
 */
class RealismArchiveRebalanceCommand extends Command
{
    protected $signature = 'realism:archive:rebalance {--apply} {--chunk=200} {--limit=0} {--run=rebalance1} {--fix-counts : Enforce the stored target on the band} {--comments : fix-counts applies to comments per surviving answer} {--redraw : Write fresh targets from the bands once} {--prod : Permit running in production} {--force : Alias for --prod}';

    protected $description = 'Rebalance kept answer length buckets toward the target (b3c)';

    public function handle(ArchiveRetrofit $svc): int
    {
        $apply = (bool) $this->option('apply');
        $chunk = max(20, (int) $this->option('chunk'));

        if (app()->environment('production') && ! $this->option('prod') && ! $this->option('force')) {
            $this->error('Environment is production. Re-run with --prod (or --force).');

            return self::FAILURE;
        }
        $limit = max(0, (int) $this->option('limit'));
        $run = (string) $this->option('run');
        $targets = (array) config('realism.archive.bucket_targets');
        $tol = (float) config('realism.archive.bucket_tolerance_pp', 3);
        $answerBand = (array) config('realism.archive.target_distribution');
        $commentTargets = (array) config('realism.archive.comment_target_distribution');

        $fixCounts = (bool) $this->option('fix-counts');

        // Shares must exist before anything reads them (this ordering was the bug: the
        // under-bucket list was computed against an undefined $shares, so it always held
        // every bucket).
        [$counts, $total] = $this->bucketCounts();
        $shares = [];
        foreach ($targets as $k => $t) {
            $shares[$k] = $total > 0 ? round(($counts[$k] / $total) * 100, 1) : 0;
        }
        $under = [];
        $over = [];
        foreach ($targets as $k => $t) {
            if ($shares[$k] < $t - $tol) {
                $under[] = $k;
            }
            if ($shares[$k] > $t + $tol) {
                $over[] = $k;
            }
        }

        // Under-target length buckets, so an unhide fills the thin end first instead of
        // re-skewing the mix (the same rule b3c uses for the kept set).
        $underBuckets = $under;

        // Swap candidates come from under-target buckets when any exist; otherwise from any
        // bucket that is not over-target. Without this fallback a pass with a single over
        // bucket and no under bucket (the common steady state) never fired.
        $candidateBuckets = $under !== [] ? $under : array_values(array_diff(array_keys($targets), $over));
        $bucketOrder = array_flip(array_keys($targets));
        usort($candidateBuckets, fn ($a, $b) => $bucketOrder[$a] <=> $bucketOrder[$b]);   // lowest first

        $commentUnder = [];
        foreach ((array) config('realism.archive.comment_length_targets', ['<40' => 15, '400+' => 2]) as $k => $t) {
            $share = $k === '<40' ? $this->commentShareShort() : $this->commentShareLong();
            if ($share < $t - $tol) {
                $commentUnder[] = $k;
            }
        }

        $this->line(sprintf('# rebalance mode=%s current=%s under=%s over=%s candidates=%s',
            $apply ? 'APPLY' : 'dry-run', json_encode($shares), implode(',', $under), implode(',', $over), implode(',', $candidateBuckets)));

        if (($under === [] && $over === []) && ! $fixCounts && ! $this->option('redraw')) {
            $this->info('already within tolerance');

            return self::SUCCESS;
        }

        $done = 0;
        // 0.2 guard: a pass that should not touch the answer count must not move it.
        $visibleBefore = (int) DB::table('answers')->whereNull('removed_at')->whereNull('hidden_at')->count();
        $max = (int) DB::table('questions')->whereNotNull('imported_author_id')->max('id');
        for ($after = 0; $after <= $max; $after += $chunk) {
            $qs = DB::table('questions')->whereNotNull('imported_author_id')
                ->where('id', '>', $after)->orderBy('id')->limit($chunk)->pluck('id');
            if ($qs->isEmpty()) {
                continue;
            }

            foreach ($qs as $qid) {
                if ($limit > 0 && $done >= $limit) {
                    break 2;
                }
                $done++;

                // Count correction: draw the band on the FULL base (visible + removed + pre-hidden)
                // and unhide/hide to land on it. Unhiding a pre-hidden row clears hidden_at only;
                // a row carrying both flags stays removed.
                if ($fixCounts || $this->option('redraw')) {
                    if (! $this->option('comments')) {
                        $this->fixGroup('answers', $svc, (int) $qid, null, $answerBand, $run, $apply, $under, $this->targetFor('questions', $qid, 'target_answers', $svc, $answerBand, $apply && (bool) $this->option('redraw')));
                    } else {
                        // Comments whose parent answer is hidden must be hidden too —
                        // otherwise ~1.2M phantom-visible comments inflate every mean and
                        // no per-answer band can ever land.
                        $hiddenAids = DB::table('answers')->where('question_id', $qid)
                            ->where(fn ($w) => $w->whereNotNull('removed_at')->orWhereNotNull('hidden_at'))
                            ->pluck('id');
                        foreach ($hiddenAids->chunk(2000) as $chunkIds) {
                            $ids = $chunkIds->values()->all();
                            if ($ids === []) {
                                continue;
                            }
                            $orphans = DB::table('answer_comments')->whereIn('answer_id', $ids)
                                ->whereNull('removed_at')->whereNull('hidden_at')->pluck('id');
                            if ($orphans->isEmpty()) {
                                continue;
                            }
                            if ($apply) {
                                $svc->snapshot($run, 'comment', $orphans->all(), 'cascade.hide');
                                $now = now();
                                DB::table('answer_comments')->whereIn('id', $orphans->all())
                                    ->update(['removed_at' => $now, 'hidden_at' => $now]);
                            }
                        }
                        foreach (DB::table('answers')->where('question_id', $qid)
                            ->whereNull('removed_at')->whereNull('hidden_at')->pluck('id') as $aid) {
                            $this->fixGroup('answer_comments', $svc, (int) $aid, 'answer_id', $commentTargets, $run, $apply, $commentUnder, $this->targetFor('answers', (int) $aid, 'target_comments', $svc, $commentTargets, $apply && (bool) $this->option('redraw')));
                        }
                    }
                }

                $kept = $svc->answers((int) $qid);
                if (count($kept) < 2) {
                    continue;
                }

                // Fire whenever ANY kept row sits in an over-target bucket and a hidden row
                // exists in an under-target bucket — the whole kept set need not be outside.
                $hidden = DB::table('answers as a')->where('a.question_id', $qid)->whereNotNull('a.removed_at')
                    ->selectRaw('a.id, a.body_hash, LENGTH(TRIM(a.body)) AS body_len')
                    ->selectRaw(LikeCount::answerExpr('a').' AS like_count')->get()->all();
                $candidates = array_values(array_filter($hidden, fn ($a) => in_array($this->bucket((int) $a->body_len), $candidateBuckets, true)));
                $victims = array_values(array_filter($kept, fn ($a) => in_array($this->bucket((int) $a->body_len), $over, true)));
                if ($candidates === [] || $victims === []) {
                    continue;
                }

                // Candidate order: lowest under-target bucket first, so the thin end fills
                // before the long end (a like/length-only sort always took the longest row).
                $priority = array_flip(array_values($candidateBuckets));
                usort($candidates, function ($a, $b) use ($priority) {
                    $pa = $priority[$this->bucket((int) $a->body_len)] ?? 99;
                    $pb = $priority[$this->bucket((int) $b->body_len)] ?? 99;
                    if ($pa !== $pb) {
                        return $pa <=> $pb;
                    }

                    return [$b->like_count, $b->body_len] <=> [$a->like_count, $a->body_len];
                });
                usort($victims, fn ($a, $b) => [$a->like_count, $a->body_len] <=> [$b->like_count, $b->body_len]);
                $unhide = (int) $candidates[0]->id;
                $hide = (int) $victims[0]->id;

                $this->line(sprintf('q%d unhide=%d(%d) hide=%d(%d)', $qid, $unhide, $candidates[0]->body_len, $hide, $victims[0]->body_len));

                if ($apply) {
                    $svc->snapshot($run, 'answer', [$unhide, $hide], 'b3c');
                    $now = now();
                    DB::table('answers')->where('id', $unhide)->update(['removed_at' => null, 'hidden_at' => null]);
                    DB::table('answers')->where('id', $hide)->update(['removed_at' => $now, 'hidden_at' => $now]);

                    // A swap changes which answers are visible, so their comment sets must
                    // follow: the restored answer is brought onto its stored target, and the
                    // retired one has its whole comment set hidden.
                    $this->fixGroup('answer_comments', $svc, $unhide, 'answer_id', $commentTargets, $run, true, $commentUnder, $this->targetFor('answers', $unhide, 'target_comments', $svc, $commentTargets, false));
                    DB::table('answer_comments')->where('answer_id', $hide)->whereNull('removed_at')->whereNull('hidden_at')
                        ->update(['removed_at' => $now, 'hidden_at' => $now]);
                }
                $this->line('swaps++');
            }
        }

        if ($apply) {
            [$c2, $t2] = $this->bucketCounts();
            $after2 = [];
            foreach ($targets as $k => $t) {
                $after2[$k] = $t2 > 0 ? round(($c2[$k] / $t2) * 100, 1) : 0;
            }
            $this->line('bucket shares after: '.json_encode($after2));
        }

        // 0.2 guard: assert the visible answer count did not drift.
        $visibleAfter = (int) DB::table('answers')->whereNull('removed_at')->whereNull('hidden_at')->count();
        if ($visibleBefore !== $visibleAfter) {
            $this->error(sprintf('LEAK: visible answers drifted %d -> %d (%+d).', $visibleBefore, $visibleAfter, $visibleAfter - $visibleBefore));
        } else {
            $this->line('visible answers unchanged: '.$visibleBefore);
        }

        return self::SUCCESS;
    }

    /** @return array{0:array<string,int>,1:int} */
    private function bucketCounts(): array
    {
        $rows = DB::select('SELECT CASE WHEN L<120 THEN 1 WHEN L<200 THEN 2 WHEN L<400 THEN 3 ELSE 4 END b, COUNT(*) c FROM (SELECT LENGTH(TRIM(a.body)) L FROM answers a JOIN questions q ON q.id = a.question_id WHERE q.imported_author_id IS NOT NULL AND a.hidden_at IS NULL AND a.removed_at IS NULL AND a.published_at IS NOT NULL) x GROUP BY b');
        $map = [1 => '<120', 2 => '120-199', 3 => '200-399', 4 => '400+'];
        $out = ['<120' => 0, '120-199' => 0, '200-399' => 0, '400+' => 0];
        $total = 0;
        foreach ($rows as $r) {
            $out[$map[(int) $r->b]] = (int) $r->c;
            $total += (int) $r->c;
        }

        return [$out, $total];
    }

    private function bucket(int $len): string
    {
        return $len < 120 ? '<120' : ($len < 200 ? '120-199' : ($len < 400 ? '200-399' : '400+'));
    }

    private function lenBucket(int $len, string $mode): string
    {
        if ($mode === 'comment') {
            return $len < 40 ? '<40' : ($len < 400 ? '40-399' : '400+');
        }

        return $this->bucket($len);
    }

    private function commentShareShort(): float
    {
        $r = DB::selectOne('SELECT COUNT(*) t, SUM(CASE WHEN CHAR_LENGTH(TRIM(body)) < 40 THEN 1 ELSE 0 END) s FROM answer_comments WHERE hidden_at IS NULL AND removed_at IS NULL');

        return ((int) $r->t) > 0 ? ((int) $r->s / (int) $r->t) * 100 : 0;
    }

    private function commentShareLong(): float
    {
        $r = DB::selectOne('SELECT COUNT(*) t, SUM(CASE WHEN CHAR_LENGTH(TRIM(body)) > 400 THEN 1 ELSE 0 END) s FROM answer_comments WHERE hidden_at IS NULL AND removed_at IS NULL');

        return ((int) $r->t) > 0 ? ((int) $r->s / (int) $r->t) * 100 : 0;
    }

    /**
     * Bring one group onto the band, drawn on the full base. Unhide clears hidden_at only,
     * so a row that carries both flags stays removed.
     */
    private function fixGroup(string $table, ArchiveRetrofit $svc, int $ownerId, ?string $fk, array $band, string $run, bool $apply, array $underBuckets = [], ?int $want = null): void
    {
        $mode = $table === 'answers' ? 'answer' : 'comment';
        $where = $fk === null ? 'question_id' : $fk;
        $all = DB::table($table)->where($where, $ownerId)
            ->selectRaw('id, removed_at, hidden_at, LENGTH(TRIM(body)) AS body_len')->get()->all();
        $base = count($all);
        if ($base === 0) {
            return;
        }
        $visible = array_values(array_filter($all, fn ($r) => $r->removed_at === null && $r->hidden_at === null));
        $want ??= $svc->target($base, $band);
        $want = max(0, min($base, $want));
        $delta = $want - count($visible);
        if ($delta === 0) {
            return;
        }
        if ($delta > 0) {
            // Any hidden row is a candidate: our own removed rows (clear both flags) and
            // pre-hidden import rows (clear hidden_at only).
            $cands = array_values(array_filter($all, fn ($r) => $r->hidden_at !== null));
            if ($cands === []) {
                return;
            }
            usort($cands, function ($a, $b) use ($underBuckets, $mode) {
                $ua = in_array($this->lenBucket((int) $a->body_len, $mode), $underBuckets, true) ? 0 : 1;
                $ub = in_array($this->lenBucket((int) $b->body_len, $mode), $underBuckets, true) ? 0 : 1;
                if ($ua !== $ub) {
                    return $ua <=> $ub;
                }

                return $mode === 'comment' ? $a->body_len <=> $b->body_len : $b->body_len <=> $a->body_len;
            });
            $take = array_slice($cands, 0, $delta);
            $this->line(sprintf('%s:%d unhide %d (base=%d visible=%d target=%d)', $table, $ownerId, count($take), $base, count($visible), $want));
            if ($apply) {
                $svc->snapshot($run, $table === 'answers' ? 'answer' : 'comment', array_map(fn ($r) => (int) $r->id, $take), 'fixcount.unhide');
                $ours = array_map(fn ($r) => (int) $r->id, array_filter($take, fn ($r) => $r->removed_at !== null));
                $pre = array_map(fn ($r) => (int) $r->id, array_filter($take, fn ($r) => $r->removed_at === null));
                if ($ours !== []) {
                    DB::table($table)->whereIn('id', $ours)->update(['removed_at' => null, 'hidden_at' => null]);
                }
                if ($pre !== []) {
                    DB::table($table)->whereIn('id', $pre)->update(['hidden_at' => null]);
                }
            }

            return;
        }
        $drop = $visible;
        usort($drop, fn ($a, $b) => $a->body_len <=> $b->body_len);
        $drop = array_slice($drop, 0, -$delta);
        $this->line(sprintf('%s:%d hide %d (base=%d visible=%d target=%d)', $table, $ownerId, count($drop), $base, count($visible), $want));
        if ($apply) {
            $svc->snapshot($run, $table === 'answers' ? 'answer' : 'comment', array_map(fn ($r) => (int) $r->id, $drop), 'fixcount.hide');
            $now = now();
            DB::table($table)->whereIn('id', array_map(fn ($r) => (int) $r->id, $drop))->update(['removed_at' => $now, 'hidden_at' => $now]);
        }
    }

    /** Stored target, drawn and persisted once when --redraw is in force. */
    private function targetFor(string $table, int $id, string $column, ArchiveRetrofit $svc, array $band, bool $store): ?int
    {
        $row = DB::table($table)->where('id', $id)->first(['id', $column]);
        if ($row === null) {
            return null;
        }
        $base = $table === 'questions'
            ? (int) DB::table('answers')->where('question_id', $id)->count()
            // Draw on the full comment base, not the current visible count: the base does
            // not move when comments are hidden, so the stored target is a stable fixed
            // point and a re-run is a no-op. Drawing on the visible count shrinks every run.
            : (int) DB::table('answer_comments')->where('answer_id', $id)->count();
        if ($base === 0) {
            return 0;
        }
        $stored = $row->{$column} ?? null;
        if ($stored !== null && ! $store) {
            return (int) $stored;
        }
        $want = $svc->target($base, $band);
        if ($store) {
            DB::table($table)->where('id', $id)->update([$column => $want]);
        }

        return $want;
    }
}
