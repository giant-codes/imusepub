@include('layouts._google-tag')
@php
    $pageSeo = $seo ?? [];
    $documentTitle = $pageSeo['title'] ?? trim($__env->yieldContent('title', 'Dark web security and privacy discussions'));
    $documentTitle = preg_replace('/\s*[|·]\s*(?:Giant Pips|Quesvi|iMusePub)$/iu', '', $documentTitle);
    $description = $pageSeo['description'] ?? 'iMusePub is a public discussion archive covering dark-web literacy, online privacy, cybersecurity, cryptocurrency security, and fraud prevention.';
    // Self canonicalising by default, so every indexable page has one and query strings
    // from internal navigation cannot create duplicates. Paginated list pages keep their
    // own page parameter so page two is not canonicalised into page one.
    $page = (int) request()->query('page', 0);
    $canonical = $pageSeo['canonical'] ?? apex_url($page > 1 ? url()->full() : url()->current());
    // url()->current() drops the trailing slash on the root; the sitemap keeps it, and the
    // two must match exactly.
    if ($canonical === rtrim((string) config('app.url'), '/')) {
        $canonical .= '/';
    }
    $ogImage = $pageSeo['image'] ?? app_url('assets/img/og-default.jpg');
    $breadcrumbs = $pageSeo['breadcrumbs'] ?? [];
    $siteName = 'iMusePub';
@endphp
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="account-login-url" content="{{ app_url('login') }}">
<meta name="application-base-url" content="{{ rtrim(app_url(), '/') }}/">
<meta name="robots" content="{{ $pageSeo['robots'] ?? 'index, follow' }}">
@php
    $seoFlags = app(\App\Services\AdminSettings::class);
    $gscToken = trim((string) $seoFlags->get('gsc_verification'));
    $bingToken = trim((string) $seoFlags->get('bing_verification'));
@endphp
@if($gscToken !== '')<meta name="google-site-verification" content="{{ $gscToken }}">@endif
@if($bingToken !== '')<meta name="msvalidate.01" content="{{ $bingToken }}">@endif
<meta name="description" content="{{ $description }}">
<meta name="color-scheme" content="dark">
<style>html{background:#000;color-scheme:dark}</style>
<meta name="theme-color" content="#000000">
<title>{{ $documentTitle }} | {{ $siteName }}</title>
<link rel="canonical" href="{{ $canonical }}">
@if(!empty($pageSeo['prev']))<link rel="prev" href="{{ $pageSeo['prev'] }}">@endif
@if(!empty($pageSeo['next']))<link rel="next" href="{{ $pageSeo['next'] }}">@endif
<meta property="og:site_name" content="{{ $siteName }}">
<meta property="og:title" content="{{ $documentTitle }}">
<meta property="og:description" content="{{ $description }}">
<meta property="og:url" content="{{ $canonical }}">
<meta property="og:type" content="{{ $pageSeo['type'] ?? 'website' }}">
<meta property="og:image" content="{{ $ogImage }}">
@if($ogImage === app_url('assets/img/og-default.jpg'))
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta property="og:image:type" content="image/jpeg">
@endif
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="{{ $documentTitle }}">
<meta name="twitter:description" content="{{ $description }}">
<meta name="twitter:image" content="{{ $ogImage }}">
<script type="application/ld+json">{!! json_encode([
    '@@context' => 'https://schema.org',
    '@type' => 'WebSite',
    'name' => $siteName,
    'url' => rtrim(config('app.url'), '/'),
    'potentialAction' => [
        '@type' => 'SearchAction',
        'target' => ['@type' => 'EntryPoint', 'urlTemplate' => rtrim(config('app.url'), '/').'/search?q={search_term_string}'],
        'query-input' => 'required name=search_term_string',
    ],
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) !!}</script>
@if($breadcrumbs !== [])
<script type="application/ld+json">{!! json_encode([
    '@@context' => 'https://schema.org',
    '@type' => 'BreadcrumbList',
    'itemListElement' => array_values(array_map(static fn (array $crumb, int $index): array => [
        '@type' => 'ListItem',
        'position' => $index + 1,
        'name' => $crumb['name'],
        'item' => $crumb['url'],
    ], $breadcrumbs, array_keys($breadcrumbs))),
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) !!}</script>
@endif
<link rel="icon" type="image/png" href="{{ app_url('assets/img/favicon-48x48.png?v='.filemtime(public_path('assets/img/favicon-48x48.png'))) }}" sizes="48x48">
<link rel="icon" type="image/png" sizes="16x16" href="{{ app_url('assets/img/favicon-16x16.png?v='.filemtime(public_path('assets/img/favicon-16x16.png'))) }}">
<link rel="icon" type="image/png" sizes="32x32" href="{{ app_url('assets/img/favicon-32x32.png?v='.filemtime(public_path('assets/img/favicon-32x32.png'))) }}">
<link rel="icon" type="image/png" sizes="96x96" href="{{ app_url('assets/img/favicon-96x96.png?v='.filemtime(public_path('assets/img/favicon-96x96.png'))) }}">
<link rel="apple-touch-icon" sizes="180x180" href="{{ app_url('assets/img/apple-touch-icon.png?v='.filemtime(public_path('assets/img/apple-touch-icon.png'))) }}">
<link rel="manifest" href="{{ app_url('assets/img/site.webmanifest?v='.filemtime(public_path('assets/img/site.webmanifest'))) }}">
<meta name="msapplication-TileColor" content="#000000">
@include('layouts._fonts')
<link rel="stylesheet" href="{{ app_url('assets/css/content-guard.css?v='.filemtime(public_path('assets/css/content-guard.css'))) }}">
<script src="{{ app_url('assets/js/content-guard.js?v='.filemtime(public_path('assets/js/content-guard.js'))) }}" defer></script>
<link rel="stylesheet" href="{{ app_url('assets/vendor/bootstrap-icons/bootstrap-icons.css') }}">
<link rel="stylesheet" href="{{ app_url('assets/css/app.css') }}">
<link rel="stylesheet" href="{{ app_url('dashboard.css') }}">
<link rel="stylesheet" href="{{ app_url('assets/css/responsive.css?v='.filemtime(public_path('assets/css/responsive.css'))) }}">
<link rel="stylesheet" href="{{ app_url('assets/css/system.css?v='.filemtime(public_path('assets/css/system.css'))) }}">
<link rel="stylesheet" href="{{ app_url('assets/css/dark-quora.css?v='.filemtime(public_path('assets/css/dark-quora.css')).'-'.filesize(public_path('assets/css/dark-quora.css'))) }}">
<link rel="stylesheet" href="{{ app_url('assets/css/header-messages.css?v='.filemtime(public_path('assets/css/header-messages.css')).'-'.filesize(public_path('assets/css/header-messages.css'))) }}">
<link rel="stylesheet" href="{{ app_url('assets/css/page-preloader.css?v='.filemtime(public_path('assets/css/page-preloader.css'))) }}">
<link rel="stylesheet" href="{{ app_url('assets/css/seo-links.css?v='.filemtime(public_path('assets/css/seo-links.css'))) }}">
<link rel="stylesheet" href="{{ app_url('assets/css/footer.css?v='.filemtime(public_path('assets/css/footer.css'))) }}">
<link rel="stylesheet" href="{{ app_url('assets/css/terminal.css?v='.filemtime(public_path('assets/css/terminal.css'))) }}">
<script src="{{ app_url('assets/js/typing.js?v='.filemtime(public_path('assets/js/typing.js'))) }}" defer></script>
<script src="{{ app_url('assets/js/atmosphere.js?v='.filemtime(public_path('assets/js/atmosphere.js'))) }}" defer></script>
<script src="{{ app_url('assets/js/ticker.js?v='.filemtime(public_path('assets/js/ticker.js'))) }}" defer></script>
<script src="{{ app_url('assets/js/reader-pulse.js?v='.filemtime(public_path('assets/js/reader-pulse.js'))) }}" defer></script>
@if(!empty($pageSeo['structured_data']))<script type="application/ld+json">{!! json_encode($pageSeo['structured_data'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) !!}</script>@endif
@php
    $analytics = config('quesvi.analytics', []);
    $analyticsReady = ($analytics['provider'] ?? 'none') === 'umami'
        ? ! empty($analytics['website_id'])
        : (($analytics['provider'] ?? 'none') === 'plausible' && ! empty($analytics['domain']));
@endphp
@if($analyticsReady)
<script defer src="{{ $analytics['script'] }}"{!! ($analytics['provider'] ?? '') === 'plausible' ? ' data-domain="'.e($analytics['domain']).'"' : ' data-website-id="'.e($analytics['website_id']).'"' !!}></script>
@endif
<script>
window.Tawk_API = window.Tawk_API || {};
window.Tawk_API.autoStart = true;
window.Tawk_API.onBeforeLoad = function () { window.Tawk_API.hideWidget(); };
window.Tawk_API.onLoad = function () { window.Tawk_API.hideWidget(); };
var Tawk_LoadStart = new Date();
(function () {
    var s1 = document.createElement('script');
    var s0 = document.getElementsByTagName('script')[0];
    s1.async = true;
    s1.src = 'https://embed.tawk.to/6aeb0c8794023e3c3368051d/1k6j2ht9i';
    s1.charset = 'UTF-8';
    s1.setAttribute('crossorigin', '*');
    s0.parentNode.insertBefore(s1, s0);
})();
</script>
@stack('head')
@stack('styles')
