<?php

namespace App\Services;

use App\Exceptions\PublishValidationException;
use App\Jobs\SendScheduledDiscussionNotifications;
use App\Services\Realism\DistributionEngine;
use App\Services\Realism\PhraseLog;
use App\Services\Realism\RealismState;
use App\Services\Realism\RosterService;
use App\Services\Realism\VoiceRenderer;
use App\Support\RankScore;
use App\Support\Realism\Weighted;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Publishes a due scheduled discussion as a realistic, fully-formed thread.
 *
 * Every author is a real `users` row; the shape of the thread (answers, replies,
 * likes, timing, voice) is drawn from the realism layer. The whole item lands in one
 * transaction, retried safely, and nothing public ever reveals that it was scheduled.
 */
class ScheduledDiscussionPublisher
{
    public function __construct(
        private RosterService $roster,
        private DistributionEngine $engine,
        private VoiceRenderer $voice,
        private PhraseLog $phrases,
        private RealismState $state,
    ) {}

    /** Publish one due item as a single transaction, making retries safe. */
    public function publish(int $id): bool
    {
        try {
            $published = DB::transaction(function () use ($id): ?array {
                $item = DB::table('scheduled_discussions')->where('id', $id)->lockForUpdate()->first();
                if (! $item) {
                    return null;
                }
                // A retried transaction finds the row already flipped by the prior attempt.
                if ($item->status === 'published' && $item->published_question_id) {
                    return $this->existingResult((int) $item->published_question_id);
                }
                if ($item->status !== 'scheduled' || Carbon::parse($item->scheduled_at)->isFuture()) {
                    return null;
                }

                $payload = json_decode($item->payload, true, flags: JSON_THROW_ON_ERROR);
                $question = $payload['question'] ?? null;
                if (! is_array($question)) {
                    throw new \UnexpectedValueException('The scheduled question payload is missing.');
                }

                $at = now();
                $this->assertPublishable($payload, $question, $at);

                $result = $this->materialise($payload, $question, $at);

                DB::table('scheduled_discussions')->where('id', $id)->update([
                    'status' => 'published',
                    'published_question_id' => $result['question_id'],
                    'published_at' => $at,
                    'last_error' => null,
                    'updated_at' => $at,
                ]);

                return $result;
            }, 3);
        } catch (Throwable $exception) {
            // Name the failing field when the gate rejected the item, so the batch runner's
            // last_error says which rule tripped rather than just paraphrasing it.
            $error = $exception instanceof PublishValidationException
                ? $exception->field.': '.$exception->getMessage()
                : $exception->getMessage();

            DB::table('scheduled_discussions')->where('id', $id)->where('status', 'scheduled')->update([
                'status' => 'failed',
                'last_error' => Str::limit($error, 490),
                'updated_at' => now(),
            ]);
            Log::error('Scheduled discussion publication failed.', ['scheduled_discussion_id' => $id, 'exception' => $exception]);

            return false;
        }

        if ($published === null) {
            return false;
        }

        $this->state->dirtySitemap('main');

        // Side effects run off the publish path. A retried transaction already notified.
        if (empty($published['already'])) {
            try {
                SendScheduledDiscussionNotifications::dispatch($published)->afterCommit();
            } catch (Throwable $exception) {
                Log::warning('Scheduled discussion notification dispatch failed.', ['question_id' => $published['question_id'], 'exception' => $exception]);
            }
        }

        return true;
    }

    /**
     * Minimal result for a row a previous attempt already published, so a retried
     * transaction still reports success without re-inserting anything.
     *
     * @return array{question_id:int,question_user_id:?int,title:string,answer_ids:list<array{id:int,user_id:int}>,topic_ids:list<int>,already:bool}
     */
    private function existingResult(int $questionId): array
    {
        $question = DB::table('questions')->where('id', $questionId)->first(['user_id', 'title']);

        return [
            'question_id' => $questionId,
            'question_user_id' => $question?->user_id !== null ? (int) $question->user_id : null,
            'title' => (string) ($question->title ?? ''),
            'answer_ids' => DB::table('answers')->where('question_id', $questionId)->get(['id', 'user_id'])
                ->map(fn ($a) => ['id' => (int) $a->id, 'user_id' => (int) $a->user_id])->all(),
            'topic_ids' => [],
            'already' => true,
        ];
    }

    /**
     * Gate that must pass inside the transaction before any insert. Throws a
     * PublishValidationException naming the failing field.
     *
     * @param  array<string,mixed>  $payload
     * @param  array<string,mixed>  $question
     */
    public function assertPublishable(array $payload, array $question, Carbon $at): void
    {
        $title = trim((string) ($question['title'] ?? ''));
        $minTitle = (int) config('realism.title.min_length', 20);
        if (mb_strlen($title) < $minTitle) {
            throw PublishValidationException::for('title', "Title must be at least {$minTitle} characters.");
        }

        $body = trim((string) ($question['body'] ?? ''));
        $minBody = (int) config('realism.body.min_length', 120);
        if (mb_strlen($body) < $minBody) {
            throw PublishValidationException::for('body', "Body must be at least {$minBody} characters.");
        }

        // Topics drive affinity but are not a hard gate — an item with none still publishes.
        $topicIds = array_values(array_unique(array_map('intval', $payload['topic_ids'] ?? [])));
        if ($topicIds !== []) {
            $exists = DB::table('topics')->whereIn('id', $topicIds)->exists();
            if (! $exists) {
                throw PublishValidationException::for('topic_ids', 'Topics reference ids that no longer exist.');
            }
        }

        // If the payload names an author it must be a real, eligible, pre-existing user.
        // v2 may name one per record, and a wrong id here used to null-dereference deeper in
        // materialise() — so every named author is resolved against the roster FIRST.
        $v2 = (int) ($payload['payload_version'] ?? 1) >= 2;

        $named = [];
        $opId = ! empty($question['author_user_id'])
            ? (int) $question['author_user_id']
            : (! empty($question['user_id']) ? (int) $question['user_id'] : null);
        if ($opId !== null) {
            $named['question.author_user_id'] = [$opId, (string) ($question['created_at'] ?? '')];
        }
        if ($v2) {
            foreach (array_values((array) ($payload['answers'] ?? [])) as $i => $answer) {
                if (! empty($answer['author_user_id'])) {
                    $named["answers.{$i}.author_user_id"] = [(int) $answer['author_user_id'], (string) ($answer['created_at'] ?? '')];
                }
                foreach (array_values((array) ($answer['comments'] ?? [])) as $r => $comment) {
                    if (! empty($comment['author_user_id'])) {
                        $named["answers.{$i}.comments.{$r}.author_user_id"] = [(int) $comment['author_user_id'], (string) ($comment['created_at'] ?? '')];
                    }
                }
            }
        }

        foreach ($named as $field => [$userId, $when]) {
            // Roster membership, NOT merely "a users row exists": a real user with no
            // realism_authors row carries no voice profile and would render as the wrong person,
            // and an id that is actually a roster row id resolves to nothing at all.
            if ($this->roster->authorFor($userId) === null) {
                throw PublishValidationException::for($field, "Named author user_id {$userId} has no active realism_authors row (a roster row id is not a user id).");
            }
            if (! $this->roster->isEligible($userId)) {
                throw PublishValidationException::for($field, "Named author user_id {$userId} is not an eligible user.");
            }
            $joined = DB::table('users')->where('id', $userId)->value('created_at');
            $limit = $when !== '' ? Carbon::parse($when) : $at;
            if ($joined !== null && Carbon::parse((string) $joined)->greaterThan($limit)) {
                throw PublishValidationException::for($field, 'Named author joined after the record timestamp.');
            }
        }
    }

    /**
     * Create the whole thread. Every value comes from the realism layer.
     *
     * @param  array<string,mixed>  $payload
     * @param  array<string,mixed>  $question
     * @return array{question_id:int,question_user_id:?int,title:string,answer_ids:list<array{id:int,user_id:int}>,topic_ids:list<int>}
     */
    private function materialise(array $payload, array $question, Carbon $at): array
    {
        $topicIds = array_values(array_unique(array_map('intval', $payload['topic_ids'] ?? [])));
        $topicName = $topicIds === [] ? 'general' : (string) DB::table('topics')->where('id', $topicIds[0])->value('name');
        $title = unique_question_title(trim((string) $question['title']));

        // P8 — an explicit payload slug wins and is taken verbatim (normalised). A collision
        // THROWS rather than suffixing: uniqueSlug()'s "-2" is exactly what makes a cross-side
        // diff diverge silently, whereas a failed publish is visible and fixable.
        $explicit = $payload['slug'] ?? null;
        if (is_string($explicit) && trim($explicit) !== '') {
            $slug = trim(preg_replace('/-+/', '-', mb_strtolower(preg_replace('/[^a-z0-9]+/i', '-', $explicit))), '-');
            $slug = mb_substr($slug, 0, 80);
            if (DB::table('questions')->where('slug', $slug)->exists()) {
                throw new \RuntimeException("Payload slug '{$slug}' is already taken on this side — free it or change it rather than letting uniqueSlug suffix.");
            }
        } else {
            $slug = $this->uniqueSlug($title);
        }

        // payload_version 2: every explicit value below wins when present; v1 payloads keep the
        // old roster/engine behaviour untouched. This is what makes a payload reproduce the same
        // thread on two different servers.
        $v2 = (int) ($payload['payload_version'] ?? 1) >= 2;

        // P3/P4/P5 read this before any timestamp planning below, so it has to be defined HERE.
        // It used to be assigned further down, which silently disabled every explicit child
        // timestamp (the v2 block read null and always fell through to the drawn $times[]).
        $payloadAnswers = array_values((array) ($payload['answers'] ?? []));
        // The PRESENCE of the key is what makes the payload authoritative over the band draw —
        // an explicit empty array means a genuinely "quiet" item, not "roll the dice".
        $explicitShape = $v2 && array_key_exists('answers', $payload);

        // Plan every child BEFORE dating the question, so the item's span (band-driven)
        // decides how far back the question is placed and no child lands in the future.
        if ($explicitShape) {
            // The payload declares the shape outright, so no band draw may add or drop an
            // answer/reply — otherwise two servers render different thread sizes.
            $answerCount = count($payloadAnswers);
            $selfAnswer = false;
            $selfIndex = -1;
            $needed = $answerCount;
        } else {
            $base = $this->engine->answerCount();
            $selfAnswer = $base > 0 && $this->engine->opSelfAnswer();
            $answerCount = $base + ($selfAnswer ? 1 : 0);
            $selfIndex = $selfAnswer ? $base : -1;
            $needed = $answerCount - ($selfAnswer ? 1 : 0);
        }

        $authors = $needed > 0 ? $this->roster->pick($needed, $topicIds, $at) : [];
        if (! $explicitShape && count($authors) < $needed) {
            $answerCount = count($authors) + ($selfAnswer ? 1 : 0);
            $selfIndex = ($selfAnswer && $answerCount > 0) ? $answerCount - 1 : -1;
        }

        $replyCounts = [];
        $correctable = [];
        for ($i = 0; $i < $answerCount; $i++) {
            $replyCounts[$i] = $explicitShape && is_array($payloadAnswers[$i]['comments'] ?? null)
                ? count($payloadAnswers[$i]['comments'])
                : $this->engine->repliesForAnswer();
            $correctable[$i] = ! $explicitShape && $this->engine->isCorrectable();
        }
        $opReplyIndex = (! $explicitShape && $answerCount > 0 && $this->engine->opReplies())
            ? Weighted::int(0, $answerCount - 1)
            : -1;

        $slots = [];
        for ($i = 0; $i < $answerCount; $i++) {
            $slots[] = ['kind' => 'answer', 'index' => $i, 'r' => 0, 'op' => $i === $selfIndex, 'first' => false];
            $count = $replyCounts[$i] + ($i === $opReplyIndex ? 1 : 0);
            for ($r = 0; $r < $count; $r++) {
                $slots[] = ['kind' => 'reply', 'index' => $i, 'r' => $r, 'op' => $i === $opReplyIndex && $r === $count - 1, 'first' => $r === 0];
            }
        }

        // Band-driven offsets, then a window wide enough to hold them (capped by config).
        $offsets = $this->childOffsets(count($slots));
        $span = $offsets === [] ? 0 : (int) end($offsets);
        $window = $this->windowSeconds($span, $at);

        $publishedAt = $this->backdateQuestion($at, $window);

        // P2 — explicit question timestamp.
        if ($v2 && ! empty($question['created_at'])) {
            $publishedAt = Carbon::parse((string) $question['created_at']);
        }

        $op = $this->pickAuthor($question, $topicIds, $publishedAt, []);
        // P1 — explicit question author.
        if ($v2 && ! empty($question['author_user_id'])) {
            $op = $this->roster->authorFor((int) $question['author_user_id']) ?? $op;
        }
        $opId = $op['user_id'];

        $questionId = DB::table('questions')->insertGetId([
            'user_id' => $opId,
            'imported_author_id' => null,
            'imported_author_status' => null,
            'title' => $title,
            'slug' => $slug,
            'body' => trim(strip_tags((string) $question['body'])),
            'media_json' => null,
            'edited_once' => 0,
            'authored_by_ai' => 0,
            'created_at' => $publishedAt,
            'updated_at' => $publishedAt,
            'audience' => 'public',
            'published_at' => $publishedAt,
            'hidden_at' => null,
            'featured_index' => null,
        ]);

        foreach ($topicIds as $topicId) {
            DB::table('question_topics')->insertOrIgnore(['question_id' => $questionId, 'topic_id' => $topicId]);
        }

        // Scale the offsets into the window when the span exceeds the cap, so no two
        // children can be clamped onto the same second.
        $times = [];
        $scale = ($span > $window && $span > 0) ? $window / $span : 1.0;
        foreach ($offsets as $n => $offset) {
            $times[$n] = $publishedAt->copy()->addSeconds(min($window, (int) round($offset * $scale)));
        }
        for ($k = 1; $k < count($times); $k++) {
            if ($times[$k]->lessThanOrEqualTo($times[$k - 1])) {
                $times[$k] = $times[$k - 1]->copy()->addSecond();
            }
        }

        // P3 — explicit per-answer / per-reply timestamps. Applied after the monotonic fix-up so
        // a payload that is already monotonic is reproduced exactly.
        if ($v2) {
            foreach ($slots as $n => $slot) {
                $pa = $payloadAnswers[$slot['index']] ?? [];
                $t = $slot['kind'] === 'answer'
                    ? ($pa['created_at'] ?? null)
                    : ($pa['comments'][$slot['r']]['created_at'] ?? null);
                if (! empty($t)) {
                    $times[$n] = Carbon::parse((string) $t);
                }
            }
            for ($k = 1; $k < count($times); $k++) {
                if ($times[$k]->lessThanOrEqualTo($times[$k - 1])) {
                    $times[$k] = $times[$k - 1]->copy()->addSecond();
                }
            }
        }

        $answerIds = [];
        $answerId = [];
        $answerAuthor = [];
        $authorCursor = 0;

        foreach ($slots as $n => $slot) {
            $when = $times[$n] ?? $at;
            $i = $slot['index'];

            if ($slot['kind'] === 'answer') {
                $author = $slot['op']
                    ? ['user_id' => $opId, 'username' => $op['username'], 'voice' => $op['voice']]
                    : $authors[$authorCursor++];
                // P4 — explicit answer author.
                if ($v2 && ! empty($payloadAnswers[$i]['author_user_id'])) {
                    $author = $this->roster->authorFor((int) $payloadAnswers[$i]['author_user_id']) ?? $author;
                }
                $seed = $payloadAnswers[$i]['body'] ?? null;
                // An explicit body is honoured verbatim, matching the question body and P5's
                // replies. applyVoice() draws from random_int, so softening an explicit body
                // would make the identical payload render differently on every server.
                $body = is_string($seed) && trim($seed) !== ''
                    ? trim(strip_tags($seed))
                    : $this->uniqueBody('answer', $author['voice'], $title, $topicName);

                $created = DB::table('answers')->insertGetId([
                    'question_id' => $questionId,
                    'user_id' => $author['user_id'],
                    'imported_author_id' => null,
                    'imported_author_status' => null,
                    'body' => $body,
                    'media_json' => null,
                    'edited_once' => 0,
                    'authored_by_ai' => 0,
                    'created_at' => $when,
                    'audience' => 'public',
                    'published_at' => $when,
                    'hidden_at' => null,
                ]);
                $this->phrases->remember('answer', $body, (int) $created);
            // The publisher used to leave body_hash NULL, which made every indexed collision
            // check blind to publisher-written rows. Store it canonically (MySQL's own
            // case-fold, so it matches what verify and the dedupe compare against).
            DB::statement('UPDATE answers SET body_hash = MD5(LOWER(TRIM(body))) WHERE id = ?', [$created]);
                $this->roster->recordSeeded((int) $author['user_id'], $when);
                $answerIds[] = ['id' => (int) $created, 'user_id' => (int) $author['user_id']];
                $answerId[$i] = (int) $created;
                $answerAuthor[$i] = (int) $author['user_id'];

                $wantAnswerLikes = $v2 && array_key_exists('likes', $payloadAnswers[$i] ?? [])
                    ? (int) $payloadAnswers[$i]['likes']
                    : $this->engine->answerLikes($answerCount);
                $this->insertLikes('answer_likes', 'answer_id', (int) $created, $wantAnswerLikes, [$author['user_id']], $when, $at);
                $this->scheduleMonthlyBoost('answer', (int) $created, $when);
                continue;
            }

            $parentId = $answerId[$i] ?? null;
            if ($parentId === null) {
                continue;
            }
            if ($slot['op']) {
                $author = ['user_id' => $opId, 'voice' => $op['voice']];
            } else {
                $exclude = array_values(array_unique(array_filter([$answerAuthor[$i] ?? null, $opId])));
                $picked = $this->roster->pick(1, $topicIds, $at, $exclude);
                $author = $picked[0] ?? ['user_id' => $answerAuthor[$i] ?? $opId, 'voice' => []];
            }
            if (($slot['first'] ?? false) && ($correctable[$i] ?? false)) {
                $body = $this->voice->renderCorrection($author['voice'], $topicName);
                if ($this->phrases->isDuplicate('reply', $body) || $this->onDisk('answer_comments', $body)) {
                    $body = $this->uniqueBody('reply', $author['voice'], $title, $topicName);
                }
            } else {
                $body = $this->uniqueBody('reply', $author['voice'], $title, $topicName);
            }
            // Record the accepted correction body too, so a later body in this same run
            // can't converge on it.
            $this->batchBodies['reply:'.$body] = true;

            // A comment must never precede the answer it hangs off. The offset maths is
            // answer-relative in intent but the slot order can drift, so clamp against the
            // parent's actual created_at rather than trusting the index.
            $parentAt = DB::table('answers')->where('id', $parentId)->value('created_at');
            if ($parentAt !== null) {
                $parentCarbon = Carbon::parse((string) $parentAt);
                if ($when->lessThan($parentCarbon)) {
                    $when = $parentCarbon->copy();
                }
            }

            // P5 — explicit reply body, author and likes. Overrides the generated body entirely.
            $pc = $payloadAnswers[$slot['index']]['comments'][$slot['r']] ?? [];
            if ($v2 && is_string($pc['body'] ?? null) && trim($pc['body']) !== '') {
                $body = trim(strip_tags($pc['body']));
            }
            if ($v2 && ! empty($pc['author_user_id'])) {
                $author = $this->roster->authorFor((int) $pc['author_user_id']) ?? $author;
            }
            $wantCommentLikes = $v2 && array_key_exists('likes', $pc)
                ? (int) $pc['likes']
                : $this->engine->answerLikes(1);

            $cid = DB::table('answer_comments')->insertGetId([
                'answer_id' => $parentId, 'user_id' => $author['user_id'], 'imported_author_id' => null, 'imported_author_status' => null,
                'parent_id' => null, 'body' => $body, 'depth' => 0, 'edited_once' => 0, 'created_at' => $when, 'hidden_at' => null,
            ]);
            $this->phrases->remember('reply', $body, (int) $cid);
            DB::statement('UPDATE answer_comments SET body_hash = MD5(LOWER(TRIM(body))) WHERE id = ?', [$cid]);
            $this->insertLikes('comment_likes', 'comment_id', (int) $cid, $wantCommentLikes, [$author['user_id']], $when, $at);
            $this->scheduleMonthlyBoost('comment', (int) $cid, $when);
        }

        // P6 — explicit question likes.
        $wantQuestionLikes = $v2 && array_key_exists('likes', $question)
            ? (int) $question['likes']
            : $this->engine->questionLikes($answerCount);
        $this->insertLikes('question_likes', 'question_id', (int) $questionId, $wantQuestionLikes, [$opId], $publishedAt, $at);
        $this->scheduleMonthlyBoost('question', (int) $questionId, $publishedAt);
        RankScore::recompute((int) $questionId);

        return [
            'question_id' => (int) $questionId,
            'question_user_id' => $opId,
            'title' => $title,
            'answer_ids' => $answerIds,
            'topic_ids' => $topicIds,
        ];
    }

    /**
     * Pick the OP: honour a named, eligible author if the payload supplies one,
     * otherwise draw from the roster. Joined-before-timestamp is enforced here.
     *
     * @param  array<string,mixed>  $question
     * @param  list<int>  $topicIds
     * @param  list<int>  $exclude
     * @return array{user_id:int,username:string,voice:array<string,mixed>}
     */
    private function pickAuthor(array $question, array $topicIds, Carbon $at, array $exclude): array
    {
        $named = ! empty($question['user_id']) ? (int) $question['user_id'] : null;
        if ($named !== null && ! in_array($named, $exclude, true) && $this->roster->isEligible($named)) {
            $joined = DB::table('users')->where('id', $named)->value('created_at');
            if ($joined !== null && Carbon::parse((string) $joined)->lessThanOrEqualTo($at)) {
                $author = $this->roster->authorFor($named);
                if ($author !== null) {
                    return $author;
                }
            }
        }

        $picked = $this->roster->pick(1, $topicIds, $at);

        return $picked[0];
    }

    /** Question time: backdated by the item's own span, floored/capped by config. */
    private function backdateQuestion(Carbon $at, int $windowSeconds): Carbon
    {
        $minutes = max(1, intdiv($windowSeconds, 60));
        $when = $at->copy()->subMinutes($minutes)->addSeconds(Weighted::int(0, 59));

        return $when->lessThanOrEqualTo($at) ? $when : $at->copy()->subMinute();
    }

    /**
     * Band-driven cumulative child offsets in seconds from the question, so the configured
     * first-answer-gap bands are honoured instead of being truncated to a fixed window.
     *
     * @return list<int>
     */
    private function childOffsets(int $count): array
    {
        if ($count <= 0) {
            return [];
        }
        $first = max(30, $this->engine->firstAnswerGapSeconds());
        $offsets = [$first];
        for ($k = 1; $k < $count; $k++) {
            $offsets[$k] = $offsets[$k - 1] + $this->engine->childGapSeconds($first);
        }

        return $offsets;
    }

    /**
     * Window wide enough for the children: floored at backdate.min_minutes and capped at
     * backdate.max_minutes. Children never exceed now, and the question never predates the cap.
     */
    private function windowSeconds(int $span, Carbon $at): int
    {
        $min = (int) config('realism.backdate.min_minutes', 20) * 60;
        $max = (int) config('realism.backdate.max_minutes', 4320) * 60;

        return max(60, min($max, max($span, $min)));
    }

    /**
     * A strictly-increasing list of $count timestamps inside ($start, $end]. Guarantees
     * that no two children of an item share a second.
     *
     * @return list<Carbon>
     */
    private function timeline(Carbon $start, Carbon $end, int $count): array
    {
        if ($count <= 0) {
            return [];
        }
        $startTs = $start->getTimestamp();
        $endTs = max($startTs + $count, $end->getTimestamp());
        $window = $endTs - $startTs;
        $step = max(1, intdiv(max($count, $window), $count + 1));

        $out = [];
        $cursor = 0;
        for ($i = 0; $i < $count; $i++) {
            $cursor += max(1, $step + Weighted::int(0, max(1, intdiv($step, 2))));
            // addSeconds keeps the anchor's timezone, unlike createFromTimestamp().
            $out[] = $start->copy()->addSeconds(min($cursor, $window));
        }
        for ($i = 1; $i < $count; $i++) {
            if ($out[$i]->lessThanOrEqualTo($out[$i - 1])) {
                $out[$i] = $out[$i - 1]->copy()->addSecond();
            }
        }

        return $out;
    }

    /**
     * Insert real like rows for one piece of content, never from its own author.
     *
     * @param  list<int>  $exclude
     */
    private function insertLikes(string $table, string $fk, int $contentId, int $count, array $exclude, Carbon $from, Carbon $until): void
    {
        if ($count <= 0) {
            return;
        }
        $times = $this->timeline($from, $until, $count);
        $likers = $this->roster->sampleUsers($count + count($exclude), $exclude);
        if ($likers === []) {
            return;
        }
        $count = min($count, count($likers));

        $now = now();
        $rows = [];
        for ($i = 0; $i < $count; $i++) {
            $rows[] = [
                'user_id' => $likers[$i]['user_id'],
                $fk => $contentId,
                'created_at' => $times[$i] ?? $now,
            ];
        }
        DB::table($table)->insertOrIgnore($rows);
    }

    /** @param  array<string,mixed>  $voice */
    /** Bodies emitted by this run, so two bodies of one base can't converge before insert. */
    private array $batchBodies = [];

    private function onDisk(string $table, string $body): bool
    {
        return DB::table($table)->whereRaw('body_hash = MD5(LOWER(TRIM(?)))', [$body])->exists();
    }

    private function uniqueBody(string $kind, array $voice, string $title, string $topic): string
    {
        $attempts = 0;
        do {
            $body = $kind === 'reply'
                ? $this->voice->renderReply($voice, ['topic' => $topic])
                : $this->voice->renderAnswer($voice, ['topic' => $topic, 'title' => $title]);
        } while ($this->phrases->isDuplicate($kind, $body) && $attempts++ < 8);

        // Still colliding after retries: nudge with a voice-agnostic tail so the batch stays unique.
        if ($this->phrases->isDuplicate($kind, $body)) {
            $tag = ['tbh', 'anyway', 'imo', 'honestly', 'fwiw'][Weighted::int(0, 4)];
            $body = rtrim(rtrim($body, '.!?'), '. ').' '.$tag.'.';
        }

        // Final net: the phrase log is pruned to a rolling window and is per-kind, so check
        // what is actually on disk before accepting. Indexed lookup, no in-memory set.
        $table = $kind === 'reply' ? 'answer_comments' : 'answers';
        $n = 0;
        while ($n < 25 && (isset($this->batchBodies[$kind.':'.$body]) || DB::table($table)->whereRaw('body_hash = MD5(LOWER(TRIM(?)))', [$body])->exists())) {
            $n++;
            $body = rtrim(rtrim($body, '.!?'), '. ').' ('.$n.').';
        }
        $this->batchBodies[$kind.':'.$body] = true;

        return $body;
    }

    private function uniqueSlug(string $title): string
    {
        $base = Str::limit(Str::slug($title), 180, '');
        if ($base === '' || in_array($base, [
            'discover', 'search', 'topics', 'people', 'user', 'login', 'signup', 'forgot', 'reset',
            'verify', 'logout', 'home', 'dashboard', 'saved', 'my-feed', 'questions', 'question-view',
            'question-edit', 'answer-edit', 'feed', 'feed-home', 'feed-poll', 'settings', 'notifications',
            'notifications-poll', 'messages', 'communities', 'telegram-file', 'reports', 'moderation',
            'admin', 'assets', 'storage', 'q', 'answers', 'comments', 'webhooks', 'sitemap',
        ], true)) {
            $base = ($base === '' ? 'discussion' : $base).'-discussion';
        }

        $slug = $base;
        $suffix = 2;
        while (DB::table('questions')->where('slug', $slug)->exists()) {
            $slug = Str::limit($base, 190, '').'-'.$suffix++;
        }

        return $slug;
    }

    private function scheduleMonthlyBoost(string $type, int $contentId, Carbon $createdAt): void
    {
        DB::table('content_monthly_like_boosts')->insertOrIgnore([
            'content_type' => $type,
            'content_id' => $contentId,
            'anchor_at' => $createdAt,
            'next_boost_at' => $createdAt->copy()->addMonthNoOverflow(),
            'next_month_number' => 1,
            'last_boosted_at' => null,
            'total_boosts' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
