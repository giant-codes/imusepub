<?php

$host = parse_url(env('APP_URL', 'http://localhost/darkquora'), PHP_URL_HOST);

return [
    'isolated' => (bool) env('QUESVI_ISOLATED', false),
    // Footer badges, one source of truth so a claim change is a single edit. "House ads only" is
    // the current truth; "Unsponsored" has to go the day inventory is sold to a third party.
    'footer' => [
        'badges' => ['Open to read', 'House ads only', 'Unsponsored'],
    ],
    'indexing' => (bool) env('QUESVI_PUBLIC_INDEXING', false) && ! in_array($host, ['localhost', '127.0.0.1', '::1']),
    // Landing "live" ticker. The strip shows threads that actually moved recently rather than
    // the highest ids, leads with the priority topics, and rotates a slice so two refreshes differ.
    'ticker' => [
        'size' => (int) env('QUESVI_TICKER_SIZE', 12),
        'pool' => (int) env('QUESVI_TICKER_POOL', 48),
        'rotation_seconds' => (int) env('QUESVI_TICKER_ROTATION', 40),
        'seconds_per_item' => 3.4,
        // Fixture/seed threads must not lead a "live" strip forever.
        'excluded_slugs' => [
            'reply-page-fixtures-question',
            'otto-carding-germany-behaviour',
            'noon-carding-gulf-marketplaces',
            'rakuten-carding-japan-behaviour',
            'lazada-carding-regional-behaviour',
            'shopee-carding-southeast-asia',
            'mercado-libre-carding-latam-marketplaces',
            'takealot-carding-south-africa',
            'jumia-carding-african-ecommerce-behaviour',
            'myntra-carding-indian-fashion-returns',
        ],
    ],
    // The landing feed leads with these topics so the shop window stays on-brand. Each value is
    // that topic's rough pool size, used only as a rarity bias: rare topics surface earlier, so
    // the much larger `method` bucket cannot swamp the opening batches. The last four entries are
    // the newer archive batches (heritage, cyber, cyber2, fullz, crypto) which would otherwise sit
    // behind every on-brand thread, because a topic that is not listed here sorts to the back.
    'feed' => [
        'lead_topics' => [
            // Carding-era core
            'carding' => 273,
            'hacking' => 11,
            'method' => 2247,
            'methods' => 31,
            'banks' => 272,
            'cards' => 203,
            'cashout' => 179,
            'archive' => 5005,
            'fullz' => 234,
            'bins' => 200,
            'checkers' => 160,
            'cybersecurity' => 92,
            // Crypto pack (2,000 threads) — bias kept low so the newest batch draws into the
            // opening batches instead of sitting behind the older carding/fullz pools.
            'crypto' => 120,
            'security' => 300,
            'exchanges' => 110,
            'wallets' => 105,
            'payments' => 105,
            'opsec' => 115,
            'basics' => 100,
            'scams' => 100,
            'beginners' => 130,
            'markets' => 130,
            'tracing' => 95,
            'regulation' => 95,
            'recovery' => 90,
            'taxes' => 90,
            'nfts' => 85,
            'mining' => 85,
            'defi' => 85,
            'banking' => 90,
            'stablecoins' => 85,
            'adoption' => 90,
            'privacy' => 90,
            'culture' => 95,
            'fraud' => 140,
            'tools' => 150,
            'shops' => 150,
            'hardware' => 120,
            'energy' => 120,
            'dark-web' => 150,
            'bitcoin' => 110,
        ],
    ],

    // Cookie-free analytics. Off until a provider is set; see layouts/_head.blade.php.
    'analytics' => [
        'provider' => env('ANALYTICS_PROVIDER', 'none'),          // none | plausible | umami
        'script' => env('ANALYTICS_SCRIPT', 'https://plausible.io/js/script.js'),
        'domain' => env('ANALYTICS_DOMAIN'),
        'website_id' => env('ANALYTICS_WEBSITE_ID'),
    ],
];
