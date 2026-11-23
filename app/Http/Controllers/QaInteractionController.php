<?php

namespace App\Http\Controllers;

use App\Services\AdminSettings;
use App\Services\ContentAccess;
use App\Services\MediaService;
use App\Services\QuesviEmailNotifications;
use App\Services\SeoDescription;
use App\Support\LikeCount;
use App\Support\RankScore;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class QaInteractionController extends Controller
{
    /**
     * Page-1 replies rendered per comments page. Public because the reply permalink has to
     * compute the same page boundaries — a hardcoded copy there drifts.
     */
    public const REPLY_PAGE_SIZE = 25;

    public function __construct(private ContentAccess $access, private SeoDescription $descriptions) {}

    private function question(int $id, int $userId): object
    {
        $q = DB::table('questions')->find($id);
        abort_unless($q && $this->access->canQuestion($q, $userId), 404);

        return $q;
    }

    private function answer(int $id, ?int $userId): object
    {
        $a = DB::table('answers')->find($id);
        abort_unless($a && $this->access->canAnswer($a, $userId), 404);

        return $a;
    }

    private function result(Request $request, array $data, string $url)
    {
        return $request->expectsJson() ? response()->json($data)->header('Cache-Control', 'private, no-store') : redirect($url)->with('status', $data['message'] ?? 'Saved.');
    }

    private function state(Request $request): bool
    {
        return (bool) $request->validate(['active' => ['required', 'boolean']])['active'];
    }

    public function questionLike(Request $request, int $id)
    {
        $state = $this->state($request);
        $q = $this->question($id, $request->user()->id);
        $where = ['user_id' => $request->user()->id, 'question_id' => $id];
        if ($state) {
            $inserted = DB::table('question_likes')->insertOrIgnore($where + ['created_at' => now()]);
            if ($inserted && $q->user_id && (int) $q->user_id !== (int) $request->user()->id) {
                app(QuesviEmailNotifications::class)->recordNotification(['user_id' => $q->user_id, 'title' => 'Someone liked your question', 'body' => 'Someone liked: '.$q->title, 'link' => $this->access->questionUrl($q), 'target_type' => 'question', 'target_id' => $id, 'is_read' => 0, 'created_at' => now()]);
            }
            if ($inserted) {
                app(QuesviEmailNotifications::class)->followersOfQuestion($id, 'followed_question_like', 'A followed question received a like', 'Someone liked: '.$q->title, $this->access->questionUrl($q), $request->user()->id.'-'.now()->timestamp);
            }
        } else {
            DB::table('question_likes')->where($where)->delete();
        }
        RankScore::recompute($id);

        $count = LikeCount::question($id);

        return $this->result($request, ['active' => DB::table('question_likes')->where($where)->exists(), 'count' => $count, 'message' => $state ? 'Question liked.' : 'Like removed.'], $this->access->questionUrl($q));
    }

    public function topicFollow(Request $request, int $id)
    {
        $state = $this->state($request);
        $topic = DB::table('topics')->find($id);
        abort_unless($topic, 404);
        $where = ['user_id' => $request->user()->id, 'topic_id' => $id];
        if ($state) {
            DB::table('topic_follows')->insertOrIgnore($where + ['created_at' => now()]);
        } else {
            DB::table('topic_follows')->where($where)->delete();
        }

        return $this->result($request, ['active' => DB::table('topic_follows')->where($where)->exists(), 'message' => $state ? 'Topic followed.' : 'Topic unfollowed.'], app_url('topics'));
    }

    public function authorFollow(Request $request, int $id)
    {
        $state = $this->state($request);
        abort_unless(DB::table('users')->where('id', $id)->exists(), 404);
        abort_if($id === $request->user()->id, 422, 'You cannot follow yourself.');
        $eligible = $this->access->scopeQuestions(DB::table('questions as q'), null)->where('q.user_id', $id)->exists() || $this->access->scopeAnswers(DB::table('answers as a'), null)->where('a.user_id', $id)->exists();
        abort_unless($eligible, 404);
        $where = ['user_id' => $id, 'follower_user_id' => $request->user()->id];
        if ($state) {
            DB::table('user_followers')->insertOrIgnore($where + ['created_at' => now()]);
        } else {
            DB::table('user_followers')->where($where)->delete();
        }

        return $this->result($request, ['active' => DB::table('user_followers')->where($where)->exists(), 'message' => 'Author follow preference saved.'], app_url('people/'.$id));
    }

    public function answerLike(Request $request, int $id)
    {
        $state = $this->state($request);
        $a = $this->answer($id, $request->user()->id);
        $where = ['user_id' => $request->user()->id, 'answer_id' => $id];
        if ($state) {
            DB::table('answer_likes')->insertOrIgnore($where + ['created_at' => now()]);
        } else {
            DB::table('answer_likes')->where($where)->delete();
        }

        $count = LikeCount::answer($id);

        return $this->result($request, ['active' => DB::table('answer_likes')->where($where)->exists(), 'count' => max(0, $count), 'message' => $state ? 'Answer liked.' : 'Like removed.'], $this->access->answerUrl($a));
    }

    /**
     * "Still working?" — a thread accumulates one row per distinct verifier.
     *
     * Three distinct verifiers, or a single moderator, mark the thread verified and it stops
     * accepting. The OP cannot verify their own thread, and voters need a 7-day-old account.
     */
    public function verify(Request $request, int $id)
    {
        $user = $request->user();
        $userId = (int) $user->id;
        $question = DB::table('questions')->where('id', $id)->whereNotNull('published_at')->whereNull('hidden_at')->first();
        abort_unless($question, 404);
        abort_unless(Schema::hasTable('question_verifications') && Schema::hasColumn('questions', 'verified_at'), 404);

        $isMod = $this->access->isModerator($userId);
        $url = $this->access->questionUrl($question);

        if (! $isMod) {
            if ($question->verified_at !== null) {
                return $this->result($request, ['verified' => true, 'count' => $this->verifyCount($id), 'message' => 'This discussion was recently corroborated.'], $url);
            }
            if ((int) $question->user_id === $userId) {
                return $this->result($request, ['verified' => false, 'count' => $this->verifyCount($id), 'message' => 'You cannot verify your own question.'], $url);
            }
            // Either an established account, or an active contributor with a verified email.
            // Age alone excluded the whole imported corpus; post count rewards real activity.
            $aged = $user->created_at && Carbon::parse($user->created_at)->lte(now()->subDays(7));
            $contributor = $this->postCount($userId) >= 10 && $user->email_verified_at !== null;
            if (! $aged && ! $contributor) {
                return $this->result($request, ['verified' => false, 'count' => $this->verifyCount($id), 'message' => 'Verifying needs an account 7 days old, or 10 posts with a verified email.'], $url);
            }
        }

        DB::table('question_verifications')->insertOrIgnore(['question_id' => $id, 'user_id' => $userId, 'created_at' => now()]);

        $count = $this->verifyCount($id);
        $score = min(10.0, (float) ($question->verify_score ?? 0) + 0.5);
        $verified = $question->verified_at !== null;

        if (! $verified && ($isMod || $score >= 10.0)) {
            $verified = true;
            $score = 10.0;
        }

        $update = ['verify_score' => $score];
        if ($verified && $question->verified_at === null) {
            $update['verified_at'] = now();
        }
        DB::table('questions')->where('id', $id)->update($update);

        return $this->result($request, [
            'verified' => $verified,
            'count' => $count,
            'score' => $score,
            'message' => $verified ? 'Marked as recently corroborated.' : 'Thanks — '.verify_score_label($score).' of 10 confirmations.',
        ], $url);
    }

    private function verifyCount(int $id): int
    {
        return (int) DB::table('question_verifications')->where('question_id', $id)->count();
    }

    /** Questions + answers + replies, the "10 posts" side of the verification gate. */
    private function postCount(int $userId): int
    {
        return (int) DB::table('questions')->where('user_id', $userId)->count()
            + (int) DB::table('answers')->where('user_id', $userId)->count()
            + (int) DB::table('answer_comments')->where('user_id', $userId)->count();
    }

    /**
     * Record that a thread was shared, so the activity popup can say "shared a thread".
     *
     * Guests are welcome but cannot be named, and the popup needs a username — so only a
     * signed-in share is stored. The row is deduped per (member, thread, channel).
     */
    public function share(Request $request, int $id)
    {
        $q = DB::table('questions')->where('id', $id)->whereNotNull('published_at')->whereNull('hidden_at')->first();
        abort_unless($q, 404);

        $user = $request->user();
        if (! $user || ! Schema::hasTable('question_shares')) {
            return response()->json(['recorded' => false])->header('Cache-Control', 'private, no-store');
        }

        $channel = strtolower((string) $request->query('channel', 'link'));
        if (! in_array($channel, ['link', 'whatsapp', 'telegram', 'x', 'other'], true)) {
            $channel = 'other';
        }

        DB::table('question_shares')->insertOrIgnore([
            'user_id' => $user->id,
            'question_id' => $id,
            'channel' => $channel,
            'created_at' => now(),
        ]);

        return response()->json(['recorded' => true])->header('Cache-Control', 'private, no-store');
    }

    public function commentLike(Request $request, int $id)
    {
        $state = $this->state($request);
        $c = DB::table('answer_comments')->find($id);
        abort_unless($c && $this->access->canComment($c, $request->user()->id), 404);
        $where = ['user_id' => $request->user()->id, 'comment_id' => $id];
        if ($state) {
            DB::table('comment_likes')->insertOrIgnore($where + ['created_at' => now()]);
        } else {
            DB::table('comment_likes')->where($where)->delete();
        }

        $count = LikeCount::comment($id);

        return $this->result($request, ['active' => DB::table('comment_likes')->where($where)->exists(), 'count' => max(0, $count), 'message' => 'Comment like saved.'], app_url('comments/'.$id));
    }

    public function comments(Request $request, int $id)
    {
        $viewer = $this->access->viewer($request);
        $answer = $this->answer($id, $viewer?->id);
        $question = DB::table('questions')->find($answer->question_id);
        $data = $request->validate(['parent' => ['nullable', 'integer', 'min:1'], 'page' => ['nullable', 'integer', 'min:1', 'max:10000']]);
        $parent = null;
        if (isset($data['parent'])) {
            $parent = DB::table('answer_comments')->find($data['parent']);
            abort_unless($parent && (int) $parent->answer_id === $id && $this->access->canComment($parent, $viewer?->id), 404);
        }
        $commentQuery = DB::table('answer_comments as c')->leftJoin('users as u', 'u.id', '=', 'c.user_id')->select('c.*');
        if ($this->hasImportedAuthorSupport()) {
            $commentQuery->leftJoin('imported_discussion_authors as ia', 'ia.id', '=', 'c.imported_author_id')
                ->selectRaw("COALESCE(CASE WHEN ia.display_name IS NOT NULL THEN CASE WHEN ia.display_name LIKE '@%' THEN ia.display_name ELSE CONCAT('@',ia.display_name) END END, u.username, CASE WHEN c.imported_author_status IN ('absent','recognition_unresolved') THEN '@unknown' END) AS username");
        } else {
            $commentQuery->selectRaw('u.username AS username');
        }
        $commentLikeCount = LikeCount::commentExpr('c');
        $query = $this->access->scopeComments($commentQuery, $viewer?->id)
            ->where('c.answer_id', $id)
            ->selectRaw($commentLikeCount.' AS like_count')
            ->selectSub(DB::table('answer_comments as r')->whereColumn('r.parent_id', 'c.id')->whereNull('r.hidden_at')->selectRaw('COUNT(*)'), 'reply_count');
        $parent ? $query->where('c.parent_id', $parent->id) : $query->whereNull('c.parent_id');
        $comments = $query->orderBy('c.created_at')->orderBy('c.id')->paginate(self::REPLY_PAGE_SIZE)->withQueryString();
        $liked = $viewer ? DB::table('comment_likes')->where('user_id', $viewer->id)->whereIn('comment_id', $comments->pluck('id'))->pluck('comment_id')->all() : [];
        // Sanitize before the schema is built, not just in the view, so the JSON-LD text and
        // the rendered body agree on a first-ever fetch. Persists; later calls are no-ops.
        $media = app(MediaService::class);
        foreach ($comments as $comment) {
            $media->sanitizeReply($comment);
        }
        $replyTotal = $this->access->scopeComments(DB::table('answer_comments as c'), $viewer?->id)->where('c.answer_id', $id)->count();
        $seo = $this->replySeo($answer, $question, $comments, $replyTotal);

        return response()->view($request->boolean('fragment') ? 'quesvi._discussion' : 'quesvi.comments', compact('question', 'answer', 'comments', 'parent', 'viewer', 'liked') + ['seo' => $seo])->header('Cache-Control', $this->cacheControl($viewer));
    }

    public function comment(Request $request, int $id)
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:4000'], 'parent_id' => ['nullable', 'integer', 'min:1'], 'operation_key' => ['required', 'uuid']]);
        $userId = (int) $request->user()->id;
        $commentId = DB::transaction(function () use ($data, $id, $userId) {
            $a = DB::table('answers')->where('id', $id)->lockForUpdate()->first();
            abort_unless($a && $this->access->canAnswer($a, $userId), 404);
            $parent = null;
            if (! empty($data['parent_id'])) {
                $parent = DB::table('answer_comments')->where('id', $data['parent_id'])->lockForUpdate()->first();
                abort_unless($parent && (int) $parent->answer_id === $id && $this->access->canComment($parent, $userId), 422, 'Choose an available comment on this answer.');
                abort_if($parent->depth >= 3, 422, 'This thread has reached four levels. Reply to an earlier comment.');
            }
            // A request token records retries independently of content. New replies enter review before publication.
            $op = DB::table('qa_draft_operations')->where('user_id', $userId)->where('operation_key', $data['operation_key'])->first();
            $hash = hash('sha256', json_encode([$id, $data['body'], $data['parent_id'] ?? null]));
            if ($op) {
                abort_unless($op->action === 'comment' && hash_equals($op->payload_hash, $hash), 409, 'This request token already has different content.');

                return json_decode($op->result_json, true)['submission_id'];
            }
            $submissionId = DB::table('moderation_submissions')->insertGetId(['user_id' => $userId, 'kind' => 'comment', 'question_id' => $a->question_id, 'answer_id' => $id, 'payload_json' => json_encode(['body' => trim($data['body']), 'parent_id' => $parent?->id], JSON_THROW_ON_ERROR), 'status' => 'pending_review', 'submitted_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
            DB::table('qa_draft_operations')->insert(['user_id' => $userId, 'draft_id' => null, 'operation_key' => $data['operation_key'], 'action' => 'comment', 'payload_hash' => $hash, 'result_json' => json_encode(['submission_id' => $submissionId, 'status' => 'pending_review']), 'created_at' => now()]);

            return $submissionId;
        });

        return $this->result($request, ['submission_id' => $commentId, 'status' => 'pending_review', 'message' => 'Your reply is waiting for verification. It will appear after moderator approval.'], app_url('dashboard'));
    }

    public function editComment(Request $request, int $id)
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:4000']]);
        DB::transaction(function () use ($request, $id, $data) {
            $c = DB::table('answer_comments')->where('id', $id)->lockForUpdate()->first();
            abort_unless($c && $this->access->canComment($c, $request->user()->id), 404);
            abort_unless((int) $c->user_id === (int) $request->user()->id && ! $c->edited_once, 403);
            DB::table('answer_comments')->where('id', $id)->update(['body' => trim($data['body']), 'edited_once' => 1]);

        });

        return redirect(app_url('comments/'.$id))->with('status', 'Comment updated.');
    }

    private function hasImportedAuthorSupport(): bool
    {
        return Schema::hasTable('imported_discussion_authors')
            && Schema::hasColumn('answer_comments', 'imported_author_id')
            && Schema::hasColumn('answer_comments', 'imported_author_status');
    }

    /**
     * Index controls and schema for a reply page.
     *
     * These pages were previously indexable but every one shared the title
     * "Answer discussion", with no canonical of their own and no schema.
     */
    private function replySeo(object $answer, object $question, object $comments, int $replyTotal): array
    {
        $plain = $this->plainText($answer->body);
        $threadUrl = $this->access->questionUrl($question);
        $selfUrl = app_url('answers/'.$answer->id.'/comments');
        $page = (int) request()->query('page', 0);

        // Under three replies the set is too thin to stand alone: point at the thread.
        $thin = $replyTotal < 3;
        $indexable = app(AdminSettings::class)->publicIndexingAllowed() && ! request()->user();

        $topic = DB::table('question_topics as qt')->join('topics as t', 't.id', '=', 'qt.topic_id')
            ->where('qt.question_id', $question->id)->orderBy('t.id')->first(['t.name', 't.slug']);

        $seo = [
            'title' => $this->descriptions->replyTitle((string) $question->title, $plain),
            'description' => Str::limit($plain, 110).' '.number_format($replyTotal).' replies on '.$question->title,
            'robots' => $indexable ? 'index, follow' : 'noindex, follow',
            'canonical' => $thin ? $threadUrl : ($page > 1 ? url()->full() : $selfUrl),
            'breadcrumbs' => array_values(array_filter([
                ['name' => 'Home', 'url' => app_url('')],
                ['name' => 'Topics', 'url' => app_url('topics')],
                $topic ? ['name' => $topic->name, 'url' => app_url('topics/'.$topic->slug)] : null,
                ['name' => $question->title, 'url' => $threadUrl],
                ['name' => 'Replies', 'url' => $selfUrl],
            ])),
        ];

        if ($indexable) {
            $seo['structured_data'] = $this->replySchema($answer, $question, $comments, $plain, $threadUrl);
        }

        if ($comments->currentPage() > 1) {
            $seo['prev'] = $comments->previousPageUrl();
        }
        if ($comments->hasMorePages()) {
            $seo['next'] = $comments->nextPageUrl();
        }

        return $seo;
    }

    /**
     * DiscussionForumPosting for the parent answer, with replies as comments.
     */
    /**
     * headline for a DiscussionForumPosting: the thread title for the lead answer, otherwise
     * the answer's first sentence, collapsed to one line and cut at a word boundary (<=110
     * chars, no trailing ellipsis). Null when nothing usable can be derived.
     */
    private function headlineFor(object $answer, object $question, string $plain): ?string
    {
        $isLead = ! DB::table('answers')->where('question_id', $question->id)
            ->where('id', '<', $answer->id)->exists();

        if ($isLead) {
            $title = trim((string) $question->title);

            return $title !== '' ? $title : null;
        }

        $first = preg_split('/[.!?]+(?:\s|$)/u', trim($plain))[0] ?? '';
        $first = trim((string) preg_replace('/\s+/', ' ', $first));
        if ($first === '') {
            return null;
        }
        if (mb_strlen($first) <= 110) {
            return $first;
        }
        $cut = mb_substr($first, 0, 110);
        $space = mb_strrpos($cut, ' ');

        return ($space !== false && $space > 60) ? mb_substr($cut, 0, $space) : $cut;
    }

    private function replySchema(object $answer, object $question, object $comments, string $plain, string $threadUrl): array
    {
        $author = $this->answerAuthor($answer);
        $lastReply = $this->access->scopeComments(DB::table('answer_comments as c'), $this->access->viewer()?->id)
            ->where('c.answer_id', $answer->id)->max('c.created_at');
        $published = (string) ($answer->published_at ?? $answer->created_at ?? 'now');

        $posting = [
            '@context' => 'https://schema.org',
            '@type' => 'DiscussionForumPosting',
            'author' => $this->personNode($author['name'], $author['user_id']),
            'datePublished' => date(DATE_ATOM, strtotime($published)),
            'dateModified' => date(DATE_ATOM, strtotime((string) ($lastReply ?? $published))),
            'text' => $plain,
            'isPartOf' => ['@type' => 'Question', 'name' => $question->title, 'url' => $threadUrl],
        ];

        // GSC wants url + headline on DiscussionForumPosting. Omit either only if it cannot be
        // derived — never emit an empty string.
        $headline = $this->headlineFor($answer, $question, $plain);
        if ($headline !== null) {
            $posting['headline'] = $headline;
        }
        $answerUrl = $this->access->answerUrl($answer);
        if ($answerUrl !== '') {
            $posting['url'] = $answerUrl;
        }

        $nodes = [];
        foreach ($comments as $c) {
            $node = [
                '@type' => 'Comment',
                'author' => $this->personNode((string) $c->username, $c->user_id ?? null),
                'datePublished' => date(DATE_ATOM, strtotime((string) ($c->created_at ?? 'now'))),
                'text' => $this->plainText($c->body),
            ];
            if (isset($c->like_count)) {
                $node['interactionStatistic'] = [
                    '@type' => 'InteractionCounter',
                    'interactionType' => 'https://schema.org/LikeAction',
                    'userInteractionCount' => (int) $c->like_count,
                ];
            }
            $nodes[] = $node;
        }
        if ($nodes !== []) {
            $posting['comment'] = $nodes;
        }

        return $posting;
    }

    /** Author name and id for an answer, honouring imported attribution. */
    private function answerAuthor(object $answer): array
    {
        $query = DB::table('answers as a')->leftJoin('users as u', 'u.id', '=', 'a.user_id')->where('a.id', $answer->id);
        if ($this->hasImportedAuthorSupport()) {
            $query->leftJoin('imported_discussion_authors as ia', 'ia.id', '=', 'a.imported_author_id')
                ->selectRaw("COALESCE(CASE WHEN ia.display_name IS NOT NULL THEN CASE WHEN ia.display_name LIKE '@%' THEN ia.display_name ELSE CONCAT('@',ia.display_name) END END, u.username) AS username, a.user_id");
        } else {
            $query->selectRaw('u.username AS username, a.user_id');
        }
        $row = $query->first();

        return ['name' => trim((string) ($row->username ?? '')), 'user_id' => $row->user_id ?? null];
    }

    /** Person node, with a profile URL when a username exists. */
    private function personNode(string $username, ?int $userId): array
    {
        $name = trim($username);
        $node = ['@type' => 'Person', 'name' => $name];
        if (ltrim($name, '@') !== '') {
            $node['url'] = user_url($name, $userId ?: null);
        }

        return $node;
    }

    /** Guests get a short shared cache; signed-in responses stay per-user. */
    private function cacheControl(?object $viewer): string
    {
        return $viewer ? 'no-store, private' : 'public, max-age=120, stale-while-revalidate=600';
    }

    private function plainText(?string $value): string
    {
        $text = html_entity_decode(strip_tags((string) $value), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}
