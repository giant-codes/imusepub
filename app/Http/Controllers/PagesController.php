<?php

namespace App\Http\Controllers;

use App\Services\AdminSettings;
use App\Services\ContentAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Publisher pages: the surfaces a reader (and a search reviewer) checks to decide whether a
 * site is a real publication or a scraper with a theme.
 *
 * Copy is drafted here and deliberately handwritten in the Blade views so a human can edit
 * the words without touching logic. Facts on the pages are computed, not asserted, except
 * where a count would be misleading if it drifted (the import disclosure).
 */
class PagesController extends Controller
{
    public function __construct(private AdminSettings $settings, private ContentAccess $access) {}

    public function about(Request $request)
    {
        // The reply table is 1 GB, so a live COUNT(*) costs ~13s. Cache the whole set.
        $counts = Cache::remember('pages.about.counts', now()->addHours(6), fn () => [
            'threadCount' => (int) DB::table('questions')->whereNotNull('published_at')->whereNull('hidden_at')->count(),
            'importedThreads' => (int) DB::table('questions')->whereNotNull('published_at')->whereNull('hidden_at')->whereNotNull('historical_source_date')->count(),
            'topicCount' => (int) DB::table('topics')->count(),
            'memberCount' => (int) DB::table('users')->count(),
            'answerCount' => (int) DB::table('answers')->whereNotNull('published_at')->whereNull('hidden_at')->count(),
            'replyCount' => (int) DB::table('answer_comments')->whereNull('hidden_at')->count(),
        ]);

        return $this->render($request, 'pages.about', 'About', 'About', 'What Dark Quora is, who runs it, when it started, and the disclosure that early accounts and replies were imported from an archive.', 'AboutPage', $counts, 'About Dark Quora');
    }

    public function editorialPolicy(Request $request)
    {
        return $this->render($request, 'pages.editorial-policy', 'Editorial policy', 'Editorial policy', 'What gets published on Dark Quora, how moderation works, what a moderator can and cannot do, how threads are merged or archived, and the import disclosure in full.', 'WebPage');
    }

    public function corrections(Request $request)
    {
        return $this->render($request, 'pages.corrections', 'Corrections', 'Corrections and updates', 'How to report a dead method, a wrong BIN, or a broken link on Dark Quora, and exactly what happens to your report afterwards.', 'WebPage');
    }

    public function contact(Request $request)
    {
        return $this->render($request, 'pages.contact', 'Contact', 'Contact', 'How to reach Dark Quora, the response time to expect, and what the address is and is not for.', 'ContactPage');
    }

    public function howVerificationWorks(Request $request)
    {
        return $this->render($request, 'pages.how-verification-works', 'How member corroboration works', 'How member corroboration works', 'How community members review public discussions, what a corroboration label records, and why it is not a guarantee of accuracy, safety, or legality.', 'WebPage');
    }

    public function privacy(Request $request)
    {
        return $this->render($request, 'pages.privacy', 'Privacy', 'Privacy policy', 'What Dark Quora collects when you read or post, the cookies used, where data is stored, how long it is kept, who processes it, and how to have it corrected or removed.', 'PrivacyPolicy', [], null, 'privacy');
    }

    public function terms(Request $request)
    {
        return $this->render($request, 'pages.terms', 'Terms', 'Terms of service', 'The rules for using Dark Quora: accounts, your content and the licence you grant, acceptable use, verification, the imported archive, and the disclaimers that limit what the site promises.', 'WebPage', [], null, 'terms');
    }

    /**
     * Shared shell: unique meta, breadcrumb trail, one page-level JSON-LD node.
     *
     * @param  array<string, mixed>  $extra  extra view variables (e.g. live counts on /about)
     */
    private function render(Request $request, string $view, string $crumb, string $title, string $description, string $schemaType, array $extra = [], ?string $schemaName = null, ?string $path = null): \Illuminate\Http\Response
    {
        $site = str_ireplace('Quesvi', 'Dark Quora', (string) $this->settings->get('site_name', 'Dark Quora'));
        $template = str_ireplace('Quesvi', 'Dark Quora', (string) $this->settings->get('site_title_template', '{page} · {site}'));
        $indexing = $this->settings->publicIndexingAllowed();
        $viewer = $this->access->viewer($request);

        $canonical = app_url($path ?? ($crumb === 'About' ? 'about' : ($crumb === 'Editorial policy' ? 'editorial-policy' : ($crumb === 'Corrections' ? 'corrections' : ($crumb === 'Contact' ? 'contact' : 'how-verification-works')))));
        $organization = [
            '@type' => 'Organization',
            // Same @id as the sitewide footer node, so the two merge into one entity.
            '@id' => rtrim((string) config('app.url'), '/').'/#organization',
            'name' => $site,
            'url' => rtrim((string) config('app.url'), '/'),
            'logo' => app_url('assets/img/android-chrome-512x512.png'),
        ];

        // Only /about carries the Organization node; the other pages point at the same shape
        // so a crawler can resolve the publisher without a second fetch.
        $node = [
            '@context' => 'https://schema.org',
            '@type' => $schemaType,
            'name' => $schemaName ?? $title,
            'description' => $description,
            'url' => $canonical,
            'mainEntity' => $organization,
            'isPartOf' => ['@type' => 'WebSite', 'name' => $site, 'url' => rtrim((string) config('app.url'), '/')],
        ];

        $seo = [
            'title' => str_replace(['{page}', '{site}'], [$title, $site], $template),
            'description' => $description,
            'robots' => $indexing ? (string) $this->settings->get('robots_directives', 'index,follow') : 'noindex,follow',
            'canonical' => $canonical,
            'breadcrumbs' => [
                ['name' => 'Home', 'url' => app_url('')],
                ['name' => $crumb, 'url' => $canonical],
            ],
            'structured_data' => $node,
        ];

        return response()
            ->view($view, ['seo' => $seo, 'viewer' => $viewer] + $extra)
            ->header('Cache-Control', $viewer ? 'no-store, private' : 'public, max-age=3600, stale-while-revalidate=600');
    }
}
