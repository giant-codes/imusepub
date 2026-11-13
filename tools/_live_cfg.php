<?php
$host=parse_url(env('APP_URL','http://localhost/darkquora'),PHP_URL_HOST);
return [
    'isolated'=>(bool)env('QUESVI_ISOLATED',false),
    'indexing'=>(bool)env('QUESVI_PUBLIC_INDEXING',false)&&!in_array($host,['localhost','127.0.0.1','::1']),
    // Landing "live" ticker. The strip shows threads that actually moved recently rather than
    // the highest ids, leads with the priority topics, and rotates a slice so two refreshes differ.
    'ticker'=>[
        'size'=>(int)env('QUESVI_TICKER_SIZE',12),
        'pool'=>(int)env('QUESVI_TICKER_POOL',48),
        'rotation_seconds'=>(int)env('QUESVI_TICKER_ROTATION',40),
        'seconds_per_item'=>3.4,
        // Fixture/seed threads must not lead a "live" strip forever.
        'excluded_slugs'=>[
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
    'feed'=>[
        'lead_topics'=>[
            'carding'=>273,
            'hacking'=>11,
            'method'=>2247,
            'methods'=>31,
            'banks'=>272,
            'cards'=>203,
            'cashout'=>179,
            'archive'=>5005,
            'security'=>1189,
            'crypto'=>932,
            'fullz'=>234,
            'bins'=>200,
            'checkers'=>160,
            'cybersecurity'=>92,
        ],
    ],

    // Cookie-free analytics. Off until a provider is set; see layouts/_head.blade.php.
    'analytics'=>[
        'provider'=>env('ANALYTICS_PROVIDER','none'),          // none | plausible | umami
        'script'=>env('ANALYTICS_SCRIPT','https://plausible.io/js/script.js'),
        'domain'=>env('ANALYTICS_DOMAIN'),
        'website_id'=>env('ANALYTICS_WEBSITE_ID'),
    ],
];

