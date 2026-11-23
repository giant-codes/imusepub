<?php

namespace App\Http\Controllers;

use App\Services\AdminSettings;
use App\Services\ContentAccess;
use App\Services\MarketplaceAdService;
use App\Services\MediaService;
use App\Services\SeoDescription;
use App\Services\SitemapBuilder;
use App\Support\AnswerPage;
use App\Support\LikeCount;
use App\Support\TopicIcons;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class QuesviController extends Controller
{
    public function __construct(private ContentAccess $access, private MediaService $media, private SeoDescription $descriptions) {}

    /** Above this many threads the rank index hint wins; below it the hint backfires. */
    private const HUB_HINT_MIN = 200;

    /** Threads shown in the hub index block. */
    private const BLOCK_SIZE = 20;

    /** Landing and member feeds use the same batch size. */
    private const LANDING_PAGE_SIZE = 42;

    /**
     * Answers rendered per thread page. Deliberately small: answers are spun from a shared
     * sentence pool, so answers 9-16 add bulk far faster than they add information. The
     * remainder stays reachable through the existing ?page=N pagination.
     *
     * Public because the answer permalink has to compute the same page boundaries.
     */
    public const ANSWER_PAGE_SIZE = 8;

    /** Halved on hubs that carry a guide, which already links the topic's best ten. */
    private const BLOCK_SIZE_GUIDE = 10;

    /** Below this hub size the index block renders expanded rather than collapsed. */
    private const BLOCK_OPEN_MAX = 100;

    /** A verification older than this drops the thread out of the hub index block. */
    private const STALE_DAYS = 180;

    /** Tags below this thread count are noindex and excluded from the sitemap. */
    private const TAG_MIN = SitemapBuilder::TAG_MIN;

    /** A zero-answer thread with a body shorter than this is noindex and out of the sitemap. */
    private const THIN_BODY = 120;

    /** Columns the question card template actually renders (drops 5 unused ones). */
    private const CARD_COLUMNS = [
        'q.id', 'q.title', 'q.body', 'q.slug', 'q.audience', 'q.user_id',
        'q.imported_author_id', 'q.imported_author_status', 'q.published_at', 'q.created_at', 'q.updated_at',
        'q.historical_source_date', 'q.media_json', 'q.featured_index', 'q.verified_at', 'q.verify_score', 'q.authored_by_ai',
    ];

    public function questions(?int $viewerId, bool $withEngagement = true, bool $cardColumns = false, bool $includeHidden = false): Builder
    {
        $answers = $this->access->scopeAnswers(DB::table('answers as a'), $viewerId)->whereColumn('a.question_id', 'q.id');

        $query = DB::table('questions as q')->leftJoin('users as u', 'u.id', '=', 'q.user_id')
            ->select($cardColumns ? self::CARD_COLUMNS : ['q.*'])
            ->addSelect([
                'author_profile_image' => DB::table('users as author_user')->select('author_user.profile_image')->whereColumn('author_user.id', 'q.user_id')->limit(1),
                'author_country_code' => DB::table('user_profile_details as author_profile')->select('author_profile.country_code')->whereColumn('author_profile.user_id', 'q.user_id')->limit(1),
            ]);
        if ($this->hasImportedAuthorSupport('questions')) {
            $query->leftJoin('imported_discussion_authors as ia', 'ia.id', '=', 'q.imported_author_id')
                ->selectRaw("COALESCE(CASE WHEN ia.display_name IS NOT NULL THEN CASE WHEN ia.display_name LIKE '@%' THEN ia.display_name ELSE CONCAT('@',ia.display_name) END END, u.username, CASE WHEN q.imported_author_status IN ('absent','recognition_unresolved') THEN '@unknown' END) AS username");
        } else {
            $query->selectRaw('u.username AS username');
        }

        $questionLikeCount = $this->questionLikeExpr();

        // Hidden threads still resolve so they can render a tombstone (410) instead of a 404.
        // Callers that want them pass $includeHidden and get published rows regardless of
        // `hidden_at`; everything else keeps the normal visibility scope.
        $builder = ($includeHidden
                ? $query->whereNotNull('q.published_at')
                : $this->access->scopeQuestions($query, $viewerId))
            ->selectSub((clone $answers)->selectRaw('COUNT(*)'), 'answer_count')
            ->selectRaw($questionLikeCount.' AS like_count');

        // engagement_score is only ever used for ordering, and it is the expensive part of
        // this select. Callers that sort on rank_score can skip it.
        //
        // The like term used to be a correlated subquery *per answer row* inside the
        // aggregate (`SUM((SELECT COUNT(*) FROM answer_likes WHERE answer_id=a.id))`).
        // Joining answer_likes once and counting turns it into a single pass; the inner join
        // multiplies rows but `COUNT(DISTINCT a.user_id)` is unaffected by that, and an
        // answer with no likes still contributes one row with a NULL like id, so
        // `COUNT(al.id)` is 0 for it.
        // engagement_score comes straight off the materialised column now — the derived
        // subquery is dead weight, and it was dragging the whole correlated SELECT list into
        // evaluation. Callers that sort on rank_score can still skip it.
        return $withEngagement
            ? $builder->selectRaw('q.engagement_score AS engagement_score')
            : $builder;
    }

    private function questionLikeExpr(): string
    {
        return LikeCount::questionExpr('q');
    }

    /**
     * Hub ordering weight as SQL: reply depth x3 + answers x2 + likes.
     *
     * Superseded by the denormalised `questions.rank_score` (see App\Support\RankScore),
     * which the hub query orders on directly. Kept as the reference definition.
     */
    private function weightedScoreExpr(): string
    {
        $replyDepth = '(SELECT COUNT(*) FROM (SELECT wa.id AS aid FROM answers AS wa WHERE wa.question_id = q.id AND wa.hidden_at IS NULL) AS aw JOIN answer_comments AS wc ON wc.answer_id = aw.aid WHERE wc.hidden_at IS NULL)';
        $answerDepth = '(SELECT COUNT(*) FROM answers AS wa2 WHERE wa2.question_id = q.id AND wa2.published_at IS NOT NULL AND wa2.hidden_at IS NULL)';

        return '('.$replyDepth.' * 3 + '.$answerDepth.' * 2 + ('.$this->questionLikeExpr().'))';
    }

    /** @param  Collection<int, mixed>  $questions */
    private function decorate(Collection $questions, ?int $viewerId): void
    {
        $ids = $questions->pluck('id');
        $topics = DB::table('question_topics as qt')->join('topics as t', 't.id', '=', 'qt.topic_id')->whereIn('qt.question_id', $ids)->select('qt.question_id', 't.*')->get()->groupBy('question_id');
        $following = $viewerId ? DB::table('question_followers')->where('user_id', $viewerId)->whereIn('question_id', $ids)->pluck('question_id')->all() : [];
        $likes = $viewerId ? DB::table('question_likes')->where('user_id', $viewerId)->whereIn('question_id', $ids)->pluck('question_id')->all() : [];
        foreach ($questions as $q) {
            $q->topics = $topics->get($q->id, collect());
            $q->is_following = in_array($q->id, $following);
            $q->is_liked = in_array($q->id, $likes);
            $q->canonical = $this->access->questionUrl($q);
            $q->attachments = $this->media->decode($q->media_json);
            $q->featured = $q->attachments[$q->featured_index ?? 0] ?? null;
            // Roster authors with no uploaded avatar render a generated one, never touching users.
            $q->author_profile_image = app(\App\Services\Realism\ProfilePresenter::class)
                ->avatar($q->author_profile_image ?? null, ! empty($q->user_id) ? (int) $q->user_id : null, (string) ($q->username ?? ''));
        }
    }

    public function index(Request $request): Response
    {
        return $this->feed($request, null, 'Dark web security and privacy discussions');
    }

    public function memberQuestions(Request $request): Response
    {
        return $this->feed($request, (int) $request->user()?->id, 'Member questions', true);
    }

    /** @return array<int, mixed> */
    public function dashboardQuestions(Request $request, string $tab, int $feedSeed): array
    {
        $viewerId = (int) $request->user()?->id;
        $query = $this->questions($viewerId, $tab === 'trending');
        $notice = null;

        if ($tab === 'for-you') {
            $preferred = clone $query;
            $preferred->where(function (Builder $q) use ($viewerId) {
                $q->whereExists(fn (Builder $x) => $x->selectRaw('1')->from('question_topics as qt')->join('topic_follows as tf', 'tf.topic_id', '=', 'qt.topic_id')->whereColumn('qt.question_id', 'q.id')->where('tf.user_id', $viewerId))
                    ->orWhereExists(fn (Builder $x) => $x->selectRaw('1')->from('user_followers as uf')->whereColumn('uf.user_id', 'q.user_id')->where('uf.follower_user_id', $viewerId));
            });
            $hasPreferred = (clone $preferred)->exists();
            if (! $hasPreferred) {
                $notice = 'Follow topics or members to personalize this feed. Showing recent questions for now.';
            }
            // Use the same topic-led random rotation as the public landing feed. Followed
            // topics and members are promoted within each topic band, so personalization
            // does not push the landing page's focus out of the opening feed.
            $this->leadWithPriorityTopics($query, $feedSeed, $hasPreferred ? $viewerId : null);
        } elseif ($tab === 'following') {
            $query->where(function (Builder $q) use ($viewerId) {
                $q->whereExists(fn (Builder $x) => $x->selectRaw('1')->from('question_followers as qf')->whereColumn('qf.question_id', 'q.id')->where('qf.user_id', $viewerId))
                    ->orWhereExists(fn (Builder $x) => $x->selectRaw('1')->from('user_followers as uf')->whereColumn('uf.user_id', 'q.user_id')->where('uf.follower_user_id', $viewerId));
            });
        } elseif ($tab === 'trending') {
            $recent = clone $query;
            $recent->where('q.published_at', '>=', now()->subDays(30));
            if ((clone $recent)->exists()) {
                $query = $recent;
            } else {
                $notice = 'No questions in the last 30 days. Showing the most active recent questions.';
            }
            // Ordered on the materialised column (indexed) rather than the derived alias, so
            // MySQL can apply LIMIT before evaluating the SELECT list.
            $query->orderByDesc('q.engagement_score')->orderByDesc('q.id');
        }

        $questions = $query->orderByDesc('q.published_at')->orderByDesc('q.id')->paginate(self::LANDING_PAGE_SIZE)->withQueryString();
        $this->decorate($questions->getCollection(), $viewerId);

        return [$questions, $notice];
    }

    public function topic(Request $request, string $slug): Response
    {
        $topic = DB::table('topics as t')->leftJoin('topic_admin_metadata as m', 'm.topic_id', '=', 't.id')->where('t.slug', $slug)->where(function ($query) {
            $query->whereNull('m.hidden')->orWhere('m.hidden', false);
        })->select('t.*', 'm.seo_title', 'm.meta_description', 'm.description')->first();
        abort_unless($topic !== null, 404);

        return $this->feed($request, null, $topic->name, false, $topic);
    }

    public function peopleDirectory(Request $request): Response
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:80'], 'page' => ['nullable', 'integer', 'min:1', 'max:10000']]);
        $viewer = $this->access->viewer($request);
        $viewerId = $viewer?->id;
        $people = DB::table('users as u')->leftJoin('user_profile_details as p', 'p.user_id', '=', 'u.id')
            ->whereNotNull('u.email_verified_at')
            ->where(fn (Builder $query) => $query->whereNull('p.account_status')->orWhere('p.account_status', 'active'))
            ->where(function (Builder $query) {
                $query->whereExists(function (Builder $sub) {
                    $sub->selectRaw('1')->from('questions as public_questions');
                    $this->access->scopeQuestions($sub, null, 'public_questions')->whereColumn('public_questions.user_id', 'u.id');
                })->orWhereExists(function (Builder $sub) {
                    $sub->selectRaw('1')->from('answers as public_answers');
                    $this->access->scopeAnswers($sub, null, 'public_answers')->whereColumn('public_answers.user_id', 'u.id');
                });
            })
            ->when(($search = trim((string) ($data['q'] ?? ''))) !== '', fn (Builder $query) => $query->where('u.username', 'like', '%'.addcslashes($search, '%_\\').'%'))
            ->select('u.id', 'u.username', 'u.profile_image', 'u.created_at', 'p.country_code', 'p.location', 'p.bio')
            ->selectSub($this->access->scopeQuestions(DB::table('questions as directory_questions'), null, 'directory_questions')->whereColumn('directory_questions.user_id', 'u.id')->selectRaw('COUNT(*)'), 'question_count')
            ->selectSub($this->access->scopeAnswers(DB::table('answers as directory_answers'), null, 'directory_answers')->whereColumn('directory_answers.user_id', 'u.id')->selectRaw('COUNT(*)'), 'answer_count')
            ->selectSub(DB::table('user_followers as directory_followers')->selectRaw('COUNT(*)')->whereColumn('directory_followers.user_id', 'u.id'), 'follower_count')
            ->when($viewerId, fn (Builder $query) => $query->selectSub(DB::table('user_followers as directory_following')->selectRaw('COUNT(*)')->whereColumn('directory_following.user_id', 'u.id')->where('directory_following.follower_user_id', $viewerId), 'is_following'))
            ->orderByDesc('question_count')->orderByDesc('answer_count')->orderBy('u.username')
            ->paginate(18)->withQueryString();

        return response()->view('quesvi.people', compact('people', 'viewer', 'search') + ['seo' => $this->seo('People', 'Meet members sharing public questions and answers.')])->header('Cache-Control', 'private, no-store');
    }

    /**
     * Put the landing page's on-brand topics first.
     *
     * The feed is otherwise a random draw across the whole archive, so a visitor's opening
     * batches were a mixed bag. This keeps the window on the topics the audience actually trades
     * in and lets the rest of the archive follow — random inside each band, so a visit still
     * feels fresh, and rarity-weighted so the biggest bucket cannot bury the smaller ones.
     */
    private function leadWithPriorityTopics(Builder $query, int $seed, ?int $viewerId = null): void
    {
        $topics = (array) config('quesvi.feed.lead_topics', []);
        if ($topics === []) {
            return;
        }

        // Bound the candidate set before the random sort. The ORDER BY carries an expression
        // containing RAND(), which forbids an index and forces full-set evaluation of the
        // SELECT list — so the fewer candidates, the cheaper the page.
        $query->where('q.published_at', '>=', now()->subDays((int) config('quesvi.feed.lead_days', 90)));
        $query->where('q.published_at', '<=', now());

        // One correlated subquery, reused through its alias: the smallest matching topic's pool
        // size, or NULL when the thread carries none of them.
        $case = 'CASE lt.slug';
        $bindings = [];
        foreach ($topics as $slug => $size) {
            $case .= ' WHEN ? THEN '.max(1, (int) $size);
            $bindings[] = $slug;
        }
        $case .= ' ELSE NULL END';

        $rank = '(SELECT MIN('.$case.') FROM question_topics AS lqt JOIN topics AS lt ON lt.id = lqt.topic_id '
            .'WHERE lqt.question_id = q.id)';

        // Band first (a NULL rank means off-brand), then followed content within that band,
        // then a rarity-weighted random order and finally id.
        // lead_rank is now a stored column (see engagement:recompute), so the ORDER BY below
        // no longer drags a correlated subquery through every candidate row.
        $query->selectRaw('q.lead_rank AS lead_rank')
            ->orderByRaw('lead_rank IS NULL ASC')
            ->orderByDesc('q.hub_priority');

        if ($viewerId !== null) {
            $query->orderByRaw('CASE WHEN EXISTS (SELECT 1 FROM question_topics AS pqt JOIN topic_follows AS ptf ON ptf.topic_id = pqt.topic_id WHERE pqt.question_id = q.id AND ptf.user_id = ?) OR EXISTS (SELECT 1 FROM user_followers AS puf WHERE puf.user_id = q.user_id AND puf.follower_user_id = ?) THEN 0 ELSE 1 END ASC', [$viewerId, $viewerId]);
        }

        $query->orderByRaw('RAND('.$seed.') * COALESCE(lead_rank, 4000) ASC')
            ->orderBy('q.id');
    }

    private function feed(Request $request, ?int $viewerId, string $heading, bool $member = false, ?object $topic = null, bool $personal = false): Response
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'sort' => ['nullable', 'in:popular,new,unanswered'], 'page' => ['nullable', 'integer', 'min:1', 'max:10000'], 'topic' => ['nullable', 'string', 'max:90'], 'feed_seed' => ['nullable', 'integer', 'min:1', 'max:2147483647'], 'feed_offset' => ['nullable', 'integer', 'min:0', 'max:1000000']]);
        $sort = $data['sort'] ?? 'new';
        $randomizeLanding = $request->routeIs('root')
            && ! isset($data['sort'])
            && trim((string) ($data['q'] ?? '')) === '';
        $feedSeed = $randomizeLanding
            ? (int) ($data['feed_seed'] ?? random_int(1, 2147483647))
            : null;
        if ($request->routeIs('root') && ! isset($data['sort'])) {
            $sort = 'popular';
        }
        // Popular pages use the denormalized, indexed rank score. Calculating the
        // engagement score live means running correlated answer and like counts
        // across the entire question archive before pagination can return.
        $query = $this->questions($viewerId, false);
        $notice = null;
        if ($topic || ! empty($data['topic'])) {
            $slug = $topic->slug ?? $data['topic'];
            $query->whereExists(fn (Builder $q) => $q->selectRaw('1')->from('question_topics as qt')->join('topics as t', 't.id', '=', 'qt.topic_id')->whereColumn('qt.question_id', 'q.id')->where('t.slug', $slug));
        }
        if (($search = trim($data['q'] ?? '')) !== '') {
            $query->where(fn (Builder $q) => $q->where('q.title', 'like', '%'.addcslashes($search, '%_\\').'%'));
            $heading = 'Search results';
        }
        if ($member && $request->query('filter') === 'followed') {
            $query->whereExists(fn (Builder $q) => $q->selectRaw('1')->from('question_followers as f')->whereColumn('f.question_id', 'q.id')->where('f.user_id', $viewerId));
        }
        if ($sort === 'unanswered') {
            // Every thread in the imported archive already carries answers, so a literal
            // "no answers at all" filter returns nothing. The useful axis is recency: a
            // thread with no answer in four months is the one that needs a member.
            $query->whereNotExists(function (Builder $q) use ($viewerId) {
                $q->selectRaw('1')->from('answers as a')->whereColumn('a.question_id', 'q.id')->where('a.published_at', '>', now()->subDays(120));
                $this->access->scopeAnswers($q, $viewerId);
            });
        }
        if ($sort === 'popular') {
            if ($randomizeLanding) {
                // The landing page is the shop window: lead with the on-brand topics so the
                // opening batches stay on carding, hacking, methods, banking, cards and cashout
                // instead of a random draw across all 6,500 threads.
                $this->leadWithPriorityTopics($query, $feedSeed ?? 0);
            } else {
                // Keep older public questions in the feed too. The previous 30-day
                // cutoff made the homepage appear to have only a handful of pages.
                if ($topic) {
                    $query->orderByDesc('q.hub_priority');
                }
                $query->orderByDesc('q.rank_score')->orderByDesc('q.created_at')->orderByDesc('q.id');
            }
        }

        // Landing batches use a multiple of the desktop three-column grid. Topic hubs do the same on phones,
        // where paging is awkward; desktop hubs keep their 15-per-page paging.
        // Compact devices (phones and tablets) get the 100-per-page infinite feed on hubs.
        // The UA covers Android tablets and older iPads; the dq_compact cookie, written by
        // compact-feed.js from the real pointer type, covers iPadOS 13+ (which sends a Mac UA)
        // and corrects any mis-detection. Laptops keep their 15-per-page paging.
        $uaCompact = preg_match('/Android|iPhone|iPod|iPad|Tablet|Kindle|Silk|PlayBook|Windows Phone|Opera Mini|Mobile/i', (string) $request->userAgent()) === 1;
        $cookie = $request->cookie('dq_compact', '');
        $compactCookie = is_array($cookie) ? (string) reset($cookie) : (string) $cookie;
        $compactDevice = $compactCookie === '1' ? true : ($compactCookie === '0' ? false : $uaCompact);
        $infinite = $randomizeLanding || ($topic !== null && $compactDevice && $search === '' && ! $member && ! $personal);
        $pageSize = ($request->routeIs('root') || ($topic !== null && $infinite)) ? self::LANDING_PAGE_SIZE : 15;
        $feedSeed = $infinite ? (int) ($data['feed_seed'] ?? random_int(1, 2147483647)) : null;
        $feedUrl = $topic ? app_url('topics/'.$topic->slug) : app_url();

        $viewer = $this->access->viewer($request);
        // A guide, if this topic has one, gets a block above everything else.
        // Computed before the hub branch so the index block can decide on density using it.
        $hubGuide = null;
        if ($topic && Schema::hasTable('guides')) {
            $hubGuide = DB::table('guides')->where('topic_id', $topic->id)->whereNotNull('published_at')
                ->orderByDesc('updated_at')->first(['slug', 'title', 'updated_at']);
        }
        $topThreads = collect();
        $blockOpen = false;

        if ($topic && $sort === 'new') {
            // Cached per hub id and independent of page size, so the paginator's COUNT(*)
            // only runs on a 10-minute cache miss. Needed before the query shape is chosen.
            $hubTotal = (int) Cache::remember(
                'hub_total:'.$topic->id,
                now()->addMinutes(10),
                fn () => DB::table('questions as q')
                    ->join('question_topics as qt', 'qt.question_id', '=', 'q.id')
                    ->where('qt.topic_id', $topic->id)
                    ->whereNull('q.hidden_at')->whereNotNull('q.published_at')
                    ->count(),
            );

            // The index hint keeps `questions` as the driving table so the rank index can
            // satisfy the ORDER BY and stop after LIMIT rows. Without it question_topics
            // drives, forcing a filesort over the whole hub — and that filesort evaluates
            // the select-list subqueries for every row (~1s versus ~0.05s).
            // (Laravel's straight-join keyword is rejected by MariaDB; FORCE INDEX is simpler.)
            //
            // It is NOT free on small hubs: with one matching row MariaDB abandons the index
            // and scans all of `questions` (EXPLAIN: type=ALL, rows=6393) with a join buffer.
            // Below the threshold the plain plan is far better — question_topics drives and
            // questions is a single eq_ref. So branch on the cached size.
            $from = $hubTotal > self::HUB_HINT_MIN
                ? DB::raw('questions as q force index (questions_hub_rank_index)')
                : 'questions as q';

            $hub = fn () => $this->questions($viewer?->id, false, true)
                ->from($from)
                ->join('question_topics as qt', 'qt.question_id', '=', 'q.id')
                ->where('qt.topic_id', $topic->id)
                ->orderByDesc('q.hub_priority')->orderByDesc('q.rank_score')->orderByDesc('q.created_at')->orderByDesc('q.id');

            // The block only makes sense when there is something left for the grid beneath it.
            // On a hub that also has a guide, the index block starts collapsed and is halved:
            // the two blocks sit side by side, and the guide already links the topic's best ten,
            // so twenty more links would push the first card a screenful down.
            $blockSize = $hubGuide === null ? self::BLOCK_SIZE : self::BLOCK_SIZE_GUIDE;
            $blockEligible = $hubTotal > $blockSize;
            $blockOpen = $blockEligible && $hubTotal < self::BLOCK_OPEN_MAX && $hubGuide === null;

            $topThreads = collect();
            if ($blockEligible) {
                // Stale-decay: a thread verified long ago drops out of the block but stays
                // in the grid and the sitemap. Never-verified threads are not stale.
                $topThreads = DB::table($from)
                    ->join('question_topics as qt', 'qt.question_id', '=', 'q.id')
                    ->where('qt.topic_id', $topic->id)
                    ->whereNull('q.hidden_at')->whereNotNull('q.published_at')
                    ->where(fn ($q) => $q->whereNull('q.verified_at')->orWhere('q.verified_at', '>=', now()->subDays(self::STALE_DAYS)))
                    ->select('q.id', 'q.title', 'q.slug')
                    ->selectSub($this->access->scopeAnswers(DB::table('answers as a'), $viewer?->id)->whereColumn('a.question_id', 'q.id')->selectRaw('COUNT(*)'), 'answer_count')
                    ->orderByDesc('q.hub_priority')->orderByDesc('q.rank_score')->orderByDesc('q.created_at')->orderByDesc('q.id')
                    ->limit($blockSize)->get();
                $topThreads->each(fn ($t) => $t->canonical = $this->access->questionUrl($t));
            }

            // Only exclude what actually rendered, or a small hub would show nothing at all.
            $excluded = $blockEligible ? $topThreads->pluck('id')->all() : [];
            $page = max(1, (int) ($data['page'] ?? 1));
            $questions = new LengthAwarePaginator(
                $hub()->whereNotIn('q.id', $excluded)->forPage($page, $pageSize)->get(),
                max(0, $hubTotal - count($excluded)),
                $pageSize,
                $page,
                ['path' => Paginator::resolveCurrentPath()],
            );
            $questions->withQueryString();
        } else {
            $questions = $query->orderByDesc('q.published_at')->orderByDesc('q.id')->paginate($pageSize)->withQueryString();
        }
        $this->decorate($questions->getCollection(), $viewer?->id);
        if ($infinite && $request->boolean('feed_fragment')) {
            $adService = app(MarketplaceAdService::class);
            $adPlacement = null;
            if (! $member && ! $personal) {
                if ($randomizeLanding) {
                    $adPlacement = 'homepage_feed';
                } elseif ($topic) {
                    $adPlacement = 'topic_feed';
                } elseif ($search !== '') {
                    $adPlacement = 'search_feed';
                }
            }
            $adOffset = (int) ($data['feed_offset'] ?? (($questions->currentPage() - 1) * $questions->perPage()));
            $adInsertions = $adPlacement ? $adService->feedInsertions($adPlacement, $adOffset, $questions->count()) : [];

            return response()->view('quesvi._feed-cards', compact('questions', 'viewer', 'adPlacement', 'adOffset', 'adInsertions'))
                ->header('Cache-Control', 'no-store, max-age=0')
                ->header('X-Feed-Has-More', $questions->hasMorePages() ? '1' : '0');
        }
        $topics = Cache::remember('public-feed:topics:v1', now()->addMinutes(5), fn () => TopicIcons::order(DB::table('topics as t')
            ->leftJoin('topic_admin_metadata as m', 'm.topic_id', '=', 't.id')
            ->select('t.id', 't.slug', 't.name', 'm.icon', 'm.featured')
            ->selectSub(
                DB::table('question_topics as qt')->join('questions as q', 'q.id', '=', 'qt.question_id')
                    ->whereColumn('qt.topic_id', 't.id')->whereNull('q.hidden_at')->whereNotNull('q.published_at')
                    ->selectRaw('COUNT(*)'),
                'question_count'
            )
            ->get()));
        // Hub descriptions were one shared constant across all topics. Compose a
        // unique one from the hub's own name, size and highest engaging threads;
        // an empty hub borrows sibling topic names instead of a bare label.
        $topicDescription = null;
        $thinHub = false;
        if ($topic) {
            // The index block's threads are excluded from the paginator, so `$questions->total()`
            // understates the hub. Use the real hub size for the thin-hub decision, or a 25-thread
            // hub with a 20-thread block would look like a 5-thread hub and be needlessly noindexed.
            $topicCount = (int) ($hubTotal ?? $questions->total());
            $thinHub = $topicCount < self::TAG_MIN;
            $topicDescription = $topic->meta_description ?: ($topic->description ?: $this->descriptions->topic(
                (string) $topic->name,
                $topicCount,
                $topicCount > 0
                    ? DB::table('questions as q')->whereNull('q.hidden_at')->whereNotNull('q.published_at')
                        ->whereExists(fn (Builder $q) => $q->selectRaw('1')->from('question_topics as qt')->join('topics as t', 't.id', '=', 'qt.topic_id')->whereColumn('qt.question_id', 'q.id')->where('t.slug', $topic->slug))
                        ->orderByDesc('q.rank_score')->orderByDesc('q.created_at')->limit(2)->pluck('q.title')->all()
                    : [],
                $topicCount > 0 ? [] : $this->emptyHubSiblings($topic),
                max(0, $topics->count() - 1),
            ));
        }
        $topicTitle = (string) ($topic?->seo_title ?: $heading);
        // Keep the rendered <title> inside 45-65 chars after the " · iMusePub" suffix.
        if (mb_strlen($topicTitle) < 34) {
            $topicTitle .= ' — questions and discussion';
        }
        $seo = $this->seo($topicTitle, $topicDescription ?: 'Explore public discussions on dark-web literacy, privacy, cybersecurity, cryptocurrency security, and online fraud prevention.');

        if ($member || $personal || $request->routeIs('search') || $search !== '') {
            $seo['robots'] = 'noindex,follow';
        }
        // A hub under five threads has too little to rank on its own, so it is reachable and
        // useful (it borrows sibling names for a unique description) but not indexable, and it
        // is not submitted in the sitemap. The two must agree or the signal contradicts itself.
        if ($topic && $thinHub) {
            $seo['robots'] = 'noindex,follow';
        }
        // Paginated hubs get absolute prev/next, matching the reply pages. Page one gets a
        // next only; the last page gets a prev only.
        if ($topic) {
            $hubPath = app_url('topics/'.$topic->slug);
            $hubPage = max(1, (int) ($data['page'] ?? 1));
            $hubLast = max(1, (int) $questions->lastPage());
            if ($hubPage > 1) {
                $seo['prev'] = $hubPath.($hubPage - 1 > 1 ? '?page='.($hubPage - 1) : '');
            }
            if ($hubPage < $hubLast) {
                $seo['next'] = $hubPath.'?page='.($hubPage + 1);
            }
        }

        // Indexable hubs carry a CollectionPage whose ItemList mirrors exactly the threads
        // rendered on this page, so the markup can never list something the page does not show.
        // Breadcrumbs stay alongside it rather than being replaced.
        if ($topic && ! $thinHub && $search === '' && ! $member && ! $personal && $viewer === null && $this->indexingAllowed()) {
            $hubUrl = app_url('topics/'.$topic->slug);
            $seo['breadcrumbs'] = [
                ['name' => 'Home', 'url' => app_url('')],
                ['name' => 'Topics', 'url' => app_url('topics')],
                ['name' => $topic->name, 'url' => $hubUrl],
            ];
            $seo['structured_data'] = [
                '@context' => 'https://schema.org',
                '@type' => 'CollectionPage',
                'name' => $heading,
                'url' => $hubUrl,
                'isPartOf' => ['@type' => 'CollectionPage', 'name' => 'Topics', 'url' => app_url('topics')],
                'mainEntity' => [
                    '@type' => 'ItemList',
                    'numberOfItems' => $questions->count(),
                    'itemListElement' => $questions->values()->map(fn ($row, $index) => [
                        '@type' => 'ListItem',
                        'position' => $index + 1,
                        'name' => $row->title,
                        'url' => $row->canonical,
                    ])->all(),
                ],
            ];
        }

        // The landing feed is randomised per request. `max-age=0` keeps the browser honest so a
        // normal refresh reshuffles, while `s-maxage` gives a shared/edge cache the short TTL it
        // needs. Signed-in responses stay per-user.
        $cacheControl = $randomizeLanding
            ? ($viewer ? 'private, no-store' : 'public, max-age=0, s-maxage=300, stale-while-revalidate=600')
            : $this->cacheControl($viewer);

        return response()->view('quesvi.feed', compact('questions', 'topics', 'heading', 'sort', 'notice', 'topic', 'member', 'seo', 'viewer', 'topThreads', 'blockOpen', 'hubGuide', 'feedSeed', 'infinite', 'feedUrl', 'compactDevice'))->header('Cache-Control', $cacheControl);
    }

    public function topics(Request $request): Response
    {
        $viewer = $this->access->viewer($request);
        $topics = DB::table('topics as t')->leftJoin('topic_admin_metadata as m', 'm.topic_id', '=', 't.id')->where(function ($query) {
            $query->whereNull('m.hidden')->orWhere('m.hidden', false);
        })->select('t.*', 'm.description', 'm.icon', 'm.featured')->selectSub($this->access->scopeQuestions(DB::table('questions as q'), null)->join('question_topics as qt', 'qt.question_id', '=', 'q.id')->whereColumn('qt.topic_id', 't.id')->selectRaw('COUNT(*)'), 'question_count')->orderByDesc('question_count')->orderBy('name')->get();
        $following = $viewer ? DB::table('topic_follows')->where('user_id', $viewer->id)->pluck('topic_id')->all() : [];

        return response()->view('quesvi.topics', compact('topics', 'viewer', 'following') + ['seo' => $this->seo('Explore topics', 'Find your next question.')])->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, int $id): Response|RedirectResponse
    {
        $viewer = $this->access->viewer($request);
        $viewerId = $viewer?->id;
        $question = $this->questions($viewerId)->where('q.id', $id)->first();
        $archived = false;
        if (! $question) {
            // Hidden threads used to 404, throwing away their history and any inbound links.
            // Resolve them anyway and serve a tombstone with 410 Gone.
            $question = $this->questions($viewerId, true, false, true)->where('q.id', $id)->whereNotNull('q.hidden_at')->first();
            $archived = $question !== null;
        }
        abort_unless($question !== null, 404);
        if ($archived) {
            // A merged duplicate is hidden *and* carries a canonical override. That is the
            // signal for "this URL should permanently move", not the 410 tombstone an
            // ordinary hidden thread serves.
            $mergedTo = Schema::hasTable('question_seo')
                ? DB::table('question_seo')->where('question_id', $question->id)->value('canonical_url')
                : null;
            if ($mergedTo) {
                $forward = http_build_query(array_filter($request->only(['answer_sort', 'page']), fn ($value) => $value !== null && $value !== ''));

                return redirect($mergedTo.($forward !== '' ? '?'.$forward : ''), 301)->header('Cache-Control', 'private, no-store');
            }
        }
        $this->decorate(collect([$question]), $viewerId);
        if (Schema::hasTable('question_verifications')) {
            $question->verify_count = (int) DB::table('question_verifications')->where('question_id', $question->id)->count();
        }
        $navigation = $request->validate(['answer_sort' => ['nullable', 'in:newest,oldest,liked'], 'page' => ['nullable', 'integer', 'min:1', 'max:10000']]);
        // Canonical permalinks are root level slugs, so legacy /q/{id}/{slug} requests and
        // any stale slug 301 into the canonical URL.
        $requestedSlug = (string) $request->route('slug');
        if ($request->routeIs('questions.public') || $requestedSlug !== (string) ($question->slug ?? '')) {
            $query = http_build_query(array_filter($navigation, fn ($value) => $value !== null));

            return redirect($question->canonical.($query !== '' ? '?'.$query : ''), 301)->header('Cache-Control', 'private, no-store');
        }
        $sort = $navigation['answer_sort'] ?? (($question->imported_author_status ?? null) !== null ? 'oldest' : 'newest');
        $answerQuery = DB::table('answers as a')->leftJoin('users as u', 'u.id', '=', 'a.user_id')->select('a.*')
            ->addSelect([
                'answer_profile_image' => DB::table('users as answer_user')->select('answer_user.profile_image')->whereColumn('answer_user.id', 'a.user_id')->limit(1),
                'answer_country_code' => DB::table('user_profile_details as answer_profile')->select('answer_profile.country_code')->whereColumn('answer_profile.user_id', 'a.user_id')->limit(1),
            ]);
        if ($this->hasImportedAuthorSupport('answers')) {
            $answerQuery->leftJoin('imported_discussion_authors as ia', 'ia.id', '=', 'a.imported_author_id')
                ->selectRaw("COALESCE(CASE WHEN ia.display_name IS NOT NULL THEN CASE WHEN ia.display_name LIKE '@%' THEN ia.display_name ELSE CONCAT('@',ia.display_name) END END, u.username, CASE WHEN a.imported_author_status IN ('absent','recognition_unresolved') THEN '@unknown' END) AS username");
        } else {
            $answerQuery->selectRaw('u.username AS username');
        }
        $likeCount = LikeCount::answerExpr('a');
        $query = ($archived
                // scopeAnswers requires a live parent, so an archived question would show
                // no answers at all. Relax it to the answer's own visibility.
                ? $answerQuery->whereNotNull('a.published_at')->whereNull('a.hidden_at')
                : $this->access->scopeAnswers($answerQuery, $viewerId))
            ->where('a.question_id', $id)
            ->selectRaw($likeCount.' AS like_count')
            ->selectSub($this->access->scopeComments(DB::table('answer_comments as c'), $viewerId)->whereColumn('c.answer_id', 'a.id')->selectRaw('COUNT(*)'), 'comment_count');
        // The lead answer is deterministic and independent of the visitor's sort: highest
        // score, then lowest id. It is pinned first, so it is always on page one, and it is
        // the only answer the JSON-LD carries.
        $leadId = (int) ($query->clone()->reorder()->orderByRaw($likeCount.' DESC')->orderBy('a.id')->forPage(1, 1)->value('a.id'));

        if ($leadId > 0) {
            $query->orderByRaw('CASE WHEN a.id = ? THEN 0 ELSE 1 END', [$leadId]);
        }

        if ($sort === 'liked') {
            $query->orderByDesc('like_count');
        }$direction = $sort === 'oldest' ? 'asc' : 'desc';
        $answers = $query->orderBy('a.published_at', $direction)->orderBy('a.id', $direction)->paginate(self::ANSWER_PAGE_SIZE)->withQueryString();
        $presenter = app(\App\Services\Realism\ProfilePresenter::class);
        foreach ($answers as $answer) {
            $answer->answer_profile_image = $presenter->avatar($answer->answer_profile_image ?? null, ! empty($answer->user_id) ? (int) $answer->user_id : null, (string) ($answer->username ?? ''));
        }
        $leadAnswer = $leadId > 0 ? $query->clone()->forPage(1, 1)->first() : null;
        $liked = $viewer ? DB::table('answer_likes')->where('user_id', $viewerId)->whereIn('answer_id', $answers->pluck('id'))->pluck('answer_id')->all() : [];
        $questionSeo = DB::table('question_seo')->where('question_id', $question->id)->first();
        // Two highest voted visible answers: the first supplies the description tail,
        // the second is the fallback when the first candidate is a bare question.
        $topAnswers = $this->access->scopeAnswers(DB::table('answers as a'), $viewerId)
            ->where('a.question_id', $question->id)
            ->select('a.body')
            ->orderByRaw($likeCount.' DESC')
            ->orderBy('a.published_at')
            ->limit(2)
            ->get()->all();
        $seo = $this->seo($questionSeo?->seo_title ?: $question->title, $questionSeo?->meta_description ?: $this->descriptions->thread($question, $topAnswers, $question->topics->pluck('name')->all()));
        if ($viewer || $question->audience !== 'public' || $questionSeo?->noindex) {
            $seo['robots'] = 'noindex,follow';
        }
        // A thread with no visible answer AND a very short body has too little text to rank.
        // Deliberately a conjunction: a short question with answers is still worth indexing.
        if ((int) $answers->total() === 0 && mb_strlen(trim((string) $question->body)) < self::THIN_BODY) {
            $seo['robots'] = 'noindex,follow';
        }
        $indexing = $this->indexingAllowed();
        $canonicalDomain = rtrim((string) app(AdminSettings::class)->get('canonical_domain', config('app.url')), '/');
        $canonicalPath = (string) parse_url($question->canonical, PHP_URL_PATH);
        $seoCanonical = $questionSeo?->canonical_url && filter_var($questionSeo->canonical_url, FILTER_VALIDATE_URL) ? $questionSeo->canonical_url : $this->canonicalUrl($canonicalDomain, $canonicalPath);
        $seo['canonical'] = $question->audience === 'public' && $indexing && ! $questionSeo?->noindex ? $seoCanonical : null;
        // Answer pagination gets absolute prev/next, so the thread's later pages are not
        // orphaned and page two is not canonicalised into page one.
        $answerPage = max(1, (int) ($navigation['page'] ?? 1));
        $answerLast = max(1, (int) $answers->lastPage());
        if ($answerPage > 1) {
            $seo['prev'] = $seoCanonical.($answerPage - 1 > 1 ? '?page='.($answerPage - 1) : '');
        }
        if ($answerPage < $answerLast) {
            $seo['next'] = $seoCanonical.'?page='.($answerPage + 1);
        }
        // Breadcrumbs as structured data, mirroring the visible trail above the thread.
        $primaryTopic = $question->topics->first();
        // One contextual guide link: the first of this thread's topics that actually has one.
        // Using only the primary topic missed threads whose first tag is not the guide's tag.
        $topicGuide = null;
        if ($question->topics->isNotEmpty() && Schema::hasTable('guides')) {
            $topicGuide = DB::table('guides')->whereIn('topic_id', $question->topics->pluck('id')->all())
                ->whereNotNull('published_at')
                ->orderByRaw('FIELD(topic_id, '.implode(',', array_map('intval', $question->topics->pluck('id')->all())).')')
                ->first(['slug', 'title']);
        }
        $seo['breadcrumbs'] = array_values(array_filter([
            ['name' => 'Home', 'url' => app_url('')],
            ['name' => 'Topics', 'url' => app_url('topics')],
            $primaryTopic ? ['name' => $primaryTopic->name, 'url' => app_url('topics/'.$primaryTopic->slug)] : null,
            ['name' => $question->title, 'url' => $seoCanonical],
        ]));
        // Internal linking: threads sharing a topic, so every discussion sits in a cluster.
        $topicIds = $question->topics->pluck('id')->all();
        $related = $topicIds === [] ? collect() : $this->questions($viewerId)
            ->where('q.id', '!=', $question->id)
            ->whereExists(fn ($sub) => $sub->selectRaw('1')->from('question_topics as rqt')
                ->whereColumn('rqt.question_id', 'q.id')->whereIn('rqt.topic_id', $topicIds))
            ->orderByDesc('engagement_score')->orderByDesc('q.published_at')->orderByDesc('q.id')
            ->limit(8)->get();
        $this->decorate($related, $viewerId);
        // Type follows the thread's shape so no page ever carries both: a thread with answers
        // is a Q&A page; a thread that is still only an opening post is a forum posting.
        // (A thread cannot reach the second branch once it has answers, so it has no replies.)
        if (! $viewer && $question->audience === 'public' && $indexing && ! $questionSeo?->noindex) {
            $published = date(DATE_ATOM, strtotime($question->published_at));
            $questionText = trim(strip_tags($this->media->sanitizeHtml((string) $question->body)));
            if ($questionText === '') {
                $questionText = (string) $question->title;
            }
            $answerCount = (int) $answers->total();
            $commentCount = (int) DB::table('answer_comments as c')->join('answers as a', 'a.id', '=', 'c.answer_id')
                ->where('a.question_id', $question->id)->whereNull('c.hidden_at')->whereNull('a.hidden_at')->count();
            // The per-answer comment walk moved into the JSON-LD: only the lead answer is
            // carried now, so the grouped comment query is no longer needed here.
            // A thread with a visible answer is a Q&A page; only a zero-answer thread is a
            // forum posting. Never both on one template.
            if ($answerCount > 0) {
                // GSC: suggestedAnswer carries the answers that are not the accepted one, and
                // interactionStatistic must reflect the real counters. Capped so the page does
                // not balloon on a 60-answer thread.
                $suggested = [];
                foreach ($answers->getCollection() as $a) {
                    if ($leadAnswer !== null && (int) $a->id === (int) $leadAnswer->id) {
                        continue;
                    }
                    $suggested[] = [
                        '@type' => 'Answer',
                        'text' => strip_tags($this->media->sanitizeHtml((string) $a->body)),
                        'url' => $this->access->questionUrl($question).'?page='
                            .AnswerPage::forAnswer($this->access, $question, $a, $viewerId)
                            .'#answer-'.$a->id,
                        'upvoteCount' => (int) $a->like_count,
                        'dateCreated' => date(DATE_ATOM, strtotime((string) $a->published_at)),
                        'author' => $this->personSchema($a->username, $a->user_id, (bool) ($a->authored_by_ai ?? false)),
                    ];
                    if (count($suggested) >= 10) {
                        break;
                    }
                }
                $questionLikes = (int) DB::table('question_likes')->where('question_id', $question->id)->count();

                // dateModified comes from the real column, never from verified_at.
                $seo['structured_data'] = ['@context' => 'https://schema.org', '@type' => 'QAPage', 'mainEntity' => [
                    '@type' => 'Question', 'name' => $question->title, 'text' => $questionText,
                    'answerCount' => $answerCount, 'commentCount' => $commentCount, 'datePublished' => $published,
                    'author' => $this->personSchema($question->username, $question->user_id, (bool) ($question->authored_by_ai ?? false)),
                    'interactionStatistic' => [[
                        '@type' => 'InteractionCounter',
                        'interactionType' => 'https://schema.org/LikeAction',
                        'userInteractionCount' => $questionLikes,
                    ], [
                        '@type' => 'InteractionCounter',
                        'interactionType' => 'https://schema.org/CommentAction',
                        'userInteractionCount' => $commentCount,
                    ]],
                    // One answer, not fifteen. `suggestedAnswer` plus every comment object was
                    // 79 KB of the page for metadata no validator needs; the lead answer
                    // (highest score, then lowest id) is the one worth carrying.
                    'acceptedAnswer' => $leadAnswer === null ? null : [
                        '@type' => 'Answer',
                        'text' => strip_tags($this->media->sanitizeHtml((string) $leadAnswer->body)),
                        'url' => $this->access->questionUrl($question).'?page='
                            .AnswerPage::forAnswer($this->access, $question, $leadAnswer, $viewerId)
                            .'#answer-'.$leadAnswer->id,
                        'upvoteCount' => (int) $leadAnswer->like_count,
                        'dateCreated' => date(DATE_ATOM, strtotime($leadAnswer->published_at)),
                        'author' => $this->personSchema($leadAnswer->username, $leadAnswer->user_id, (bool) ($leadAnswer->authored_by_ai ?? false)),
                    ],
                ]];
                if ($suggested !== []) {
                    $seo['structured_data']['mainEntity']['suggestedAnswer'] = $suggested;
                } elseif ($leadAnswer !== null) {
                    // A one-answer thread otherwise carries no suggestedAnswer at all. Mirror
                    // the single answer so the property is always present for GSC.
                    $seo['structured_data']['mainEntity']['suggestedAnswer'] = [$seo['structured_data']['mainEntity']['acceptedAnswer']];
                }
                // dateModified comes from the real column, never from verified_at.
                $modified = ($question->updated_at ?? null) ? date(DATE_ATOM, strtotime($question->updated_at)) : null;
                if ($modified !== null && $modified !== $published) {
                    $seo['structured_data']['mainEntity']['dateModified'] = $modified;
                }
                if ($archived) {
                    $seo['structured_data']['mainEntity']['creativeWorkStatus'] = 'Deleted';
                }
            } else {
                // Opening post as the post; replies (if any) ride along as Comment.
                $seo['structured_data'] = [
                    '@context' => 'https://schema.org',
                    '@type' => 'DiscussionForumPosting',
                    'headline' => $question->title,
                    'text' => $questionText,
                    'url' => $seoCanonical,
                    'datePublished' => $published,
                    'commentCount' => $commentCount,
                    'author' => $this->personSchema($question->username, $question->user_id, (bool) ($question->authored_by_ai ?? false)),
                    'isPartOf' => ['@type' => 'CollectionPage', 'name' => 'Discussions', 'url' => app_url('')],
                ];
                $postModified = ($question->updated_at ?? null) ? date(DATE_ATOM, strtotime($question->updated_at)) : null;
                if ($postModified !== null && $postModified !== $published) {
                    $seo['structured_data']['dateModified'] = $postModified;
                }
                if ($archived) {
                    $seo['structured_data']['creativeWorkStatus'] = 'Deleted';
                }
            }
        }

        return response()->view('quesvi.show', compact('question', 'answers', 'sort', 'liked', 'viewer', 'seo', 'related', 'archived', 'topicGuide'))->setStatusCode($archived ? 410 : 200)->header('Cache-Control', $this->cacheControl($viewer));
    }

    /** Root level permalink handler, e.g. /what-is-a-drop. */
    /**
     * $slug defaults to '' because a URL that maps to a real directory can reach
     * this catch-all with the parameter unbound (DirectoryIndex serves
     * public/index.php for /public/, and Apache then reports a path with no
     * segment to bind). Without the default that is a 500, not a 404.
     */
    public function showBySlug(Request $request, string $slug = ''): Response|RedirectResponse
    {
        if ($slug === '') {
            abort(404);
        }

        $id = (int) DB::table('questions')->where('slug', $slug)->value('id');
        if ($id < 1 && Schema::hasTable('question_slug_redirects')) {
            // A retired slug: 301 to wherever the thread lives now rather than 404.
            $id = (int) DB::table('question_slug_redirects')->where('slug', $slug)->value('question_id');
        }

        abort_unless($id > 0, 404);

        return $this->show($request, $id);
    }

    public function author(Request $request, int $id, ?string $canonical = null): Response|RedirectResponse
    {
        $request->validate(['page' => ['nullable', 'integer', 'min:1', 'max:10000'], 'answers_page' => ['nullable', 'integer', 'min:1', 'max:10000']]);
        $author = DB::table('users as u')->leftJoin('user_profile_details as p', 'p.user_id', '=', 'u.id')->where('u.id', $id)->select('u.id', 'u.username', 'u.profile_image', 'u.created_at', 'p.country_code', 'p.location', 'p.bio')->first();
        abort_unless($author !== null, 404);

        // Roster authors with no bio / avatar render the stored override, never writing users.
        $presenter = app(\App\Services\Realism\ProfilePresenter::class);
        $author->profile_image = $presenter->avatar($author->profile_image, (int) $author->id, (string) $author->username);
        $author->bio = $presenter->bio($author->bio, (int) $author->id);

        // /people/{id} is the legacy shape: a profile's canonical URL is /user/{username}.
        if ($canonical === null) {
            return redirect($this->access->userUrl($author->username, (int) $author->id), 301)->header('Cache-Control', 'public, max-age=3600');
        }
        $questions = $this->questions(null)->where('q.user_id', $id)->orderByDesc('q.published_at')->orderByDesc('q.id')->paginate(15)->withQueryString();
        $topQuestions = $this->questions(null)->where('q.user_id', $id)->orderByDesc('engagement_score')->orderByDesc('q.published_at')->limit(3)->get();
        $answers = $this->access->scopeAnswers(DB::table('answers as a'), null)->join('questions as q', 'q.id', '=', 'a.question_id')->where('a.user_id', $id)->select('a.id', 'a.question_id', 'a.body', 'q.title')->orderByDesc('a.published_at')->orderByDesc('a.id')->paginate(15, ['*'], 'answers_page')->withQueryString();
        $this->decorate($questions->getCollection(), $this->access->viewer()?->id);
        $this->decorate($topQuestions, $this->access->viewer()?->id);
        $viewer = $this->access->viewer();
        $isOwnProfile = $viewer && (int) $viewer->id === (int) $author->id;
        $profileSettings = $isOwnProfile ? app(SettingsController::class)->profileData($request) : [];
        $following = $viewer && DB::table('user_followers')->where('user_id', $id)->where('follower_user_id', $viewer->id)->exists();
        $stats = ['questions' => $questions->total(), 'answers' => $answers->total(), 'replies' => DB::table('answer_comments as c')->join('answers as a', 'a.id', '=', 'c.answer_id')->where('c.user_id', $id)->whereNull('c.hidden_at')->whereNotNull('a.published_at')->count(), 'followers' => DB::table('user_followers')->where('user_id', $id)->count(), 'following' => DB::table('user_followers')->where('follower_user_id', $id)->count()];
        $topicsContributed = DB::table('topics as t')->join('question_topics as qt', 'qt.topic_id', '=', 't.id')->join('questions as q', 'q.id', '=', 'qt.question_id')->where('q.user_id', $id)->whereNotNull('q.published_at')->whereNull('q.hidden_at')->select('t.id', 't.name', 't.slug')->distinct()->orderBy('t.name')->limit(12)->get();
        // Answer-side topics, so a thin profile description can still reach the floor.
        $answerTopics = DB::table('topics as t')->join('question_topics as qt', 'qt.topic_id', '=', 't.id')->join('questions as q', 'q.id', '=', 'qt.question_id')->join('answers as a', 'a.question_id', '=', 'q.id')->where('a.user_id', $id)->whereNull('a.hidden_at')->whereNull('q.hidden_at')->select('t.name')->distinct()->orderBy('t.name')->limit(2)->pluck('name')->all();

        $profileName = trim((string) $author->username);
        // Target a 45-65 char <title> after the " · iMusePub" template suffix.
        $profileTitle = $profileName.' — profile, questions and activity';
        if (mb_strlen($profileTitle) > 54) {
            $profileTitle = $profileName.' — member profile';
        }
        $seo = $this->seo($profileTitle, $this->descriptions->profile($author, $topicsContributed->pluck('name')->all(), $stats, $answerTopics));
        $seo['canonical'] = $canonical;
        $seo['type'] = 'profile';
        // ProfilePage for the person. `description` is only emitted when a bio exists —
        // most of the imported corpus has none, and an empty string is worse than absence.
        // Built as an ordered array so the JSON-LD keeps a predictable shape.
        $person = ['@type' => 'Person', 'name' => (string) $author->username, 'url' => $canonical];
        if (trim((string) ($author->bio ?? '')) !== '') {
            $person['description'] = trim((string) $author->bio);
        }
        $person['interactionStatistic'] = [
            ['@type' => 'InteractionCounter', 'interactionType' => 'https://schema.org/FollowAction', 'userInteractionCount' => (int) $stats['followers']],
        ];
        $person['agentInteractionStatistic'] = [
            ['@type' => 'InteractionCounter', 'interactionType' => 'https://schema.org/WriteAction', 'userInteractionCount' => (int) $stats['answers']],
        ];
        $seo['structured_data'] = [
            '@context' => 'https://schema.org',
            '@type' => 'ProfilePage',
            'url' => $canonical,
            'mainEntity' => $person,
        ];

        return response()->view('quesvi.author', compact('author', 'questions', 'answers', 'topQuestions', 'topicsContributed', 'stats', 'viewer', 'following', 'isOwnProfile', 'profileSettings') + ['seo' => $seo])->header('Cache-Control', $this->cacheControl($viewer));
    }

    /** Canonical profile handler: /user/{username}. */
    public function userByName(Request $request, string $username): Response|RedirectResponse
    {
        $name = ltrim(trim($username), '@');
        $account = DB::table('users')->whereRaw('LOWER(username) = ?', [mb_strtolower($name)])->first(['id', 'username']);
        $matchedByName = $account !== null;

        // Tolerate /user/{id} too, for any link that only knew the numeric id.
        if (! $account && ctype_digit($name)) {
            $account = DB::table('users')->where('id', (int) $name)->first(['id', 'username']);
        }
        // A handle retired by consolidation or renaming: 301 to whoever owns it now.
        if (! $account && Schema::hasTable('user_username_redirects')) {
            $target = (int) DB::table('user_username_redirects')->where('username', $name)->value('user_id');
            if ($target > 0) {
                $account = DB::table('users')->where('id', $target)->first(['id', 'username']);
            }
        }
        abort_unless($account !== null, 404);

        // Anything that did not match the handle exactly is a stale URL, so it moves permanently.
        return $this->author(
            $request,
            (int) $account->id,
            $matchedByName ? $this->access->userUrl($account->username, (int) $account->id) : null,
        );
    }

    public function importedAuthor(Request $request, int $id): Response|RedirectResponse
    {
        abort_unless(Schema::hasTable('imported_discussion_authors'), 404);
        $identity = DB::table('imported_discussion_authors')->where('id', $id)->first(['id', 'display_name', 'created_at']);
        abort_unless($identity !== null, 404);

        // Join month mirrors the profile pages: the earliest year this handle posted, not import day.
        $earliest = DB::table('questions')->where('imported_author_id', $id)->whereNotNull('historical_source_date')->min('historical_source_date');
        $joined = $earliest ? Carbon::parse($earliest)->format('F Y') : null;

        // Once an imported handle has a real account, the user profile is the canonical page.
        $account = DB::table('users')->where('username', ltrim((string) $identity->display_name, '@'))->first(['id', 'username', 'merged_into_user_id']);
        if ($account) {
            if (Schema::hasColumn('users', 'merged_into_user_id') && $account->merged_into_user_id) {
                $merged = DB::table('users')->where('id', $account->merged_into_user_id)->first(['id', 'username']);
                if ($merged) {
                    $account = $merged;
                }
            }

            return redirect($this->access->userUrl($account->username, (int) $account->id), 301)->header('Cache-Control', 'public, max-age=3600');
        }

        $viewer = $this->access->viewer($request);
        $viewerId = $viewer?->id;
        $questions = $this->questions($viewerId)->where('q.imported_author_id', $id)
            ->orderByDesc('q.published_at')->orderByDesc('q.id')->paginate(15)->withQueryString();
        $topQuestions = $this->questions($viewerId)->where('q.imported_author_id', $id)
            ->orderByDesc('engagement_score')->orderByDesc('q.published_at')->limit(3)->get();
        $answers = $this->access->scopeAnswers(DB::table('answers as a'), $viewerId)
            ->join('questions as q', 'q.id', '=', 'a.question_id')->where('a.imported_author_id', $id)
            ->select('a.id', 'a.question_id', 'a.body', 'a.created_at', 'a.historical_source_date', 'q.title')
            ->orderByDesc('a.published_at')->orderByDesc('a.id')->paginate(15, ['*'], 'answers_page')->withQueryString();
        $this->decorate($questions->getCollection(), $viewerId);
        $this->decorate($topQuestions, $viewerId);
        $visibleComments = $this->access->scopeComments(DB::table('answer_comments as c'), $viewerId);
        $stats = [
            'questions' => $questions->total(),
            'answers' => $answers->total(),
            'replies' => $visibleComments->where('c.imported_author_id', $id)->count(),
        ];
        $topicsContributed = DB::table('topics as t')->join('question_topics as qt', 'qt.topic_id', '=', 't.id')
            ->join('questions as q', 'q.id', '=', 'qt.question_id')->where('q.imported_author_id', $id)
            ->whereNotNull('q.published_at')->whereNull('q.hidden_at')

            ->select('t.id', 't.name', 't.slug')->distinct()->orderBy('t.name')->limit(12)->get();

        return response()->view('quesvi.imported-author', compact('identity', 'questions', 'topQuestions', 'answers', 'topicsContributed', 'stats', 'viewer', 'joined') + ['seo' => $this->seo($identity->display_name, 'Public discussions attributed to '.$identity->display_name.'.')])->header('Cache-Control', $this->cacheControl($viewer));
    }

    /** Sitemap index. Served statically from public/ when generated. */
    public function sitemap(): Response
    {
        $builder = app(SitemapBuilder::class);

        // The served index is the on-disk listing as well, so a request that reaches
        // PHP can never advertise a file the generator did not write.
        $files = $builder->filesOnDisk();

        // Nothing on disk: a 404 here makes Google drop the sitemap and wait for a
        // re-discovery. 503 + Retry-After asks it to come back instead.
        if ($files === []) {
            return $this->sitemapUnavailable();
        }

        return $this->sitemapResponse($builder->index($files), 'sitemapindex');
    }

    /** Enabled but not generated yet: 503, never 404. */
    private function sitemapUnavailable(): Response
    {
        if (! app(SitemapBuilder::class)->enabled()) {
            // Indexing switched off is a deliberate empty 200, not a transient failure.
            return $this->sitemapResponse('', 'sitemapindex');
        }

        $empty = '<?xml version="1.0" encoding="UTF-8"?><sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"/>';

        return response($empty, 503, [
            'Content-Type' => 'application/xml',
            'Retry-After' => '600',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    public function sitemapUsers(): Response
    {
        return $this->sitemapResponse(app(SitemapBuilder::class)->users(), 'urlset');
    }

    public function sitemapMain(): Response
    {
        return $this->sitemapResponse(app(SitemapBuilder::class)->main(), 'urlset');
    }

    public function sitemapReplies(int $chunk): Response
    {
        abort_unless($chunk >= 1, 404);

        $xml = app(SitemapBuilder::class)->replies($chunk);
        abort_if(substr_count($xml, '<loc>') === 0, 404);

        return $this->sitemapResponse($xml, 'urlset');
    }

    private function sitemapResponse(string $xml, string $kind): Response
    {
        if (! app(SitemapBuilder::class)->enabled()) {
            $empty = '<?xml version="1.0" encoding="UTF-8"?><'.$kind.' xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"/>';

            return response($empty, 200, ['Content-Type' => 'application/xml', 'X-Robots-Tag' => 'noindex']);
        }

        return response($xml, 200, ['Content-Type' => 'application/xml']);
    }

    /** Guests get a short shared cache; signed-in responses stay per-user. */
    private function cacheControl(?object $viewer): string
    {
        return $viewer ? 'no-store, private' : 'public, max-age=120, stale-while-revalidate=600';
    }

    /**
     * Person node for structured data, with a profile URL when the author has a username.
     *
     * @return array<string, mixed>
     */
    private function personSchema(?string $username, ?int $userId, bool $aiAuthored = false): array
    {
        $raw = trim((string) $username);
        $person = ['@type' => 'Person', 'name' => $raw !== '' ? $raw : '@unknown', 'url' => user_url($raw !== '' ? $raw : 'unknown', $userId ?: null)];
        if ($aiAuthored) {
            $person['digitalSourceType'] = 'https://schema.org/TrainedAlgorithmicMediaDigitalSource';
        }

        return $person;
    }

    /**
     * Related topic names for an empty hub.
     *
     * Prefers topics that actually have discussions, and prefers the same initial
     * letter so the suggestion is not arbitrary. Callers sort the result by name.
     *
     * @return array<int, string>
     */
    private function emptyHubSiblings(object $topic): array
    {
        $pick = function (bool $sameInitial, bool $nonEmpty, array $exclude, int $limit) use ($topic): array {
            if ($limit <= 0) {
                return [];
            }
            $query = DB::table('topics as t2')->where('t2.id', '!=', $topic->id);
            if ($exclude !== []) {
                $query->whereNotIn('t2.name', $exclude);
            }
            if ($sameInitial) {
                $query->whereRaw('LEFT(t2.slug, 1) = LEFT(?, 1)', [(string) $topic->slug]);
            }
            if ($nonEmpty) {
                $query->whereExists(fn (Builder $x) => $x->selectRaw('1')->from('question_topics as qt2')
                    ->join('questions as q2', 'q2.id', '=', 'qt2.question_id')
                    ->whereColumn('qt2.topic_id', 't2.id')->whereNull('q2.hidden_at'));
            }

            return $query->orderBy('t2.name')->limit($limit)->pluck('t2.name')->all();
        };

        $out = $pick(true, true, [], 5);
        if (count($out) < 3) {
            $out = array_merge($out, $pick(false, true, $out, 5 - count($out)));
        }
        if (count($out) < 3) {
            $out = array_merge($out, $pick(false, false, $out, 5 - count($out)));
        }

        return array_values($out);
    }

    /** @return array<string, mixed> */
    private function seo(string $title, string $description): array
    {
        $settings = app(AdminSettings::class);
        $site = str_ireplace('Quesvi', 'iMusePub', (string) $settings->get('site_name', 'iMusePub'));
        $template = str_ireplace('Quesvi', 'iMusePub', (string) $settings->get('site_title_template', '{page} · {site}'));
        $pageTitle = str_replace(['{page}', '{site}'], [$title, $site], $template);
        $indexing = $this->indexingAllowed();

        $metaDescription = str_ireplace('Quesvi', 'iMusePub', (string) $settings->get('default_meta_description', 'Ask, share, and explore on iMusePub.'));

        return ['title' => $pageTitle, 'description' => $description ?: $metaDescription, 'robots' => $indexing ? (string) $settings->get('robots_directives', 'index,follow') : 'noindex,follow'];
    }

    private function indexingAllowed(): bool
    {
        return app(AdminSettings::class)->publicIndexingAllowed();
    }

    private function canonicalUrl(string $base, string $path): string
    {
        $basePath = rtrim((string) parse_url($base, PHP_URL_PATH), '/');
        $appPath = rtrim((string) parse_url((string) config('app.url'), PHP_URL_PATH), '/');
        if ($basePath !== '' && $appPath !== '' && ($path === $appPath || str_starts_with($path, $appPath.'/'))) {
            $path = substr($path, strlen($appPath));
        }

        // $path may already begin with a slash (either from parse_url or the substr above),
        // so normalise both sides before joining to avoid a "//" in the canonical URL.
        // The root keeps its trailing slash so it matches the sitemap entry exactly.
        $tail = '/'.ltrim($path, '/');

        return rtrim($base, '/').($tail === '/' ? '/' : rtrim($tail, '/'));
    }

    private function hasImportedAuthorSupport(string $table): bool
    {
        return Schema::hasTable('imported_discussion_authors')
            && Schema::hasColumn($table, 'imported_author_id')
            && Schema::hasColumn($table, 'imported_author_status');
    }
}
