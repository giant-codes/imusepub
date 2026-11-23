<?php

namespace App\Console\Commands;

use App\Services\Realism\ArchiveRetrofit;
use App\Services\Realism\RealismState;
use App\Support\LikeCount;
use App\Support\RankScore;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Archive retrofit: B2 timestamps, B3 answer reshape, B3b comment reduction.
 * --dry-run prints the plan; --apply performs it. Snapshots precede every mutation.
 */
class RealismArchiveCommand extends Command
{
    protected $signature = 'realism:archive
        {--dry-run : Compute and print only (default)}
        {--apply : Perform the changes}
        {--steps=b2,b3,b3b : Which steps to run}
        {--limit=0 : Max questions this pass (0 = all)}
        {--chunk=200 : Questions per chunk}
        {--resume : Continue from the state table}
        {--run= : Explicit run id}
        {--no-snapshot : Do not write snapshot rows}
        {--debug-qid= : Print per-answer band draws for this question}
        {--prod : Permit running in production}
        {--force : Alias for --prod}';

    protected $description = 'Plan or apply the archive retrofit (B2 timestamps, B3 answers, B3b comments)';

    public function handle(RealismState $state, ArchiveRetrofit $svc): int
    {
        $apply = (bool) $this->option('apply');
        $chunk = max(1, (int) $this->option('chunk'));

        if (app()->environment('production') && ! $this->option('prod') && ! $this->option('force')) {
            $this->error('Environment is production. Re-run with --prod (or --force).');
            $this->line('Dry-run is still safe: pass --dry-run (default) with --prod to inspect first.');

            return self::FAILURE;
        }
        $limit = max(0, (int) $this->option('limit'));
        $run = (string) ($this->option('run') ?: now()->format('YmdHis'));
        $steps = array_filter(array_map('trim', explode(',', (string) $this->option('steps'))));
        $afterId = $this->option('resume') ? (int) $state->get('archive_last_question_id', 0) : 0;
        $runStart = now();
        $answerBand = (array) config('realism.archive.target_distribution');
        $commentBand = (array) config('realism.archive.comment_target_distribution');

        if (DB::table('answers')->whereNull('body_hash')->exists()) {
            $this->warn('body_hash not fully populated — run realism:archive:hash first.');
        }

        $svc->loadDuplicates();
        $this->line(sprintf('# realism:archive run=%s mode=%s steps=%s limit=%d chunk=%d from_qid=%d',
            $run, $apply ? 'APPLY' : 'dry-run', implode(',', $steps), $limit, $chunk, $afterId));

        $stats = ['q' => 0, 'hide' => 0, 'chide' => 0, 'moved' => 0, 'kept_len' => []];
        $debugQid = (int) ($this->option('debug-qid') ?: 0) ?: null;
        $lastId = $afterId;

        while (true) {
            $rows = DB::table('questions')->whereNotNull('imported_author_id')->where('id', '>', $lastId)
                ->orderBy('id')->limit($chunk)->get(['id', 'published_at']);
            if ($rows->isEmpty()) {
                break;
            }

            if ($apply && in_array('b2', $steps, true)) {
                foreach ($rows->pluck('published_at')->filter()->map(fn ($d) => substr((string) $d, 0, 10))->unique() as $date) {
                    $svc->spreadDay((string) $date);
                }
            }

            foreach ($rows as $q) {
                if ($limit > 0 && $stats['q'] >= $limit) {
                    break 2;
                }
                $lastId = (int) $q->id;
                $qAt = Carbon::parse((string) DB::table('questions')->where('id', $q->id)->value('published_at'));
                $answers = $svc->answers((int) $q->id);
                $plan = $svc->plan($answers, $answerBand);
                $kept = array_flip($plan['keep']);

                $beforeComments = 0;
                $afterComments = 0;
                $commentHide = [];
                $qCommentCounts = [];
                $qb = ['<120' => 0, '120-199' => 0, '200-399' => 0, '400+' => 0];
                $answerIds = array_map(fn ($a) => (int) $a->id, $answers);
                if ($answerIds !== []) {
                    $beforeComments = (int) DB::table('answer_comments')->whereIn('answer_id', $answerIds)->whereNull('removed_at')->count();
                }
                foreach ($answers as $a) {
                    if (isset($kept[(int) $a->id])) {
                        $cplan = $svc->planComments((int) $a->id, $commentBand);
                        $afterComments += count($cplan['keep']);
                        $qCommentCounts[] = count($cplan['keep']);
                        if ($debugQid !== null && (int) $q->id === $debugQid) {
                            $this->line(sprintf('    answer %d available=%d drawn=%d hide=%d', $a->id, $cplan['available'], $cplan['drawn'], count($cplan['hide'])));
                        }
                        $commentHide = array_merge($commentHide, $cplan['hide']);
                        $l = (int) $a->body_len;
                        $qb[$l < 120 ? '<120' : ($l < 200 ? '120-199' : ($l < 400 ? '200-399' : '400+'))]++;
                    }
                }

                $likesBefore = 0;
                $likesAfter = 0;
                foreach ($answers as $a) {
                    $likesBefore += (int) $a->like_count;
                    if (isset($kept[(int) $a->id])) {
                        $likesAfter += (int) $a->like_count;
                        $stats['kept_len'][] = (int) $a->body_len;
                    }
                }

                $this->line(sprintf(
                    'q%d visible=%d keep=%d hide=%d q_likes=%d ans_likes=%d->%d comments=%d->%d published=%s',
                    $q->id, count($answers), count($plan['keep']), count($plan['hide']),
                    LikeCount::question((int) $q->id), $likesBefore, $likesAfter,
                    $beforeComments, $afterComments, (string) $q->published_at
                ));
                $cc = array_count_values($qCommentCounts);
                ksort($cc);
                $this->line('    kept-len '.json_encode($qb).' | kept-comments '.json_encode($cc));

                if ($apply) {
                    if (! $this->option('no-snapshot')) {
                        // b2 rewrites timestamps on the question, its answers AND their comments.
                        $svc->snapshot($run, 'question', [(int) $q->id], 'b2', false);
                        $svc->snapshot($run, 'answer', array_map(fn ($a) => (int) $a->id, $answers), 'b2', false);
                        $svc->snapshot($run, 'comment', DB::table('answer_comments')
                            ->whereIn('answer_id', array_map(fn ($a) => (int) $a->id, $answers))
                            ->whereNull('removed_at')->pluck('id')->all(), 'b2', false);
                    }
                    if (in_array('b2', $steps, true)) {
                        $stats['moved'] += $svc->spreadChildren((int) $q->id, $qAt, now());
                        $svc->enforceQuestionEquality((int) $q->id);
                        RankScore::recompute((int) $q->id);
                    }
                    if (in_array('b3', $steps, true)) {
                        $stats['hide'] += $svc->hideAnswers($plan['hide'], $run);
                    }
                    if (in_array('b3b', $steps, true)) {
                        $stats['chide'] += $svc->hideComments($commentHide, $run);
                    }
                }

                $stats['q']++;
            }

            $state->set('archive_last_question_id', $lastId);
            if ($stats['q'] > 0 && $stats['q'] % 2000 === 0) {
                $this->info(sprintf('  progress: %d questions, %d answers hidden, last qid %d', $stats['q'], $stats['hide'], $lastId));
            }
            if ($limit > 0 && $stats['q'] >= $limit) {
                break;
            }
        }

        $b = ['<120' => 0, '120-199' => 0, '200-399' => 0, '400+' => 0];
        foreach ($stats['kept_len'] as $l) {
            $b[$l < 120 ? '<120' : ($l < 200 ? '120-199' : ($l < 400 ? '200-399' : '400+'))]++;
        }

        $this->newLine();
        $this->line('kept answer length buckets (this run): '.json_encode($b));

        // Metrics scoped to questions this run actually touched.
        if ($apply) {
            $touched = DB::table('answers')->where('removed_at', '>=', $runStart)->distinct()->pluck('question_id')->all();
            if ($touched !== []) {
                $rows = DB::select(
                    'SELECT CASE WHEN cnt=1 THEN \'1\' WHEN cnt=2 THEN \'2\' WHEN cnt=3 THEN \'3\' WHEN cnt=4 THEN \'4\' '
                    .'WHEN cnt<=7 THEN \'5-7\' WHEN cnt<=12 THEN \'8-12\' WHEN cnt<=20 THEN \'13-20\' ELSE \'21+\' END k, COUNT(*) c '
                    .'FROM (SELECT (SELECT COUNT(*) FROM answers a WHERE a.question_id=q.id AND a.hidden_at IS NULL AND a.removed_at IS NULL AND a.published_at IS NOT NULL) cnt '
                    .'FROM questions q WHERE q.id IN ('.implode(',', array_map('intval', $touched)).')) x GROUP BY k'
                );
                $this->line('touched-questions band distribution: '.json_encode(array_combine(array_map(fn ($r) => $r->k, $rows), array_map(fn ($r) => (int) $r->c, $rows))));
            }
        }

        $this->info(sprintf('questions=%d answers_hidden=%d comments_hidden=%d rows_moved=%d run=%s mode=%s',
            $stats['q'], $stats['hide'], $stats['chide'], $stats['moved'], $run, $apply ? 'APPLY' : 'dry-run'));

        return self::SUCCESS;
    }
}
