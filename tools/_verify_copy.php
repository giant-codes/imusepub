<?php

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Http\Controllers\QuesviController;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;

$fail = 0;
$pass = 0;
function ok(bool $cond, string $label): void
{
    global $fail, $pass;
    if ($cond) { $pass++; echo "  PASS  $label\n"; } else { $fail++; echo "  FAIL  $label\n"; }
}

app('view')->share('errors', new Illuminate\Support\ViewErrorBag);

/** Every blade + app php file, for a full-text sweep. */
$sources = [];
foreach (['resources/views', 'app'] as $root) {
    $walk = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($root), FilesystemIterator::SKIP_DOTS));
    foreach ($walk as $file) {
        if (! preg_match('/\.php$/', $file->getFilename())) { continue; }
        $sources[str_replace('\\', '/', $file->getPathname())] = (string) file_get_contents($file->getPathname());
    }
}
$all = implode("\n", $sources);

echo "== weak wording is gone ==\n";
$banned = [
    'Ask deeper.',
    'Share what you know.',
    'from the security community',
    'Community questions',
    'Big questions. Everyday wonders',
    'FOLLOW YOUR CURIOSITY',
    'HACKERS / BUILDERS / RESEARCHERS',
    'The next conversation starts',
    'Your experience could help',
    'Follow what fascinates you',
    'Good questions start great discussions',
    'where your curiosity left off',
    'Meet the people behind the questions',
    'Same curious minds',
    'Community notes',
    'Reply to Question',
    'Additional context',
    'Related discussions',
    'Meet the people',
    'curious about?',
];
foreach ($banned as $phrase) {
    ok(! str_contains($all, $phrase), 'gone: "'.$phrase.'"');
}

echo "== the live voice is in place ==\n";
$request = function (string $path, ?string $routeName = null, array $query = []): Request {
    $req = Request::create($path, 'GET', $query);
    if ($routeName !== null) {
        $route = new Route(['GET'], $path, static fn () => null);
        $route->name($routeName);
        $route->bind($req);
        $req->setRouteResolver(static fn () => $route);
    }
    app()->instance('request', $req);

    return $req;
};

$home = app(QuesviController::class)->index($request('/', 'root'))->getContent();
ok(str_contains($home, 'Dark web research.'), 'home H1 leads with the current line');
ok(str_contains($home, 'Security with context.'), 'home H1 second line carries the framing');
ok(str_contains($home, 'DARK WEB · PRIVACY · CYBERSECURITY'), 'home eyebrow is keyword-led');
ok(str_contains($home, 'Ask the community'), 'ask panel present');
ok(str_contains($home, 'Raise a question about privacy, cybersecurity, or online safety.'), 'ask panel speaks to the audience');
ok(str_contains($home, 'Latest questions in the archive'), 'feed heading in place');
ok(str_contains($home, 'How to contribute'), 'discovery note retitled');
ok(str_contains($home, 'Use reliable sources, add context, and protect personal data.'), 'discovery note advises the reader');
$feedSource = $sources[str_replace('\\', '/', base_path('resources/views/quesvi/feed.blade.php'))] ?? '';
ok(str_contains($feedSource, 'Start a public discussion with a clear question'), 'empty state rewritten in the feed view');

echo "== dark-web vocabulary present on the home page ==\n";
foreach (['dark-web', 'privacy', 'cybersecurity', 'fraud prevention', 'discussion', 'question', 'community'] as $word) {
    ok(stripos($home, $word) !== false, 'home copy mentions "'.$word.'"');
}

echo "== SEO stays compliant ==\n";
preg_match('#<meta name="description" content="([^"]+)"#', $home, $meta);
$desc = $meta[1] ?? '';
ok($desc !== '', 'home has a meta description');
ok(mb_strlen($desc) >= 70 && mb_strlen($desc) <= 158, 'meta description is '.mb_strlen($desc).' chars (70-158)');
ok(str_contains($desc, 'dark-web literacy') && str_contains($desc, 'cybersecurity'), 'meta description carries the head terms');
ok(substr_count($home, '<h1') === 1, 'exactly one H1 on the home page');
preg_match_all('#<title>([^<]+)</title>#', $home, $title);
ok(isset($title[1][0]) && str_contains($title[1][0], 'Dark Quora'), 'title still brands the site: '.($title[1][0] ?? ''));
ok(mb_strlen((string) ($title[1][0] ?? '')) <= 62, 'title stays inside the SERP width ('.mb_strlen((string) ($title[1][0] ?? '')).' chars)');
ok(str_contains((string) ($title[1][0] ?? ''), 'Dark web'), 'title carries the head term');

echo "== other surfaces ==\n";
$topics = app(QuesviController::class)->topics($request('/topics', 'topics'))->getContent();
ok(str_contains($topics, 'Follow topics relevant to your interests.'), 'topics hero in place');
$people = app(QuesviController::class)->peopleDirectory($request('/people', 'people.index'))->getContent();
ok(str_contains($people, 'The people behind the answers.'), 'people hero in place');
$about = app(App\Http\Controllers\PagesController::class)->about($request('/about', 'about'))->getContent();
ok(str_contains($about, 'The import disclosure, in full'), 'publisher page copy intact');

echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
