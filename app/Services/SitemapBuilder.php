<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Builds the sitemap index, the core urlset and the chunked reply-page urlsets.
 *
 * `php artisan seo:sitemaps` writes these into public/ so crawlers are served
 * static files; the controller routes remain as a fallback when files are absent.
 */
class SitemapBuilder
{
    /** URLs per reply chunk. */
    public const CHUNK = 45000;

    /**
     * Minimum visible replies before a reply page is submitted.
     *
     * At 3 the set was 126,015 URLs — over the 50k per-file limit once the core
     * pages are counted. Reply counts cluster hard at 24-37, so 32 is the lowest
     * round threshold that lands the set under 60,000.
     */
    public const REPLY_MIN = 32;

    /**
     * Minimum live threads before a tag is submitted.
     *
     * The tag page controller uses the same number to decide `noindex`, so the two signals
     * cannot drift apart. At 5 this kept 216 tags; at 20 it keeps the 135 with real depth and
     * drops the long tail of one-and-two-thread tags that were competing with each other.
     */
    public const TAG_MIN = 20;

    public function __construct(private ContentAccess $access, private AdminSettings $settings) {}

    public function enabled(): bool
    {
        return $this->settings->publicIndexingAllowed() && $this->settings->enabled('sitemap_enabled', true);
    }

    private ?int $count = null;

    public function replyCount(): int
    {
        return $this->count ??= $this->replyQuery()->count();
    }

    public function replyChunkCount(): int
    {
        return (int) max(1, ceil($this->replyCount() / self::CHUNK));
    }

    /** Is this specific answer's reply page eligible for the sitemap? */
    public function replyPageEligible(int $answerId): bool
    {
        return $this->replyQuery()->where('a.id', $answerId)->exists();
    }

    /**
     * @param  int|null  $chunks  Pass the generated chunk count to skip the COUNT(*),
     *                           which costs ~150s over the reply query.
     */
    public function index(?int $chunks = null): string
    {
        $today = now()->toDateString();
        $entry = static fn (string $loc): string => '<sitemap><loc>'.htmlspecialchars($loc, ENT_XML1).'</loc><lastmod>'.$today.'</lastmod></sitemap>';

        $xml = '<?xml version="1.0" encoding="UTF-8"?><sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        $xml .= $entry(app_url('sitemap-main.xml'));
        $chunks ??= $this->replyChunkCount();
        for ($i = 1; $i <= $chunks; $i++) {
            $xml .= $entry(app_url('sitemap-replies-'.$i.'.xml'));
        }

        return $xml.'</sitemapindex>';
    }

    public function main(): string
    {
        $xml = $this->header();
        $xml .= $this->url(app_url(''), now()->toDateString());
        $xml .= $this->url(app_url('topics'), now()->toDateString());

        // Publisher pages. One date for the set: they change together, rarely.
        $today = now()->toDateString();
        foreach (['about', 'editorial-policy', 'corrections', 'how-verification-works', 'contact', 'privacy', 'terms'] as $page) {
            $xml .= $this->url(app_url($page), $today);
        }

        // Mirror the index filter: hidden tags must not be submitted, and neither must tags
        // below the indexable threshold (they are noindex, so submitting them is a mixed signal).
        DB::table('topics as t')->leftJoin('topic_admin_metadata as m', 'm.topic_id', '=', 't.id')
            ->where(fn (Builder $q) => $q->whereNull('m.hidden')->orWhere('m.hidden', false))
            ->whereRaw('(SELECT COUNT(*) FROM question_topics qt JOIN questions q2 ON q2.id = qt.question_id WHERE qt.topic_id = t.id AND q2.hidden_at IS NULL AND q2.published_at IS NOT NULL AND q2.audience = \'public\') >= '.self::TAG_MIN)
            ->orderBy('t.id')->select('t.id', 't.slug', 'm.updated_at')
            ->chunk(500, function ($rows) use (&$xml) {
                foreach ($rows as $topic) {
                    $xml .= $this->url(app_url('topics/'.$topic->slug), $topic->updated_at ?? null);
                }
            });

        $this->access->scopeQuestions(DB::table('questions as q'), null)
            ->where('q.audience', 'public')
            ->whereNotNull('q.slug')->where('q.slug', '<>', '')
            // Mirror the controller's thin-thread noindex exactly: zero visible answers AND a
            // body under 120 chars. Submitting a noindexed URL is a mixed signal.
            ->whereRaw('NOT ((SELECT COUNT(*) FROM answers thin_a WHERE thin_a.question_id = q.id AND thin_a.hidden_at IS NULL AND thin_a.published_at IS NOT NULL) = 0 AND CHAR_LENGTH(TRIM(COALESCE(q.body, \'\'))) < 120)')
            ->whereNotExists(fn (Builder $sub) => $sub->selectRaw('1')->from('question_seo as qs')->whereColumn('qs.question_id', 'q.id')->where('qs.noindex', true))
            ->orderBy('q.id')->select('q.id', 'q.slug', 'q.updated_at', 'q.published_at')
            ->chunk(500, function ($rows) use (&$xml) {
                foreach ($rows as $q) {
                    // lastmod follows the last real activity (newest child), falling back to
                    // publication — never verified_at.
                    $xml .= $this->url(app_url($q->slug), $q->updated_at ?? $q->published_at ?? null);
                }
            });

        $xml .= $this->url(app_url('people'), now()->toDateString());

        // Guides get their own top-level section; lastmod follows the revision, not publication.
        if (DB::getSchemaBuilder()->hasTable('guides')) {
            $xml .= $this->url(app_url('guides'), now()->toDateString());
            DB::table('guides')->whereNotNull('published_at')->orderBy('id')
                ->select('slug', 'published_at', 'updated_at')
                ->chunk(500, function ($rows) use (&$xml) {
                    foreach ($rows as $guide) {
                        $xml .= $this->url(app_url('guides/'.$guide->slug), $guide->updated_at ?? $guide->published_at);
                    }
                });
        }

        // Only profiles with real activity are submitted. The 12 zero-activity imported
        // accounts are reachable but too thin to compete, so they stay out of the sitemap.
        DB::table('users as u')
            ->where(function (Builder $query) {
                $query->whereExists(fn (Builder $sub) => $sub->selectRaw('1')->from('questions as active_question')
                    ->whereColumn('active_question.user_id', 'u.id')->whereNotNull('active_question.published_at')->whereNull('active_question.hidden_at'))
                    ->orWhereExists(fn (Builder $sub) => $sub->selectRaw('1')->from('answers as active_answer')
                        ->whereColumn('active_answer.user_id', 'u.id')->whereNotNull('active_answer.published_at')->whereNull('active_answer.hidden_at'))
                    ->orWhereExists(fn (Builder $sub) => $sub->selectRaw('1')->from('answer_comments as active_reply')
                        ->whereColumn('active_reply.user_id', 'u.id')->whereNull('active_reply.hidden_at'));
            })
            ->orderBy('u.id')->select('u.id', 'u.username', 'u.created_at')
            ->chunk(1000, function ($rows) use (&$xml) {
                foreach ($rows as $person) {
                    $xml .= $this->url($this->access->userUrl($person->username, (int) $person->id), $person->created_at ?? null);
                }
            });

        return $xml.'</urlset>';
    }

    public function replies(int $chunk): string
    {
        $rows = $this->replyQuery()
            ->select('a.id', 'a.published_at')
            ->selectRaw('(SELECT MAX(c.created_at) FROM answer_comments c WHERE c.answer_id = a.id AND c.hidden_at IS NULL) AS last_reply')
            ->orderBy('a.id')
            ->skip(($chunk - 1) * self::CHUNK)->take(self::CHUNK)
            ->get();

        $xml = $this->header();
        foreach ($rows as $row) {
            $xml .= $this->url(app_url('answers/'.$row->id.'/comments'), $row->last_reply ?? $row->published_at ?? null);
        }

        return $xml.'</urlset>';
    }

    private function header(): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
    }

    private function url(string $loc, ?string $lastmod = null): string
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
        return $this->access->scopeAnswers(DB::table('answers as a'), null)
            ->join('questions as q', 'q.id', '=', 'a.question_id')
            ->where('q.audience', 'public')
            ->whereNotExists(fn (Builder $sub) => $sub->selectRaw('1')->from('question_seo as qs')->whereColumn('qs.question_id', 'q.id')->where('qs.noindex', true))
            ->whereRaw('(SELECT COUNT(*) FROM answer_comments c WHERE c.answer_id = a.id AND c.hidden_at IS NULL) >= '.self::REPLY_MIN);
    }
}
