<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Builds the sitemap index and one urlset per group: core pages, profiles, replies.
 *
 * The index is built from the FILES THAT EXIST, never from arithmetic over a row
 * count: `max(1, ceil(count / CHUNK))` advertises a chunk that may never have been
 * written (it returns 1 even when zero replies qualify), which is a phantom `<loc>`
 * pointing at a 404. Hosts come from the canonical apex in config, never from the
 * request host.
 */
class SitemapBuilder
{
    /** Hard per-file cap from the sitemaps.org protocol. */
    public const MAX_URLS = 50000;

    /** URLs per reply chunk file: far below the cap so files stay debuggable. */
    public const REPLY_CHUNK = 10000;

    /**
     * Minimum visible replies before a reply page is submitted.
     *
     * MUST mirror the page's own canonical rule: `QaInteractionController` marks a
     * reply page thin (`$thin = $replyTotal < 3`) and canonicalises it up to the
     * thread, self-canonicalising from three replies upward.
     */
    public const REPLY_MIN = 3;

    /**
     * Minimum activity a member needs before their profile is submitted at all.
     *
     * One is the measured line: a profile with a single question, answer or reply still renders
     * the member's name, country and that item — something a crawler can index. A profile with no
     * activity renders an empty shell. Raise this and the rule starts dropping members who have
     * posted once; see tools/profile-coverage-check.php for the numbers.
     */
    public const PROFILE_MIN_ACTIVITY = 1;

    /**
     * Minimum live threads before a tag is submitted.
     *
     * The tag page controller uses the same number to decide `noindex`, so the two
     * signals cannot drift apart.
     */
    public const TAG_MIN = 20;

    /** Reply URLs per chunk. A property (not only the const) so tests can drive chunking. */
    public int $replyChunk = self::REPLY_CHUNK;

    public function __construct(private ContentAccess $access, private AdminSettings $settings) {}

    public function enabled(): bool
    {
        return $this->settings->publicIndexingAllowed() && $this->settings->enabled('sitemap_enabled', true);
    }

    // -- host ---------------------------------------------------------------

    private ?string $originMemo = null;

    /**
     * Canonical origin + base path: `canonical_domain` if set, else `app.url`.
     *
     * Never `request()->getHost()`: the generator runs in console (no request at
     * all) and the controller path must agree with what the generator wrote.
     *
     * Memoised because `url()` is called once per URL — and `AdminSettings::get()`
     * runs an `information_schema` `hasTable()` check on every call, which turned a
     * 170,000-URL reply set into ~340,000 extra queries.
     */
    public function origin(): string
    {
        if ($this->originMemo !== null) {
            return $this->originMemo;
        }

        $configured = trim((string) $this->settings->get('canonical_domain', ''));

        if ($configured === '') {
            $configured = (string) config('app.url', 'http://localhost');
        }

        $site = parse_url($configured) ?: [];
        $scheme = $site['scheme'] ?? 'https';
        $host = (string) ($site['host'] ?? 'localhost');
        $port = isset($site['port']) ? ':'.$site['port'] : '';
        $base = rtrim((string) ($site['path'] ?? ''), '/');

        return $this->originMemo = $scheme.'://'.$host.$port.$base;
    }

    /** Absolute apex URL for a path. Root keeps its trailing slash, subpaths do not. */
    public function url(string $path = ''): string
    {
        $base = rtrim($this->origin(), '/');
        $path = ltrim($path, '/');

        return $path === '' ? $base.'/' : $base.'/'.$path;
    }

    // -- counts -------------------------------------------------------------

    private ?int $count = null;

    /**
     * How many reply pages are eligible.
     *
     * Raw on purpose: `$query->count()` replaces the select list and drops the STRAIGHT_JOIN
     * hint. The hint alone is not enough though — with the reply threshold left as a correlated
     * subquery the count has no early stop and runs ~4x slower (295-333 s against 56 s here), so
     * the threshold is expressed as a join plus HAVING instead: one pass, same filter set as
     * replyGrouped(), and the hint keeps the join order off the questions table.
     */
    public function replyCount(): int
    {
        return $this->count ??= (int) DB::selectOne(
            'SELECT COUNT(*) AS aggregate FROM ('
            .'SELECT STRAIGHT_JOIN a.id FROM answers a'
            .' JOIN questions q ON q.id = a.question_id'
            .' JOIN answer_comments c ON c.answer_id = a.id AND c.hidden_at IS NULL'
            .' WHERE a.published_at IS NOT NULL AND a.hidden_at IS NULL AND a.removed_at IS NULL'
            .' AND q.published_at IS NOT NULL AND q.hidden_at IS NULL AND q.audience = ?'
            .' AND NOT EXISTS (SELECT 1 FROM question_seo qs WHERE qs.question_id = q.id AND qs.noindex = 1)'
            .' GROUP BY a.id HAVING COUNT(c.id) >= '.self::REPLY_MIN
            .') grouped',
            ['public'],
        )->aggregate;
    }

    /** Reference implementation: the builder COUNT the raw query has to match. */
    public function replyCountViaBuilder(): int
    {
        return $this->replyGrouped()->count();
    }

    /** Chunks the current data would need. The index uses the files instead. */
    public function replyChunkCount(): int
    {
        return (int) ceil($this->replyCount() / max(1, $this->replyChunk));
    }

    /**
     * Reply count from a fresh query, bypassing the memo.
     *
     * `replyCount()` is memoised, so during a long generation it reports the value
     * from the first call. Coverage checks need the value as it is *now*.
     */
    public function freshReplyCount(): int
    {
        $this->count = null;

        return $this->replyCount();
    }

    /** Is this specific answer's reply page eligible for the sitemap? */
    public function replyPageEligible(int $answerId): bool
    {
        return $this->replyQuery()->where('a.id', $answerId)->exists();
    }

    // -- index --------------------------------------------------------------

    /**
     * The sitemap index, built from a directory listing of files that exist.
     *
     * @param  list<string>  $files  basenames, in the order they should appear
     */
    public function index(array $files): string
    {
        $today = now()->toDateString();
        $xml = '<?xml version="1.0" encoding="UTF-8"?><sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';

        foreach ($files as $file) {
            $xml .= '<sitemap><loc>'.htmlspecialchars($this->url($file), ENT_XML1).'</loc><lastmod>'.$today.'</lastmod></sitemap>';
        }

        return $xml.'</sitemapindex>';
    }

    /**
     * Sitemap files actually present in a directory, deterministically ordered:
     * main, users, replies-1, replies-2, ... (natural, not string, sort).
     *
     * @return list<string>
     */
    public function filesOnDisk(?string $dir = null): array
    {
        $dir ??= public_path();
        $found = [];

        foreach (glob($dir.DIRECTORY_SEPARATOR.'sitemap-*.xml') ?: [] as $path) {
            $name = basename($path);

            if (preg_match('/^sitemap-(main|users|replies-\d+)\.xml$/', $name) === 1) {
                $found[$name] = true;
            }
        }

        $main = isset($found['sitemap-main.xml']) ? ['sitemap-main.xml'] : [];
        $users = isset($found['sitemap-users.xml']) ? ['sitemap-users.xml'] : [];
        $replies = [];

        foreach (array_keys($found) as $name) {
            if (str_starts_with($name, 'sitemap-replies-')) {
                $replies[] = $name;
            }
        }

        natsort($replies);

        return [...$main, ...$users, ...$replies];
    }

    // -- groups -------------------------------------------------------------

    /** Core pages: publisher pages, topic hubs, thread slugs, guides. No profiles. */
    public function main(): string
    {
        $xml = $this->header();
        $xml .= $this->urlNode($this->url(''), now()->toDateString());
        $xml .= $this->urlNode($this->url('topics'), now()->toDateString());

        // Publisher pages. One date for the set: they change together, rarely.
        $today = now()->toDateString();
        foreach (['about', 'editorial-policy', 'corrections', 'how-verification-works', 'contact', 'privacy', 'terms'] as $page) {
            $xml .= $this->urlNode($this->url($page), $today);
        }

        // Mirror the index filter: hidden tags must not be submitted, and neither must tags
        // below the indexable threshold (they are noindex, so submitting them is a mixed signal).
        $topicQuery = DB::table('topics as t')->leftJoin('topic_admin_metadata as m', 'm.topic_id', '=', 't.id')
            ->where(fn (Builder $q) => $q->whereNull('m.hidden')->orWhere('m.hidden', false))
            ->whereRaw('(SELECT COUNT(*) FROM question_topics qt JOIN questions q2 ON q2.id = qt.question_id WHERE qt.topic_id = t.id AND q2.hidden_at IS NULL AND q2.published_at IS NOT NULL AND q2.audience = \'public\') >= '.self::TAG_MIN)
            ->select('t.id', 't.slug', 'm.updated_at');

        $this->eachById($topicQuery, 't.id', 'id', 500, function ($rows) use (&$xml): void {
            foreach ($rows as $topic) {
                $xml .= $this->urlNode($this->url('topics/'.$topic->slug), $topic->updated_at ?? null);
            }
        });

        $questionQuery = $this->access->scopeQuestions(DB::table('questions as q'), null)
            ->where('q.audience', 'public')
            ->whereNotNull('q.slug')->where('q.slug', '<>', '')
            // Mirror the controller's thin-thread noindex exactly: zero visible answers AND a
            // body under 120 chars. Submitting a noindexed URL is a mixed signal.
            ->whereRaw('NOT ((SELECT COUNT(*) FROM answers thin_a WHERE thin_a.question_id = q.id AND thin_a.hidden_at IS NULL AND thin_a.removed_at IS NULL AND thin_a.published_at IS NOT NULL) = 0 AND CHAR_LENGTH(TRIM(COALESCE(q.body, \'\'))) < 120)')
            ->whereNotExists(fn (Builder $sub) => $sub->selectRaw('1')->from('question_seo as qs')->whereColumn('qs.question_id', 'q.id')->where('qs.noindex', true))
            ->select('q.id', 'q.slug', 'q.updated_at', 'q.published_at');

        $this->eachById($questionQuery, 'q.id', 'id', 500, function ($rows) use (&$xml): void {
            foreach ($rows as $q) {
                // lastmod follows the last real activity (newest child), falling back to
                // publication — never verified_at.
                $xml .= $this->urlNode($this->url($q->slug), $q->updated_at ?? $q->published_at ?? null);
            }
        });

        $xml .= $this->urlNode($this->url('people'), now()->toDateString());

        // Guides get their own top-level section; lastmod follows the revision, not publication.
        if (DB::getSchemaBuilder()->hasTable('guides')) {
            $xml .= $this->urlNode($this->url('guides'), now()->toDateString());

            $guideQuery = DB::table('guides')->whereNotNull('published_at')
                ->select('id', 'slug', 'published_at', 'updated_at');

            $this->eachById($guideQuery, 'id', 'id', 500, function ($rows) use (&$xml): void {
                foreach ($rows as $guide) {
                    $xml .= $this->urlNode($this->url('guides/'.$guide->slug), $guide->updated_at ?? $guide->published_at);
                }
            });
        }

        return $xml.'</urlset>';
    }

    /**
     * Profiles only — their own file and their own counter.
     *
     * 1,500 profile URLs sharing a file with 24,000 core URLs diluted crawl budget
     * against the pages that matter.
     */
    public function users(): string
    {
        $xml = $this->header();

        $userQuery = DB::table('users as u')
            // The constant is 1 today, so the comparison folds; it is the switch that says the
            // any-activity filter is deliberate rather than accidental.
            ->when(self::PROFILE_MIN_ACTIVITY > 0, fn (Builder $builder) => $builder->where(function (Builder $query) { // @phpstan-ignore greater.alwaysTrue
                $query->whereExists(fn (Builder $sub) => $sub->selectRaw('1')->from('questions as active_question')
                    ->whereColumn('active_question.user_id', 'u.id')->whereNotNull('active_question.published_at')->whereNull('active_question.hidden_at'))
                    ->orWhereExists(fn (Builder $sub) => $sub->selectRaw('1')->from('answers as active_answer')
                        ->whereColumn('active_answer.user_id', 'u.id')->whereNotNull('active_answer.published_at')->whereNull('active_answer.hidden_at')->whereNull('active_answer.removed_at'))
                    ->orWhereExists(fn (Builder $sub) => $sub->selectRaw('1')->from('answer_comments as active_reply')
                        ->whereColumn('active_reply.user_id', 'u.id')->whereNull('active_reply.hidden_at'));
            }))
            ->select('u.id', 'u.username', 'u.created_at');

        $this->eachById($userQuery, 'u.id', 'id', 1000, function ($rows) use (&$xml): void {
            foreach ($rows as $person) {
                $xml .= $this->urlNode($this->access->userUrl($person->username, (int) $person->id), $person->created_at ?? null);
            }
        });

        return $xml.'</urlset>';
    }

    /**
     * Keyset paging for the ordered groups: `where id > last order by id limit n`.
     *
     * `chunk()` pages with LIMIT/OFFSET, so every slice makes MySQL walk and re-evaluate the
     * whole WHERE — correlated subqueries included — for all preceding rows. On the reply set
     * that is ~1.7M evaluations against 172k rows, and it is the bulk of the run time.
     *
     * @param  callable(Collection<int, stdClass>): void  $callback
     */
    private function eachById(Builder $query, string $column, string $attribute, int $size, callable $callback): void
    {
        $last = 0;

        while (true) {
            $rows = (clone $query)
                ->where($column, '>', $last)
                ->reorder($column)
                ->limit($size)
                ->get();

            if ($rows->isEmpty()) {
                return;
            }

            $callback($rows);

            $last = (int) $rows->last()->{$attribute};
        }
    }

    /**
     * One chunk of reply pages, chunked at REPLY_CHUNK.
     *
     * The controller's canonical rule makes these pages self-canonical from
     * REPLY_MIN replies upward, so they belong in the sitemap; thinner ones point
     * at the thread URL instead and are correctly left out.
     */
    public function replies(int $chunk): string
    {
        $rows = $this->replyQuery()
            ->skip(($chunk - 1) * $this->replyChunk)->take($this->replyChunk)
            ->get();

        return $this->repliesXml($rows);
    }

    /**
     * One keyset window of reply rows, starting strictly after `$afterId`.
     *
     * @return Collection<int, stdClass>
     */
    public function replyWindow(int $afterId, int $limit): Collection
    {
        $query = $this->replyQuery()->limit($limit);

        if ($afterId > 0) {
            $query->where('a.id', '>', $afterId);
        }

        return $query->get();
    }

    /**
     * Render reply rows as a urlset.
     *
     * @param  Collection<int, stdClass>  $rows
     */
    public function repliesXml(Collection $rows): string
    {
        $xml = $this->header();

        foreach ($rows as $row) {
            $xml .= $this->urlNode($this->url('answers/'.$row->id.'/comments'), $row->last_reply ?? $row->published_at ?? null);
        }

        return $xml.'</urlset>';
    }

    /** `<loc>` count of a generated file. */
    public function urlsIn(string $xml): int
    {
        return substr_count($xml, '<loc>');
    }

    /** @throws \RuntimeException when a group would breach the protocol cap */
    public function assertWithinCap(string $name, string $xml): void
    {
        $count = $this->urlsIn($xml);

        if ($count > self::MAX_URLS) {
            throw new \RuntimeException(sprintf('%s holds %d URLs, over the %d cap', $name, $count, self::MAX_URLS));
        }
    }

    private function header(): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
    }

    private function urlNode(string $loc, ?string $lastmod = null): string
    {
        $xml = '<url><loc>'.htmlspecialchars($loc, ENT_XML1).'</loc>';
        if ($lastmod) {
            $xml .= '<lastmod>'.htmlspecialchars(substr($lastmod, 0, 10), ENT_XML1).'</lastmod>';
        }

        return $xml.'</url>';
    }

    /** Page-1 reply pages only, with REPLY_MIN visible replies. */
    private function replyQuery(): Builder
    {
        return $this->replyGrouped();
    }

    /**
     * One row per eligible reply page, ordered by id.
     *
     * STRAIGHT_JOIN is load-bearing, not decoration: left to itself the planner drives from
     * `questions` (questions_eligibility), which means `a.id > $afterId` cannot bound the scan
     * and the whole set is materialised and filesorted before the LIMIT — so every chunk
     * re-does all the work. Forcing `answers` first lets MySQL range-scan the PRIMARY key in
     * `a.id` order, satisfy the join by PRIMARY lookup, and stop after the window.
     */
    private function replyGrouped(int $afterId = 0): Builder
    {
        $query = $this->access->scopeAnswers(DB::table('answers as a'), null)
            ->join('questions as q', 'q.id', '=', 'a.question_id')
            ->where('q.audience', 'public')
            ->whereNotExists(fn (Builder $sub) => $sub->selectRaw('1')->from('question_seo as qs')->whereColumn('qs.question_id', 'q.id')->where('qs.noindex', true))
            ->whereRaw('(SELECT COUNT(*) FROM answer_comments c WHERE c.answer_id = a.id AND c.hidden_at IS NULL) >= '.self::REPLY_MIN)
            ->selectRaw('STRAIGHT_JOIN a.id, a.published_at')
            ->selectRaw('(SELECT MAX(c.created_at) FROM answer_comments c WHERE c.answer_id = a.id AND c.hidden_at IS NULL) AS last_reply')
            ->orderBy('a.id');

        if ($afterId > 0) {
            $query->where('a.id', '>', $afterId);
        }

        return $query;
    }
}
