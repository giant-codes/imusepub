<?php

namespace App\Http\Controllers;

use App\Services\AdminSettings;
use App\Services\ContentAccess;
use App\Services\MediaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Publisher-authored guides: one hand-written page per topic, sitting above the community threads.
 *
 * Guides are written, not posted, so they carry a real account as author and an `Article` node
 * rather than the `QAPage` a thread gets.
 */
class GuideController extends Controller
{
    public function __construct(
        private ContentAccess $access,
        private MediaService $media,
        private AdminSettings $settings,
    ) {}

    /** Columns the index listing needs. */
    private const LIST_COLUMNS = ['g.id', 'g.slug', 'g.title', 'g.topic_id', 'g.published_at', 'g.updated_at'];

    public function index(Request $request)
    {
        $viewer = $this->access->viewer($request);
        $guides = DB::table('guides as g')->whereNotNull('g.published_at')
            ->orderByDesc('g.published_at')->orderByDesc('g.id')
            ->get(self::LIST_COLUMNS);

        $this->attachTopics($guides);

        $site = (string) $this->settings->get('site_name', 'Dark Quora');
        $canonical = app_url('guides');
        $seo = $this->seo('Guides', $canonical);
        $seo['description'] = 'Long-form editorial guides on topics in the Dark Quora archive. Review publication dates and sources; historical material may be incomplete or outdated.';
        $seo['breadcrumbs'] = [
            ['name' => 'Home', 'url' => app_url('')],
            ['name' => 'Guides', 'url' => $canonical],
        ];
        $seo['structured_data'] = [
            '@context' => 'https://schema.org',
            '@type' => 'CollectionPage',
            'name' => 'Guides',
            'url' => $canonical,
            'hasPart' => $guides->map(fn ($g) => [
                '@type' => 'Article',
                'headline' => $g->title,
                'url' => app_url('guides/'.$g->slug),
            ])->all(),
        ];

        return response()
            ->view('guides.index', compact('guides', 'viewer', 'seo'))
            ->header('Cache-Control', $viewer ? 'no-store, private' : 'public, max-age=600, stale-while-revalidate=600');
    }

    public function show(Request $request, string $slug)
    {
        $guide = DB::table('guides')->where('slug', $slug)->whereNotNull('published_at')->first();
        abort_unless($guide, 404);

        $viewer = $this->access->viewer($request);
        $topic = DB::table('topics as t')->leftJoin('topic_admin_metadata as m', 'm.topic_id', '=', 't.id')
            ->where('t.id', $guide->topic_id)->select('t.id', 't.slug', 't.name')->first();
        $author = $guide->author_id ? DB::table('users')->where('id', $guide->author_id)->first(['id', 'username']) : null;

        // Cross-link: the ten highest-scoring threads in the guide's own topic.
        $topThreads = collect();
        if ($topic) {
            $topThreads = DB::table('questions as q')
                ->join('question_topics as qt', 'qt.question_id', '=', 'q.id')
                ->where('qt.topic_id', $topic->id)
                ->whereNull('q.hidden_at')->whereNotNull('q.published_at')
                ->select('q.id', 'q.title', 'q.slug')
                ->orderByDesc('q.rank_score')->orderByDesc('q.created_at')->orderByDesc('q.id')
                ->limit(10)->get();
            $topThreads->each(fn ($t) => $t->canonical = $this->access->questionUrl($t));
        }

        $canonical = app_url('guides/'.$guide->slug);
        $site = (string) $this->settings->get('site_name', 'Dark Quora');
        $seo = $this->seo($guide->title, $canonical);

        $crumbs = [
            ['name' => 'Home', 'url' => app_url('')],
            ['name' => 'Guides', 'url' => app_url('guides')],
        ];
        if ($topic) {
            $crumbs[] = ['name' => $topic->name, 'url' => app_url('topics/'.$topic->slug)];
        }
        $crumbs[] = ['name' => $guide->title, 'url' => $canonical];
        $seo['breadcrumbs'] = $crumbs;

        $published = date(DATE_ATOM, strtotime((string) $guide->published_at));
        $modified = $guide->updated_at ? date(DATE_ATOM, strtotime((string) $guide->updated_at)) : $published;

        $article = [
            '@context' => 'https://schema.org',
            '@type' => 'Article',
            'headline' => $guide->title,
            'author' => $author
                ? ['@type' => 'Person', 'name' => $author->username, 'url' => $this->access->userUrl($author->username, (int) $author->id)]
                : ['@type' => 'Organization', 'name' => $site],
            'datePublished' => $published,
            'publisher' => [
                '@type' => 'Organization',
                'name' => $site,
                'url' => rtrim((string) config('app.url'), '/'),
                'logo' => ['@type' => 'ImageObject', 'url' => app_url('assets/img/android-chrome-512x512.png'), 'width' => 512, 'height' => 512],
            ],
            'mainEntityOfPage' => ['@type' => 'WebPage', '@id' => $canonical],
        ];
        if ($modified !== $published) {
            $article['dateModified'] = $modified;
        }
        $seo['structured_data'] = $article;

        // Body goes through the same allowlist as answers, so a guide cannot smuggle markup in.
        $body = $this->media->sanitizeHtml($guide->body);

        return response()
            ->view('guides.show', compact('guide', 'topic', 'author', 'topThreads', 'body', 'viewer', 'seo'))
            ->header('Cache-Control', $viewer ? 'no-store, private' : 'public, max-age=600, stale-while-revalidate=600');
    }
    /** Attach the owning topic to each guide row for the index listing. */
    private function attachTopics($guides): void
    {
        $ids = $guides->pluck('topic_id')->filter()->unique()->all();
        if ($ids === []) {
            return;
        }
        $topics = DB::table('topics')->whereIn('id', $ids)->select('id', 'name', 'slug')->get()->keyBy('id');
        $guides->each(fn ($g) => $g->topic = $topics->get($g->topic_id));
    }

    /** Shared SEO shell. */
    private function seo(string $title, string $canonical): array
    {
        $settings = app(AdminSettings::class);
        $site = str_ireplace('Quesvi', 'Dark Quora', (string) $settings->get('site_name', 'Dark Quora'));
        $template = (string) $settings->get('site_title_template', '{page} · {site}');
        $indexing = $settings->publicIndexingAllowed();

        return [
            'title' => str_replace(['{page}', '{site}'], [$title, $site], $template),
            'description' => '',
            'robots' => $indexing ? (string) $settings->get('robots_directives', 'index,follow') : 'noindex,follow',
            'canonical' => $canonical,
            'type' => 'article',
        ];
    }
}
