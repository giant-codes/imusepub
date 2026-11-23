<?php

namespace App\Console\Commands;

use App\Services\Realism\RealismLint;
use App\Services\Realism\RealismState;
use App\Support\Realism\Weighted;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Phase 8 empirical run: schedule throwaway items, then drive the REAL publish
 * command (so lint, the accumulation window and the status='failed' branch are all
 * exercised), and finally lint the result.
 */
class RealismDemoCommand extends Command
{
    protected $signature = 'realism:demo
        {--count=10 : Items to schedule}
        {--stagger=0 : Spread scheduled_at across this many minutes}
        {--with-failure : Also schedule one deliberately-invalid item}
        {--purge : Delete all demo items and exit}
        {--schedule-only : Insert rows and let the cron publish them}
        {--prod : Permit running in the production environment}
        {--force : Same as --prod, but also overrides the prod guard}
        {--keep : Leave the items in place (informational)}';

    protected $description = 'Schedule + publish a throwaway realism batch through the real command. Output is PERMANENT: nothing auto-purges, `--purge` removes it explicitly, and --prod guards production.';

    public function handle(RealismState $state): int
    {
        if (app()->environment('production') && ! $this->option('prod') && ! $this->option('force')) {
            $this->error('Environment is production. Re-run with --prod (or --force) to proceed.');

            return self::FAILURE;
        }

        if ($this->option('purge')) {
            return $this->purge($state);
        }

        if (DB::table('realism_authors')->count() === 0) {
            $this->error('Roster is empty — run realism:roster first.');

            return self::FAILURE;
        }

        $topics = DB::table('topics as t')
            ->join('question_topics as qt', 'qt.topic_id', '=', 't.id')
            ->join('questions as q', 'q.id', '=', 'qt.question_id')
            ->where('q.audience', 'public')->whereNull('q.hidden_at')
            ->selectRaw('t.id, t.name, COUNT(*) AS c')->groupBy('t.id', 't.name')
            ->orderByDesc('c')->limit(3)->get();
        if ($topics->count() === 0) {
            $this->error('No topics found.');

            return self::FAILURE;
        }

        $count = max(1, (int) $this->option('count'));
        $stagger = max(0, (int) $this->option('stagger'));
        $stamp = now()->format('H:i');
        $scheduledIds = [];

        for ($i = 1; $i <= $count; $i++) {
            $topic = $topics[(int) floor(($i - 1) % $topics->count())];
            $at = $stagger > 0
                ? now()->subMinutes((int) round($stagger * (1 - (($i - 1) / max(1, $count - 1)))))
                : now();
            $scheduledIds[] = $this->schedule(
                (string) $topic->name,
                [(int) $topic->id],
                $this->title((string) $topic->name, $stamp, $i),
                $this->body((string) $topic->name),
                $at,
            );
        }

        if ($this->option('with-failure')) {
            $scheduledIds[] = $this->schedule(
                (string) $topics[0]->name,
                [(int) $topics[0]->id],
                'Demo deliberate failure item',
                'Too short.', // < 120 chars -> fails assertPublishable('body')
                now(),
            );
        }

        $this->line('scheduled ids: '.implode(',', $scheduledIds));

        if ($this->option('schedule-only')) {
            $this->info('Scheduled '.count($scheduledIds).' item(s); cron will publish them.');

            return self::SUCCESS;
        }

        $this->line('running: discussions:publish-scheduled');
        $this->call('discussions:publish-scheduled', ['--ignore-min-batch' => true]);

        $questionIds = [];
        $failed = [];
        foreach ($scheduledIds as $id) {
            $row = DB::table('scheduled_discussions')->where('id', $id)->first(['status', 'published_question_id', 'last_error']);
            if ($row && $row->status === 'published' && (int) $row->published_question_id > 0) {
                $questionIds[] = (int) $row->published_question_id;
            } else {
                $failed[] = sprintf('#%d status=%s error=%s', $id, $row->status ?? 'missing', $row->last_error ?? '-');
            }
        }

        $this->info('Published '.count($questionIds).' of '.count($scheduledIds).' item(s).');
        if ($failed !== []) {
            $this->warn('Failed branch exercised: '.implode(' | ', $failed));
        }
        $this->renderRows($questionIds);

        if ($questionIds !== []) {
            $result = app(RealismLint::class)->lintBatch($questionIds);
            foreach ($result['checks'] as $name => $check) {
                $tag = $check['skipped'] ? '<comment>SKIP</comment>' : ($check['ok'] ? '<info>PASS</info>' : '<error>FAIL</error>');
                $this->line(sprintf('%s %-28s %s', $tag, $name, $check['detail']));
            }
        }

        if (DB::table('jobs')->count() > 0) {
            $this->line('Queued notifications pending: '.DB::table('jobs')->count().' (run `php artisan queue:work --stop-when-empty`).');
        }

        return self::SUCCESS;
    }

    /** @param  list<int>  $topicIds */
    private function schedule(string $topicName, array $topicIds, string $title, string $body, \Illuminate\Support\Carbon $at): int
    {
        return (int) DB::table('scheduled_discussions')->insertGetId([
            'scheduled_at' => $at->format('Y-m-d H:i:s'),
            'status' => 'scheduled',
            'payload' => json_encode([
                'demo' => true,
                'question' => ['title' => $title, 'body' => $body, 'user_id' => null, 'author_name' => null],
                'answers' => [],
                'topic_ids' => $topicIds,
            ], JSON_THROW_ON_ERROR),
            'created_by_admin_id' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** @param  list<int>  $questionIds */
    private function renderRows(array $questionIds): void
    {
        if ($questionIds === []) {
            return;
        }
        $rows = [];
        foreach ($questionIds as $qid) {
            $q = DB::table('questions')->where('id', $qid)->first(['id', 'title', 'user_id', 'published_at']);
            $childTimes = DB::table('answers')->where('question_id', $qid)->pluck('published_at')
                ->merge(DB::table('answer_comments as c')->join('answers as a', 'a.id', '=', 'c.answer_id')->where('a.question_id', $qid)->pluck('c.created_at'));
            $rows[] = [
                $qid,
                substr((string) $q->title, 0, 32),
                '@'.DB::table('users')->where('id', $q->user_id)->value('username'),
                (string) $q->published_at,
                DB::table('answers')->where('question_id', $qid)->count(),
                DB::table('answer_comments as c')->join('answers as a', 'a.id', '=', 'c.answer_id')->where('a.question_id', $qid)->count(),
                $childTimes->unique()->count() === $childTimes->count() ? 'unique' : 'COLLISION',
            ];
        }
        $this->table(['id', 'title', 'op', 'published_at', 'ans', 'reps', 'child times'], $rows);
    }

    private function title(string $topic, string $stamp, int $i): string
    {
        $optimized = [
            'How Do You Handle '.ucfirst($topic).' Without Wasting Attempts?',
            'What Actually Decides '.ucfirst($topic).' In Practice?',
            'Is '.ucfirst($topic).' Worth It In '.date('Y').'?',
        ];
        $raw = [
            strtolower($topic).' keeps drifting, anyone else',
            'quick one about '.$topic.' and how you run it, because mine keeps breaking',
            'so what is the actual deal with '.$topic,
        ];
        $base = Weighted::chance((float) config('realism.title.non_optimized_share', 0.25))
            ? $raw[Weighted::int(0, count($raw) - 1)]
            : $optimized[Weighted::int(0, count($optimized) - 1)];

        $title = rtrim($base, '?').' (demo '.$stamp.'-'.$i.')';
        if (mb_strlen($title) < (int) config('realism.title.min_length', 20)) {
            $title .= ' discussion';
        }

        return $title;
    }

    private function body(string $topic): string
    {
        return 'Been running '.$topic.' across a couple of setups for a few months now and the results keep moving. '
            .'Trying to work out what actually decides the outcome here, and whether anyone has a routine that survives a change on the other side. '
            .'Sharing whatever you have would help.';
    }

    /** Delete every demo artifact. Idempotent; leaves zero orphans. */
    private function purge(RealismState $state): int
    {
        $scheduledIds = DB::table('scheduled_discussions')->where('payload', 'like', '%"demo":true%')->pluck('id')->all();
        $byRef = DB::table('scheduled_discussions')->whereIn('id', $scheduledIds)->pluck('published_question_id')->filter()->all();
        $byTitle = DB::table('questions')->where('title', 'like', '%(demo %')->pluck('id')->all();
        $questionIds = array_values(array_unique(array_map('intval', array_merge($byRef, $byTitle))));

        if ($questionIds === [] && $scheduledIds === []) {
            $this->info('Nothing to purge.');

            return self::SUCCESS;
        }

        $answerIds = $questionIds === [] ? [] : DB::table('answers')->whereIn('question_id', $questionIds)->pluck('id')->all();
        $commentIds = $answerIds === [] ? [] : DB::table('answer_comments')->whereIn('answer_id', $answerIds)->pluck('id')->all();

        DB::transaction(function () use ($questionIds, $scheduledIds, $answerIds, $commentIds): void {
            if ($commentIds !== []) {
                DB::table('comment_likes')->whereIn('comment_id', $commentIds)->delete();
                DB::table('answer_comments')->whereIn('id', $commentIds)->delete();
            }
            if ($answerIds !== []) {
                DB::table('answer_likes')->whereIn('answer_id', $answerIds)->delete();
                DB::table('answers')->whereIn('id', $answerIds)->delete();
            }
            if ($questionIds !== []) {
                DB::table('question_likes')->whereIn('question_id', $questionIds)->delete();
                DB::table('question_topics')->whereIn('question_id', $questionIds)->delete();
                DB::table('question_seo')->whereIn('question_id', $questionIds)->delete();
                DB::table('questions')->whereIn('id', $questionIds)->delete();
            }
            if ($scheduledIds !== []) {
                DB::table('scheduled_discussions')->whereIn('id', $scheduledIds)->delete();
            }
            $ids = array_merge($answerIds, $commentIds);
            if ($ids !== []) {
                DB::table('realism_phrase_log')->whereIn('content_id', $ids)->delete();
            }
        });

        $state->dirtySitemap('main');

        $orphanAnswers = DB::table('answers')->whereIn('id', $answerIds)->count();
        $this->info(sprintf(
            'Purged %d demo question(s), %d answer(s), %d comment(s), %d scheduled row(s). Orphan answers left: %d.',
            count($questionIds), count($answerIds), count($commentIds), count($scheduledIds), $orphanAnswers
        ));

        return self::SUCCESS;
    }
}
