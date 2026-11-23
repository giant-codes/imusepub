<?php

namespace App\Services;

use App\Support\CountryCatalog;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Public activity for the community toast.
 *
 * Two problems shape this class. The archive was bulk imported, so thousands of rows can
 * share one `created_at` second and a literal "last 3 hours" can be empty; and the newest
 * rows alone cluster on a handful of threads. So it gathers a WIDE pool from every kind of
 * action, leads with the topics the audience actually trades in, and reports the tightest
 * window the pool can honestly support — while still drawing events from the whole archive.
 */
class CommunityActivityFeed
{
    /** Tightest first; CEILING_HOURS must equal the last entry. */
    private const WINDOWS = [3, 24, 72, 168];

    /** Widest labelled rung; anything older falls back to "latest activity". */
    private const CEILING_HOURS = 168;

    /**
     * A window must carry at least this many events before the card claims it. Scaled to the
     * pool so a thin 3-hour window cannot shrink the card back to "a few posts".
     */
    private const MIN_EVENTS = 4;

    /**
     * Topics the audience actually trades in. Two of every three cards come from this band so
     * the popup reads carding/crypto/banking rather than whatever happened to be newest.
     */
    private const PRIORITY_TOPICS = [
        'carding', 'cardings', 'cards', 'cardex', 'cvv', 'bank', 'banks', 'bank-logs', 'crypto', 'method', 'methods', 'payment', 'payments',
    ];

    /** Events pulled per source before selecting; wide enough to span the whole archive. */
    private const POOL_FLOOR = 90;

    private const POOL_CEILING = 420;

    /** Take this many priority events for every one general event. */
    private const PRIORITY_RATIO = [2, 1];

    /** One busy thread must not fill the card. */
    private const MAX_PER_THREAD = 2;

    /** "asked" only ever describes a genuinely new thread. */
    private const ASKED_DAYS = 30;

    /**
     * Cached as INTEGER seconds. An absolute `now()->addSeconds()` expiry can already be
     * in the past by the time a cold first query returns, so the entry was written
     * pre-expired and every request re-ran the whole feed.
     */
    private const TTL_SECONDS = 300;

    /**
     * One prefix for both `latest()` and `refresh()`. They had drifted apart (v7 vs v4), which
     * made `activity:refresh` a no-op: it forgot a key nobody read, so the scheduled warmer
     * never actually rebuilt anything.
     */
    private const CACHE_PREFIX = 'community-activity-v8:';

    private const LABELS = [3 => 'last 3 hours', 24 => 'last 24 hours', 72 => 'last 3 days', 168 => 'last 7 days'];

    /**
     * @return array{events: Collection, windowHours: int|null, windowLabel: string}
     */
    public function latest(int $limit = 8): array
    {
        return Cache::remember(self::CACHE_PREFIX.$limit, self::TTL_SECONDS, fn () => $this->build($limit));
    }

    /** Rebuild ahead of traffic so no visitor pays the cold query. */
    public function refresh(int $limit = 8): array
    {
        Cache::forget(self::CACHE_PREFIX.$limit);

        return $this->latest($limit);
    }

    /**
     * Pick the tightest window that still carries enough events, so "last 3 hours" is
     * claimed only when it is true and the label never overstates the freshness.
     *
     * @return array{events: Collection, windowHours: int|null, windowLabel: string}
     */
    private function build(int $limit): array
    {
        // A wide pool from every source, with NO age bound: the card must be able to draw on
        // the whole archive, not just whatever was imported most recently.
        $pool = $this->collect($this->poolSize($limit));

        if ($pool->isEmpty()) {
            return ['events' => collect(), 'windowHours' => null, 'windowLabel' => 'latest activity'];
        }

        // The ladder only decides what the LABEL is allowed to claim. The events themselves
        // come from the whole pool, so a thin three hours cannot shrink the card to a few posts.
        $need = $this->minEvents($limit);
        $now = now()->timestamp;
        foreach (self::WINDOWS as $hours) {
            $recent = $pool->filter(static fn (array $event): bool => $event['timestamp'] >= $now - ($hours * 3600));
            if ($recent->count() >= $need) {
                return ['events' => $this->select($pool, $limit), 'windowHours' => $hours, 'windowLabel' => self::LABELS[$hours]];
            }
        }

        return ['events' => $this->select($pool, $limit), 'windowHours' => null, 'windowLabel' => 'latest activity'];
    }

    /** Enough events to be worth claiming a window for, scaled so the pool never feels thin. */
    private function minEvents(int $limit): int
    {
        return max(self::MIN_EVENTS, (int) ceil($limit / 3));
    }

    private function poolSize(int $limit): int
    {
        return (int) max(self::POOL_FLOOR, min(self::POOL_CEILING, $limit * 6));
    }

    /**
     * Turn the pool into the card list: priority topics lead, no thread repeats more than
     * twice, and the verbs rotate so the cycle never shows the same action back to back.
     */
    private function select(Collection $pool, int $limit): Collection
    {
        $bands = [$pool->filter(static fn (array $event): bool => (bool) ($event['priority'] ?? false))->values(),
            $pool->filter(static fn (array $event): bool => ! ($event['priority'] ?? false))->values()];

        // Interleave the bands so roughly two of every three cards come from the priority set
        // while the rest of the site still gets a word in.
        $merged = collect();
        $cursors = [0, 0];
        $total = $bands[0]->count() + $bands[1]->count();
        while ($merged->count() < $total) {
            $progressed = false;
            foreach ([0, 1] as $band) {
                for ($i = 0; $i < self::PRIORITY_RATIO[$band]; $i++) {
                    if (isset($bands[$band][$cursors[$band]])) {
                        $merged->push($bands[$band][$cursors[$band]]);
                        $cursors[$band]++;
                        $progressed = true;
                    }
                }
            }
            if (! $progressed) {
                break;
            }
        }

        $seen = [];
        $kept = collect();
        foreach ($merged as $event) {
            $thread = $event['threadKey'];
            $seen[$thread] = ($seen[$thread] ?? 0) + 1;
            if ($seen[$thread] > self::MAX_PER_THREAD) {
                continue;
            }
            $kept->push($event);
        }

        return $this->rotateActions($kept)->take($limit)->values();
    }

    /**
     * Round-robin the actions. The card cycles the pool forever, so a stable spread keeps the
     * verbs and threads moving instead of walking one action at a time.
     */
    private function rotateActions(Collection $events): Collection
    {
        $buckets = [];
        foreach ($events as $event) {
            $buckets[$event['action']][] = $event;
        }

        $out = collect();
        for ($round = 0; $round < 500; $round++) {
            $added = false;
            foreach ($buckets as $items) {
                if (isset($items[$round])) {
                    $out->push($items[$round]);
                    $added = true;
                }
            }
            if (! $added) {
                break;
            }
        }

        return $out;
    }

    /**
     * The four interaction sources in ONE pass: each branch is index-bounded and capped in
     * its own derived table, then unioned, and the user / profile / thread joins happen once
     * for all of them instead of four times. This is the fan-out fix — the card used to run
     * eight independent joined queries per cache miss.
     */
    private function interactions(int $limit): Collection
    {
        $branches = [];
        $bind = [];
        if (Schema::hasTable('question_likes')) {
            $branches[] = "(SELECT 'threadLiked' AS verb, x.user_id AS actor_id, x.created_at AS occurred_at, x.question_id AS question_id, x.question_id AS ref_id FROM question_likes x ORDER BY x.created_at DESC LIMIT {$limit})";
        }
        if (Schema::hasTable('answer_likes')) {
            $branches[] = "(SELECT 'answerLiked' AS verb, x.user_id AS actor_id, x.created_at AS occurred_at, a.question_id AS question_id, x.answer_id AS ref_id FROM answer_likes x JOIN answers a ON a.id = x.answer_id WHERE a.audience = 'public' AND a.published_at IS NOT NULL AND a.hidden_at IS NULL ORDER BY x.created_at DESC LIMIT {$limit})";
        }
        if (Schema::hasTable('question_followers')) {
            $branches[] = "(SELECT 'threadFollowed' AS verb, f.user_id AS actor_id, f.created_at AS occurred_at, f.question_id AS question_id, f.question_id AS ref_id FROM question_followers f ORDER BY f.created_at DESC LIMIT {$limit})";
        }
        if (Schema::hasTable('question_verifications')) {
            $branches[] = "(SELECT 'corroborated' AS verb, v.user_id AS actor_id, v.created_at AS occurred_at, v.question_id AS question_id, v.id AS ref_id FROM question_verifications v ORDER BY v.created_at DESC LIMIT {$limit})";
        }
        if ($branches === []) {
            return collect();
        }

        $rows = DB::select('SELECT lu.username, lp.country_code, u.occurred_at, u.question_id, u.ref_id, u.verb, q.title AS thread_title
                FROM ('.implode(' UNION ALL ', $branches).') u
                JOIN users lu ON lu.id = u.actor_id
                LEFT JOIN user_profile_details lp ON lp.user_id = lu.id
                JOIN questions q ON q.id = u.question_id
                WHERE lu.email_verified_at IS NOT NULL
                  AND q.audience = ? AND q.published_at IS NOT NULL AND q.published_at <= ? AND q.hidden_at IS NULL
                ORDER BY u.occurred_at DESC
                LIMIT ?', array_merge($bind, ['public', now(), $limit]));

        $verbs = ['threadLiked' => 'liked a thread', 'answerLiked' => 'liked an answer', 'threadFollowed' => 'followed a question', 'corroborated' => 'corroborated'];

        return collect($rows)->map(fn ($row) => $this->event(
            (object) ['occurred_at' => $row->occurred_at, 'question_id' => $row->question_id, 'thread_title' => $row->thread_title, 'ref_id' => $row->ref_id, 'username' => $row->username, 'country_code' => $row->country_code],
            $verbs[$row->verb],
            $row->thread_title,
            (int) $row->question_id,
            (int) $row->ref_id
        ));
    }

    private function collect(int $limit): Collection
    {
        // Every source, side by side. `$limit` here is the POOL size — far wider than the few
        // cards the toast shows, so the selection has real choice across the whole archive.
        $events = collect();

        foreach (['askedThreads', 'answers', 'replies', 'interactions', 'shares'] as $source) {
            $events = $events->concat($this->{$source}($limit));
        }

        return $this->decorate($events->filter()->values());
    }

    /**
     * A genuinely new thread. `asked` is the only verb keyed off `published_at`, because
     * `created_at` is import time and the bulk import would age every question at once.
     */
    private function askedThreads(int $limit): Collection
    {
        return $this->threadQuery()
            ->where('q.published_at', '>=', now()->subDays(self::ASKED_DAYS))
            ->where('q.published_at', '<=', now())
            ->select('u.username', 'p.country_code', 'q.published_at as occurred_at', 'q.id as question_id', 'q.title as thread_title', 'q.id as ref_id')
            ->orderByDesc('q.published_at')->limit($limit)->get()
            ->map(fn ($row) => $this->event($row, 'asked a new question', $row->thread_title, (int) $row->question_id, (int) $row->ref_id));
    }

    /**
     * Shared base for anything keyed to a public thread.
     *
     * Profile joins stay left-sided so a missing profile never breaks collection for the
     * other sources. `event()` only emits actors with a valid country and matching flag asset.
     */
    private function threadQuery()
    {
        return DB::table('questions as q')
            ->join('users as u', 'u.id', '=', 'q.user_id')
            ->leftJoin('user_profile_details as p', 'p.user_id', '=', 'u.id')
            ->whereNotNull('u.email_verified_at')
            ->where('q.audience', 'public')->whereNotNull('q.published_at')->whereNull('q.hidden_at');
    }

    private function answers(int $limit): Collection
    {
        $ids = $this->recentIds('answers', $limit);
        if ($ids === []) {
            return collect();
        }

        return DB::table('answers as a')
            ->join('questions as q', 'q.id', '=', 'a.question_id')
            ->join('users as u', 'u.id', '=', 'a.user_id')
            ->leftJoin('user_profile_details as p', 'p.user_id', '=', 'u.id')
            ->whereNotNull('u.email_verified_at')
            ->where('q.audience', 'public')->whereNotNull('q.published_at')->whereNull('q.hidden_at')
            ->where('a.audience', 'public')->whereNotNull('a.published_at')->whereNull('a.hidden_at')->whereNull('a.removed_at')
            ->whereIn('a.id', $ids)
            ->select('u.username', 'p.country_code', 'a.created_at as occurred_at', 'q.id as question_id', 'q.title as thread_title', 'a.id as ref_id')
            ->selectRaw('(SELECT MIN(a2.id) FROM answers a2 WHERE a2.question_id = a.question_id AND a2.removed_at IS NULL AND a2.hidden_at IS NULL) = a.id as is_first')
            ->orderByDesc('a.created_at')->limit($limit)->get()
            ->map(fn ($row) => $this->event($row, 'answered a thread', $row->thread_title, (int) $row->question_id, (int) $row->ref_id, (bool) $row->is_first));
    }

    private function replies(int $limit): Collection
    {
        $ids = $this->recentIds('answer_comments', $limit);
        if ($ids === []) {
            return collect();
        }

        return DB::table('answer_comments as c')
            ->join('answers as a', 'a.id', '=', 'c.answer_id')
            ->join('questions as q', 'q.id', '=', 'a.question_id')
            ->join('users as u', 'u.id', '=', 'c.user_id')
            ->leftJoin('user_profile_details as p', 'p.user_id', '=', 'u.id')
            ->whereNotNull('u.email_verified_at')
            ->where('q.audience', 'public')->whereNotNull('q.published_at')->whereNull('q.hidden_at')
            ->where('a.audience', 'public')->whereNotNull('a.published_at')->whereNull('a.hidden_at')->whereNull('a.removed_at')
            ->whereNull('c.hidden_at')->whereNull('c.removed_at')->whereIn('c.id', $ids)
            ->select('u.username', 'p.country_code', 'c.created_at as occurred_at', 'q.id as question_id', 'c.parent_id', 'q.title as thread_title', 'c.id as ref_id')
            ->orderByDesc('c.created_at')->limit($limit)->get()
            ->map(fn ($row) => $this->event($row, $row->parent_id ? 'replied in a thread' : 'replied to an answer', $row->thread_title, (int) $row->question_id, (int) $row->ref_id));
    }

    private function threadLikes(int $limit): Collection
    {
        if (! Schema::hasTable('question_likes')) {
            return collect();
        }

        $recent = DB::table('question_likes')->orderByDesc('created_at')->limit($limit * 6)
            ->get(['question_id', 'user_id', 'created_at']);
        if ($recent->isEmpty()) {
            return collect();
        }

        return $this->threadQuery()
            ->join('question_likes as x', 'x.question_id', '=', 'q.id')
            ->join('users as lu', 'lu.id', '=', 'x.user_id')
            ->leftJoin('user_profile_details as lp', 'lp.user_id', '=', 'lu.id')
            ->whereIn('x.question_id', $recent->pluck('question_id')->unique()->values()->all())
            ->whereNotNull('lu.email_verified_at')
            ->select('lu.username', 'lp.country_code', 'x.created_at as occurred_at', 'q.id as question_id', 'q.title as thread_title', 'x.question_id as ref_id')
            ->orderByDesc('x.created_at')->limit($limit)->get()
            ->map(fn ($row) => $this->event($row, 'liked a thread', $row->thread_title, (int) $row->question_id, (int) $row->ref_id));
    }

    private function answerLikes(int $limit): Collection
    {
        if (! Schema::hasTable('answer_likes')) {
            return collect();
        }

        // Drive from the like table's created_at index and join a small id set, otherwise the
        // optimiser starts from `questions` (~12k rows) and filesorts the whole pool — which
        // is what made the activity card the slowest query on the site.
        $recent = DB::table('answer_likes')->orderByDesc('created_at')->limit($limit * 6)
            ->get(['answer_id', 'user_id', 'created_at']);
        if ($recent->isEmpty()) {
            return collect();
        }

        return DB::table('answer_likes as x')
            ->join('answers as a', 'a.id', '=', 'x.answer_id')
            ->join('questions as q', 'q.id', '=', 'a.question_id')
            ->join('users as lu', 'lu.id', '=', 'x.user_id')
            ->leftJoin('user_profile_details as lp', 'lp.user_id', '=', 'lu.id')
            ->whereIn('x.answer_id', $recent->pluck('answer_id')->unique()->values()->all())
            ->whereNotNull('lu.email_verified_at')
            ->where('q.audience', 'public')->whereNotNull('q.published_at')->whereNull('q.hidden_at')
            ->where('a.audience', 'public')->whereNotNull('a.published_at')->whereNull('a.hidden_at')
            ->select('lu.username', 'lp.country_code', 'x.created_at as occurred_at', 'q.id as question_id', 'q.title as thread_title', 'x.answer_id as ref_id')
            ->orderByDesc('x.created_at')->limit($limit)->get()
            ->map(fn ($row) => $this->event($row, 'liked an answer', $row->thread_title, (int) $row->question_id, (int) $row->ref_id));
    }

    private function questionFollows(int $limit): Collection
    {
        if (! Schema::hasTable('question_followers')) {
            return collect();
        }

        return $this->threadQuery()
            ->join('question_followers as f', 'f.question_id', '=', 'q.id')
            ->join('users as fu', 'fu.id', '=', 'f.user_id')
            ->leftJoin('user_profile_details as fp', 'fp.user_id', '=', 'fu.id')
            ->whereNotNull('fu.email_verified_at')
            ->select('fu.username', 'fp.country_code', 'f.created_at as occurred_at', 'q.id as question_id', 'q.title as thread_title', 'f.question_id as ref_id')
            ->orderByDesc('f.created_at')->limit($limit)->get()
            ->map(fn ($row) => $this->event($row, 'followed a question', $row->thread_title, (int) $row->question_id, (int) $row->ref_id));
    }

    /**
     * The newest ids inside the pool, read from the index only.
     *
     * On 3.7M replies the optimiser otherwise abandons the index and scans + filesorts the
     * whole table. Pre-fetching a small id set makes the joined query probe by primary key.
     *
     * @return array<int, int>
     */
    private function recentIds(string $table, int $limit): array
    {
        return DB::table($table)
            ->orderByDesc('created_at')
            ->limit($limit * 4)
            ->pluck('id')->map(static fn ($id): int => (int) $id)->all();
    }

    private function shares(int $limit): Collection
    {
        if (! Schema::hasTable('question_shares')) {
            return collect();
        }

        return $this->threadQuery()
            ->join('question_shares as s', 's.question_id', '=', 'q.id')
            ->join('users as sx', 'sx.id', '=', 's.user_id')
            ->leftJoin('user_profile_details as sp', 'sp.user_id', '=', 'sx.id')
            ->whereNotNull('sx.email_verified_at')
            ->select('sx.username', 'sp.country_code', 's.created_at as occurred_at', 'q.id as question_id', 'q.title as thread_title', 's.id as ref_id')
            ->orderByDesc('s.created_at')->limit($limit)->get()
            ->map(fn ($row) => $this->event($row, 'shared a thread', $row->thread_title, (int) $row->question_id, (int) $row->ref_id));
    }

    /**
     * Threads that have actually moved recently, for the landing "live" ticker.
     *
     * @return array{threads: Collection, windowHours: int|null, windowLabel: string}
     */
    private function buildTicker(int $pool): array
    {
        $moved = $this->movedThreads($pool);

        // A brand-new thread is news too, and `asked` is the only verb keyed off real ask time.
        foreach (DB::table('questions as q')
            ->where('q.audience', 'public')->whereNotNull('q.published_at')->whereNull('q.hidden_at')
            ->orderByDesc('q.published_at')->limit($pool)
            ->get(['q.id as question_id', 'q.published_at as at']) as $row) {
            $at = Carbon::parse($row->at);
            if ($at->lessThan(now()->subDays(self::ASKED_DAYS))) {
                continue;
            }
            $id = (int) $row->question_id;
            $now = now()->timestamp;
            $moved[$id] = max($moved[$id] ?? 0, min($at->timestamp, $now));
        }

        if ($moved === []) {
            return ['threads' => collect(), 'windowHours' => null, 'windowLabel' => 'recent'];
        }
        arsort($moved);
        // Prefer genuine movement; only reach further back if that leaves the strip too short.
        $cutoff = now()->subDays(30)->timestamp;
        $fresh = array_filter($moved, static fn (int $at): bool => $cutoff <= $at);
        $ids = array_slice(array_keys($fresh === [] ? $moved : $fresh), 0, $pool);

        $excluded = (array) config('quesvi.ticker.excluded_slugs', []);
        $rows = DB::table('questions as q')
            ->whereIn('q.id', $ids)
            ->where('q.audience', 'public')->whereNotNull('q.published_at')->whereNull('q.hidden_at')
            ->when($excluded !== [], static fn ($query) => $query->whereNotIn('q.slug', $excluded))
            ->get(['q.id', 'q.title', 'q.slug']);

        if ($rows->isEmpty()) {
            return ['threads' => collect(), 'windowHours' => null, 'windowLabel' => 'recent'];
        }

        $threads = $this->decorateThreads($rows, $moved);
        $priority = $threads->where('priority', true)->values();
        $other = $threads->where('priority', false)->values();

        // Two priority threads for every general one; each band is already newest-first.
        $ordered = collect();
        $i = 0;
        $j = 0;
        while ($i < $priority->count() || $j < $other->count()) {
            for ($k = 0; $k < 2 && $i < $priority->count(); $k++) {
                $ordered->push($priority[$i]);
                $i++;
            }
            if ($j < $other->count()) {
                $ordered->push($other[$j]);
                $j++;
            }
        }

        $hours = $this->activeWindow($ordered);

        return [
            'threads' => $ordered->values(),
            'windowHours' => $hours,
            'windowLabel' => $hours === null ? 'recent' : self::LABELS[$hours],
        ];
    }
    /** question id => timestamp of its newest movement, read from the indexes only. */
    private function movedThreads(int $limit): array
    {
        $moved = [];
        $note = static function ($rows) use (&$moved): void {
            foreach ($rows as $row) {
                $id = (int) $row->question_id;
                $moved[$id] = max($moved[$id] ?? 0, min(Carbon::parse($row->at)->timestamp, now()->timestamp));
            }
        };

        $answerIds = $this->recentIds('answers', $limit);
        if ($answerIds !== []) {
            $note(DB::table('answers')->whereIn('id', $answerIds)->select('question_id', 'created_at as at')->get());
        }

        $commentIds = $this->recentIds('answer_comments', $limit);
        if ($commentIds !== []) {
            $note(DB::table('answer_comments as c')->join('answers as a', 'a.id', '=', 'c.answer_id')
                ->whereIn('c.id', $commentIds)->select('a.question_id', 'c.created_at as at')->get());
        }

        foreach (['question_shares', 'question_likes', 'question_verifications'] as $table) {
            if (Schema::hasTable($table)) {
                $note(DB::table($table)->orderByDesc('created_at')->limit($limit)->select('question_id', 'created_at as at')->get());
            }
        }

        return $moved;
    }

    /** Attach topic, priority and a relative time to each thread row. */
    private function decorateThreads(Collection $rows, array $moved): Collection
    {
        $ids = $rows->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        $topics = [];
        if ($ids !== []) {
            foreach (DB::table('question_topics as qt')->join('topics as t', 't.id', '=', 'qt.topic_id')
                ->whereIn('qt.question_id', $ids)->orderBy('t.name')->get(['qt.question_id', 't.name', 't.slug']) as $row) {
                $qid = (int) $row->question_id;
                $topics[$qid] ??= ['name' => (string) $row->name, 'slug' => (string) $row->slug];
                $topics['priority:'.$qid] = ($topics['priority:'.$qid] ?? false) || in_array((string) $row->slug, self::PRIORITY_TOPICS, true);
            }
        }

        return $rows->map(function ($row) use ($moved, $topics): array {
            $id = (int) $row->id;
            $date = Carbon::createFromTimestamp((int) ($moved[$id] ?? now()->timestamp));

            return [
                'id' => $id,
                'title' => Str::limit(trim((string) $row->title), 62),
                'slug' => (string) ($row->slug ?? ''),
                'topic' => $topics[$id]['name'] ?? null,
                'priority' => (bool) ($topics['priority:'.$id] ?? false),
                'at' => $date->timestamp,
                'time' => $date->diffForHumans(short: true),
                'datetime' => $date->toIso8601String(),
            ];
        })->sortByDesc('at')->values();
    }

    /** Tightest ladder rung holding at least three threads, for the honest label. */
    private function activeWindow(Collection $threads): ?int
    {
        $now = now()->timestamp;
        foreach (self::WINDOWS as $hours) {
            $cutoff = $now - ($hours * 3600);
            $inside = $threads->filter(static fn (array $thread): bool => $cutoff <= $thread['at'])->count();
            if ($inside < 3) {
                continue;
            }

            return $hours;
        }

        return null;
    }
    public function activeThreads(?int $pool = null): array
    {
        $pool ??= max(8, (int) config('quesvi.ticker.pool', 48));

        return Cache::remember('community-ticker-v1:'.$pool, self::TTL_SECONDS, fn () => $this->buildTicker($pool));
    }
    private function latest_placeholder(): void
    {
    }

    private function corroborations(int $limit): Collection
    {
        if (! Schema::hasTable('question_verifications')) {
            return collect();
        }

        return DB::table('question_verifications as v')
            ->join('questions as q', 'q.id', '=', 'v.question_id')
            ->join('users as u', 'u.id', '=', 'v.user_id')
            ->leftJoin('user_profile_details as p', 'p.user_id', '=', 'u.id')
            ->whereNotNull('u.email_verified_at')
            ->where('q.audience', 'public')->whereNotNull('q.published_at')->whereNull('q.hidden_at')
            ->select('u.username', 'p.country_code', 'v.created_at as occurred_at', 'q.id as question_id', 'q.title as thread_title', 'v.id as ref_id')
            ->orderByDesc('v.created_at')->limit($limit)->get()
            ->map(fn ($row) => $this->event($row, 'confirmed a thread still works', $row->thread_title, (int) $row->question_id, (int) $row->ref_id));
    }

    /**
     * Attach the primary topic (so the toast says what the activity is *about*) and work out
     * whether it belongs to the priority band. A thread counts as priority if ANY of its
     * topics is, not just the alphabetically first one.
     */
    private function decorate(Collection $events): Collection
    {
        $needsTopic = $events->filter(static fn (array $event): bool => $event['topicSlug'] === null && $event['questionId'] !== null);
        $ids = $needsTopic->pluck('questionId')->unique()->filter()->values()->all();

        $topics = [];
        if ($ids !== []) {
            foreach (DB::table('question_topics as qt')->join('topics as t', 't.id', '=', 'qt.topic_id')
                ->whereIn('qt.question_id', $ids)->orderBy('t.name')->get(['qt.question_id', 't.name', 't.slug']) as $row) {
                $topics[(int) $row->question_id] ??= ['name' => (string) $row->name, 'slug' => (string) $row->slug];
                $topics['priority:'.(int) $row->question_id] ??= in_array((string) $row->slug, self::PRIORITY_TOPICS, true);
                $topics['priority:'.(int) $row->question_id] = $topics['priority:'.(int) $row->question_id] || in_array((string) $row->slug, self::PRIORITY_TOPICS, true);
            }
        }

        return $events->map(function (array $event) use ($topics): array {
            if ($event['topicSlug'] === null && $event['questionId'] !== null) {
                $topic = $topics[$event['questionId']] ?? null;
                $event['topicSlug'] = $topic['slug'] ?? null;
                $event['topic'] ??= $topic['name'] ?? null;
                $event['topicUrl'] ??= $topic ? app_url('topics/'.$topic['slug']) : null;
            }

            $event['priority'] = $event['topicSlug'] !== null
                ? in_array($event['topicSlug'], self::PRIORITY_TOPICS, true)
                : (bool) ($topics['priority:'.(int) $event['questionId']] ?? false);
            $event['threadKey'] = $event['questionId'] !== null ? 'q'.$event['questionId'] : 'r'.$event['refId'];

            return $event;
        })->values();
    }

    /** The verb's own glyph, so the card signals *what* happened before you read it. */
    private function icon(string $action): string
    {
        return [
            'asked a new question' => 'bi-patch-question',
            'answered a thread' => 'bi-chat-left-text',
            'replied in a thread' => 'bi-reply',
            'replied to an answer' => 'bi-chat-dots',
            'confirmed a thread still works' => 'bi-patch-check',
            'liked a thread' => 'bi-hand-thumbs-up',
            'liked an answer' => 'bi-heart',
            'followed a question' => 'bi-bell',
            'shared a thread' => 'bi-share',
        ][$action] ?? 'bi-activity';
    }

    /** Turn a question-linked row into a public activity event. */
    private function event(
        object $row,
        string $action,
        ?string $title = null,
        ?int $questionId = null,
        ?int $refId = null,
        bool $isFirst = false
    ): ?array {
        $code = strtoupper((string) ($row->country_code ?? ''));
        static $countryNames = null;
        $countryNames ??= CountryCatalog::all();
        $country = $code !== '' ? ($countryNames[$code] ?? null) : null;
        $flagPath = $country ? public_path('assets/img/country-flags/'.strtolower($code).'.svg') : null;
        if (trim((string) $row->username) === '' || $questionId === null || ! $country || ! $flagPath || ! is_file($flagPath)) {
            return null;
        }

        $date = Carbon::parse($row->occurred_at);
        // One imported question is dated 2028; without this the toast read "1 year from now".
        $future = $date->isFuture();
        $stamp = $future ? now() : $date;

        return [
            'username' => (string) $row->username,
            'country' => $country,
            'countryCode' => $country ? strtolower($code) : null,
            'flagUrl' => $country ? app_url('assets/img/country-flags/'.strtolower($code).'.svg') : null,
            'action' => $action,
            'actionIcon' => $this->icon($action),
            'title' => $title !== null && trim($title) !== '' ? Str::limit(trim($title), 68) : null,
            'topic' => null,
            'topicSlug' => null,
            'topicUrl' => null,
            'priority' => false,
            'threadKey' => 'q'.$questionId,
            'isFirst' => $isFirst,
            'time' => $future ? 'just now' : $date->diffForHumans(),
            'datetime' => $stamp->toIso8601String(),
            'timestamp' => $stamp->timestamp,
            'key' => hash('sha256', $action.'|'.$row->occurred_at.'|'.$row->username.'|'.($refId ?? $questionId ?? 0)),
            'url' => app_url('q/'.$questionId),
            'questionId' => $questionId,
            'refId' => $refId,
        ];
    }
}
