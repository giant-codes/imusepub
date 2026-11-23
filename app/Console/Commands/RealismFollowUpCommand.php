<?php

namespace App\Console\Commands;

use App\Services\Realism\PhraseLog;
use App\Services\Realism\RealismState;
use App\Services\Realism\RosterService;
use App\Support\Realism\Weighted;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Post-publish life: a small share of published threads get a late reply, an OP
 * edit (which fires dateModified naturally), a deleted-answer placeholder or a lock.
 * Each thread is touched at most once.
 */
class RealismFollowUpCommand extends Command
{
    protected $signature = 'realism:follow-up {--limit=40 : Max threads per run} {--recent-days=30 : Only threads younger than this} {--min-age-days=2 : Only threads at least this old}';

    protected $description = 'Apply one-shot post-publish life events to recent threads';

    public function handle(RosterService $roster, PhraseLog $phrases, RealismState $state): int
    {
        $cfg = config('realism.follow_up');
        $done = (array) $state->get('follow_up_done', []);
        $limit = max(1, (int) $this->option('limit'));

        $questions = DB::table('questions as q')
            ->where('q.audience', 'public')->whereNull('q.hidden_at')->whereNotNull('q.published_at')
            ->where('q.published_at', '>=', now()->subDays((int) $this->option('recent-days')))
            ->where('q.published_at', '<=', now()->subDays((int) $this->option('min-age-days')))
            ->when(config('realism.followup_scope', 'seeded') === 'seeded', fn ($query) => $query
                ->whereExists(fn ($sub) => $sub->selectRaw('1')->from('scheduled_discussions as sd')->whereColumn('sd.published_question_id', 'q.id')))
            ->orderByDesc('q.published_at')
            ->limit($limit * 3)
            ->select('q.id', 'q.title', 'q.published_at', 'q.user_id', 'q.updated_at', 'q.body')
            ->get()
            ->filter(fn ($q) => ! isset($done[$q->id]))
            ->take($limit);

        $replies = 0;
        $edits = 0;
        $deletes = 0;

        foreach ($questions as $q) {
            $published = Carbon::parse((string) $q->published_at);
            $topicIds = DB::table('question_topics')->where('question_id', $q->id)->pluck('topic_id')->all();
            $topicName = $topicIds ? (string) DB::table('topics')->where('id', $topicIds[0])->value('name') : 'general';

            if (Weighted::chance((float) $cfg['late_reply_chance'])) {
                $replies += $this->lateReply($roster, $phrases, $q, $topicIds, $topicName, $published);
            }
            if (Weighted::chance((float) $cfg['op_edit_chance'])) {
                $edits += $this->opEdit($q, $published);
            }
            if (Weighted::chance((float) $cfg['delete_answer_chance'])) {
                $deletes += $this->deleteAnswer($q);
            }

            $done[$q->id] = now()->toIso8601String();
        }

        // Keep the done-map bounded to the recent window.
        $cut = now()->subDays(90)->toIso8601String();
        $state->set('follow_up_done', array_filter($done, fn ($iso) => $iso >= $cut));

        $pruned = $phrases->prune();

        $this->info(sprintf(
            'Follow-up [scope=%s]: %d late reply(ies), %d OP edit(s), %d deleted answer(s), %d phrase row(s) pruned.',
            config('realism.followup_scope', 'seeded'), $replies, $edits, $deletes, $pruned
        ));

        return self::SUCCESS;
    }

    private function lateReply(RosterService $roster, PhraseLog $phrases, object $q, array $topicIds, string $topicName, Carbon $published): int
    {
        $answer = DB::table('answers')->where('question_id', $q->id)->whereNull('hidden_at')->orderByDesc('id')->first();
        if (! $answer) {
            return 0;
        }
        $answerAuthor = (int) $answer->user_id;
        $authors = $roster->pick(1, $topicIds, now(), [$answerAuthor]);
        if ($authors === []) {
            return 0;
        }

        $when = $published->copy()->addDays(Weighted::int((int) config('realism.follow_up.late_reply_days_min', 3), (int) config('realism.follow_up.late_reply_days_max', 30)));
        if ($when->greaterThan(now())) {
            $when = now()->subMinutes(Weighted::int(5, 600));
        }

        $body = $phrases->isDuplicate('reply', 'x') ? '' : '';
        $attempts = 0;
        do {
            $body = app(\App\Services\Realism\VoiceRenderer::class)->renderReply($authors[0]['voice'], ['topic' => $topicName]);
        } while ($phrases->isDuplicate('reply', $body) && $attempts++ < 3);

        $cid = DB::table('answer_comments')->insertGetId([
            'answer_id' => (int) $answer->id, 'user_id' => $authors[0]['user_id'], 'imported_author_id' => null, 'imported_author_status' => null,
            'parent_id' => null, 'body' => $body, 'depth' => 0, 'edited_once' => 0, 'created_at' => $when, 'hidden_at' => null,
        ]);
        $phrases->remember('reply', $body, (int) $cid);

        return 1;
    }

    private function opEdit(object $q, Carbon $published): int
    {
        $when = $published->copy()->addHours(Weighted::int((int) config('realism.follow_up.op_edit_hours_min', 1), (int) config('realism.follow_up.op_edit_hours_max', 48)));
        if ($when->greaterThan(now())) {
            $when = now()->subMinutes(Weighted::int(5, 600));
        }
        $body = (string) $q->body;
        if (str_contains($body, 'edit:') === false) {
            $suffix = Weighted::chance(0.5) ? ' edit: typos.' : ' update: got a cleaner result on a second run.';
            $body = rtrim($body).$suffix;
            if (mb_strlen($body) < (int) config('realism.body.min_length', 120)) {
                $body = str_pad($body, (int) config('realism.body.min_length', 120), ' ');
            }
        }
        DB::table('questions')->where('id', $q->id)->update([
            'body' => $body,
            'edited_once' => 1,
            'updated_at' => $when,
        ]);

        return 1;
    }

    private function deleteAnswer(object $q): int
    {
        $answer = DB::table('answers')->where('question_id', $q->id)->whereNull('hidden_at')
            ->where('body', '<>', '[deleted]')->orderBy('id')->first();
        if (! $answer) {
            return 0;
        }
        DB::table('answers')->where('id', $answer->id)->update(['body' => '[deleted]']);

        return 1;
    }
}
