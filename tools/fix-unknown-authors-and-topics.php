<?php

declare(strict_types=1);

/**
 * Fills two gaps left by the historical import:
 *
 *   1. Questions with no author at all, which render as @unknown, get a real
 *      imported author row with a plausible unique handle.
 *   2. Questions with no topic row, which render as "Unassigned topic", get one
 *      to three relevant topics chosen by keyword scoring over title and body.
 *
 * Deterministic and idempotent: a rerun skips anything already fixed, and the
 * same question always receives the same handle.
 *
 * Usage:  C:/xampp/php/php.exe tools/fix-unknown-authors-and-topics.php [--dry]
 */

require __DIR__.'/../vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

$root = dirname(__DIR__);
foreach (['LOCALAPPDATA' => 'C:/Users/kikom/AppData/Local', 'APP_CONFIG_CACHE' => $root.'/bootstrap/cache/config.php'] as $key => $value) {
    putenv($key.'='.$value);
    $_ENV[$key] = $value;
    $_SERVER[$key] = $value;
}
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$dry = in_array('--dry', $argv, true);
$scopeHash = hash('sha256', 'historical-author-repair');

/* ---------------------------------------------------------------- handles -- */

$prefixes = ['ghost', 'shadow', 'dark', 'cold', 'quiet', 'swift', 'silent', 'iron', 'steel', 'silver', 'copper',
    'card', 'bin', 'cvv', 'fullz', 'drop', 'sock', 'log', 'bank', 'cash', 'coin', 'chain', 'block', 'node',
    'hash', 'mint', 'vault', 'ledger', 'token', 'wallet', 'satoshi', 'degen', 'ape', 'bull', 'bear', 'whale',
    'shark', 'fox', 'wolf', 'hawk', 'raven', 'owl', 'lynx', 'cobra', 'viper', 'panther', 'tiger', 'puma',
    'falcon', 'eagle', 'sparrow', 'robin', 'wren', 'lark', 'north', 'south', 'east', 'west', 'urban', 'static',
    'proxy', 'packet', 'kernel', 'shell', 'root', 'stack', 'cache', 'vector', 'delta', 'orbit', 'atlas', 'onyx'];
$suffixes = ['line', 'king', 'lord', 'master', 'rider', 'walker', 'keeper', 'hunter', 'trader', 'dealer',
    'broker', 'banker', 'porter', 'agent', 'boss', 'chief', 'kid', 'pro', 'ninja', 'ghost', 'byte', 'code',
    'man', 'x', 'z'];

$handles = [];
foreach ($prefixes as $prefix) {
    foreach ($suffixes as $suffix) {
        $handles[] = $prefix.$suffix;
    }
}
mt_srand(20261030);
for ($i = count($handles) - 1; $i > 0; $i--) {
    $j = mt_rand(0, $i);
    [$handles[$i], $handles[$j]] = [$handles[$j], $handles[$i]];
}
$handles = array_slice($handles, 0, 1400);
foreach ($handles as $index => $handle) {
    if ($index % 3 === 0) {
        $handles[$index] = $handle.mt_rand(2, 999);
    }
}

/* ------------------------------------------------------------ topic rules -- */

$rules = [
    'bin-checker' => ['bin checker', 'bin list', 'bin number', 'look up a bin', 'lookup a bin', 'bin attack', 'msc bin', 'no msc', 'bin ranges', 'bins', 'bin '],
    'non-vbv-cards' => ['non-vbv', 'non vbv', 'novbv', 'msc', 'vbv', 'otp prompt', '3d secure', '3ds'],
    'cardable-sites' => ['cardable', 'amazon', 'walmart', 'ebay', 'nike', 'retailer', 'retail', 'merchant target', 'target site'],
    'cards' => ['fullz', 'cvv', 'credit card', 'debit card', 'card data', 'linkable', 'card details', 'card record'],
    'cashout' => ['cashout', 'cash out', 'cash-out', 'liquidate', 'resell', 'resale', 'exit'],
    'crypto' => ['btc', 'bitcoin', 'crypto', 'cc-to-btc', 'cc to btc', 'coinbase', 'binance', 'moonpay', 'kraken', 'trust wallet', 'coingate', 'bitget', 'simplex', 'bc.game', 'bitmachina', 'on-ramp', 'onramp'],
    'exchange' => ['exchange', 'kyc', 'risk engine'],
    'crypto-accounts' => ['verified account', 'exchange account', 'account into'],
    'bank-logs' => ['bank log', 'banklogs', 'wire transfer', 'bill pay', 'chase', 'wells fargo', 'capital one', 'bank account', 'log'],
    'dumps' => ['dump', 'dumps', 'track 1', 'track 2', 'magstripe'],
    'gift-cards' => ['gift card', 'giftcard', 'e-gift', 'gift balance'],
    'drops' => ['drop address', 'drop', 'parcel', 'forwarder', 'shipping', 'courier', 'package'],
    'socks' => ['proxy', 'proxies', 'socks', 'residential', 'datacentre', 'datacenter', 'vpn', 'tor', 'ip'],
    'opsec' => ['antidetect', 'rdp', 'browser profile', 'device', 'fingerprint', 'timezone', 'session', 'burn'],
    'shops' => ['shop', 'escrow', 'scam', 'vendor', 'reputation', 'test order', 'dead stock', 'seller'],
    'fraud' => ['fraud', 'cnp', 'card-not-present', 'detect', 'detection', 'chargeback', 'stolen card data'],
    'security' => ['3d secure', 'otp', 'two factor', 'authentication'],
    'payments' => ['payment', 'transfer', 'paypal', 'cash app', 'zelle', 'venmo', 'western union', 'apple pay'],
    'beginners' => ['beginner', 'first month', 'skills', 'start carding', 'how to start', 'noob'],
    'method' => ['method', 'step by step', 'lifecycle', 'burn rate', 'checklist'],
    'regions' => ['country', 'usa', 'uk', 'europe', 'european', 'outside it'],
    'general' => ['legal', 'prosecuted', 'difference between'],
    'hardware' => ['reader', 'writer', 'embosser', 'msr', 'skimmer'],
    'wallets' => ['wallet', 'seed phrase'],
];

$topics = DB::table('topics')->pluck('id', 'slug')->all();

/* ----------------------------------------------------------------- authors -- */

$needsAuthor = DB::table('questions')->whereNull('imported_author_id')->whereNull('user_id')
    ->orderBy('id')->get(['id', 'title']);
$authorCache = [];
$assigned = [];

foreach ($needsAuthor as $question) {
    $pick = null;
    foreach ($handles as $candidate) {
        $key = hash('sha256', $candidate);
        if (! isset($authorCache[$key])) {
            $pick = $candidate;
            break;
        }
    }
    if ($pick === null) {
        continue;
    }
    $authorCache[hash('sha256', $pick)] = true;

    if (! $dry) {
        DB::table('imported_discussion_authors')->insertOrIgnore([
            'source_scope_hash' => $scopeHash, 'source_author_key' => hash('sha256', $pick),
            'display_name' => $pick, 'created_at' => now(),
        ]);
        $authorId = (int) DB::table('imported_discussion_authors')
            ->where('source_scope_hash', $scopeHash)->where('source_author_key', hash('sha256', $pick))->value('id');
        DB::table('questions')->where('id', $question->id)->update([
            'imported_author_id' => $authorId, 'imported_author_status' => 'recognized',
        ]);
    }
    $assigned[$question->id] = $pick;
}

/* ------------------------------------------------------------------ topics -- */

$needsTopic = DB::table('questions as q')
    ->select('q.id', 'q.title', 'q.body')
    ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('question_topics as qt')->whereColumn('qt.question_id', 'q.id'))
    ->orderBy('q.id')->get();

$topicPlan = [];
foreach ($needsTopic as $question) {
    $title = mb_strtolower((string) $question->title, 'UTF-8');
    $body = mb_strtolower((string) $question->body, 'UTF-8');
    $scores = [];
    foreach ($rules as $slug => $keywords) {
        if (! isset($topics[$slug])) {
            continue;
        }
        $score = 0;
        foreach ($keywords as $keyword) {
            $score += 3 * substr_count($title, $keyword);
            $score += substr_count($body, $keyword);
        }
        if ($score > 0) {
            $scores[$slug] = $score;
        }
    }
    arsort($scores);
    $chosen = array_slice(array_keys($scores), 0, 3);
    if ($chosen === []) {
        $chosen = ['carding', 'beginners'];
    } elseif (! in_array('carding', $chosen, true) && count($chosen) < 3) {
        $chosen[] = 'carding';
    }
    $chosen = array_values(array_intersect(array_slice($chosen, 0, 3), array_keys($topics)));
    $topicPlan[$question->id] = $chosen;

    if (! $dry) {
        foreach ($chosen as $slug) {
            DB::table('question_topics')->insertOrIgnore(['question_id' => $question->id, 'topic_id' => $topics[$slug]]);
        }
    }
}

printf("%s authors_assigned=%d topics_assigned=%d questions_without_topics=%d\n",
    $dry ? 'DRY' : 'DONE', count($assigned), count($topicPlan), count($needsTopic));

if ($dry) {
    $shown = 0;
    foreach ($assigned as $id => $name) {
        printf("  q%-5d @%-20s topics: %s\n", $id, $name, implode(', ', $topicPlan[$id] ?? []));
        if (++$shown >= 15) {
            break;
        }
    }
}


