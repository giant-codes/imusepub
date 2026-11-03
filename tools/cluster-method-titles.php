<?php

/**
 * Proposes subforum clusters for the `method` hub by keyword, first match wins.
 * Read-only: creates no topics and moves no threads.
 */

use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->instance('request', Illuminate\Http\Request::create('http://localhost/darkquora/', 'GET'));
$app->make(Illuminate\Contracts\Http\Kernel::class)->bootstrap();

$topicId = DB::table('topics')->where('slug', 'method')->value('id');
$rows = DB::table('questions as q')
    ->join('question_topics as qt', 'qt.question_id', '=', 'q.id')
    ->where('qt.topic_id', $topicId)->whereNull('q.hidden_at')
    ->orderBy('q.id')->pluck('q.title', 'q.id')->all();

// First match wins, so order is the priority.
$clusters = [
    'Hardware & skimming' => ['skimmer', 'skimmers', 'skimming', 'emv', 'terminals?', 'readers?', 'gear', 'atm', 'contactless'],
    'Cards & BINs' => ['bins?', 'non vbv', 'vbv', 'avs', 'cvv', '3d secure', 'cards?', 'ranges?', 'credit', 'debit', 'prepaid', 'gift cards?'],
    'Bank logs & accounts' => ['logs?', 'banks?', 'accounts?', 'statements?', 'kyc', 'identity', 'age', 'onboard'],
    'Checkouts & merchants' => ['checkouts?', 'merchants?', 'stores?', 'retail', 'grocer', 'subscriptions?', 'fashion', 'verticals?', 'sites?', 'marketplaces?',
        'moon ?pay', 'walmart', 'amazon', 'ebay', 'paypal', 'coinbase', 'binance', 'kraken', 'nike', 'apple', 'best ?buy', 'target', 'uber',
        'doordash', 'netflix', 'spotify', 'steam', 'argos', 'tesco', 'noon', 'lazada', 'shopee', 'jumia', 'takealot', 'rakuten', 'otto',
        'zalando', 'asos', 'shein', 'temu', 'wix', 'shopify', 'woocommerce', 'magento'],
    'Cashout, drops & resale' => ['pickup', 'drops?', 'couriers?', 'delivery', 'address', 'collection', 'resale', 'returns?', 'cash', 'cashout', 'folders?'],
    'Shops & sourcing' => ['shops?', 'vendors?', 'sourcing', 'stock', 'prices?', 'listings?', 'batch', 'scale', 'quality', 'reputation', 'trust', 'partners?', 'suppliers?', 'bulk'],
    'Money movement & rails' => ['rails?', 'money', 'currenc', 'wallets?', 'crypto', 'stablecoin', 'exchanges?', 'transfers?', 'fees?'],
    'Disputes, refunds & risk' => ['risks?', 'disputes?', 'refunds?', 'claims?', 'chargebacks?', 'legal', 'tax', 'scams?', 'fraud', 'terms', 'abuse'],
    'Records, audits & routines' => ['records?', 'sheets?', 'audits?', 'notes?', 'tracking', 'track', 'post mortem', 'evidence', 'documents?', 'archives?', 'checklists?', 'margin',
        'timing', 'windows?', 'seasons?', 'days?', 'months?', 'monthly', 'dates?', 'plans?', 'planning', 'schedule', 'daily', 'weekly', 'rhythm', 'routines?', 'habits?'],
    'Regions & geography' => ['regions?', 'countries', 'country', 'local', 'border', 'crossborder', 'banking'],
    'People, comms & career' => ['comms?', 'careers?', 'emails?', 'phones?', 'support', 'mentors?', 'mentorship', 'beginners?', 'people', 'community', 'forums?', 'telegram', 'teach', 'feedback'],
    'Engineering & security practice' => ['pentests?', 'red ?team', 'blue ?team', 'purple ?team', 'threat ?model', 'stride', 'cvss', 'att&ck', 'incidents?', 'patch', 'patching',
        'backups?', 'fuzzers?', 'symbolic', 'exploits?', 'chain of custody', 'gpg', 'least privilege', 'pam', 'vulnerabilit', 'disclosure', 'cve',
        'ctf', 'honeytokens?', 'deception', 'threat intel', 'insiders?', 'social engineering', 'physical', 'machine learning', 'fuzzing', 'verify',
        'monorepo', 'repos?', 'code review', 'semver', 'apis?', 'openapi', 'graphql', 'grpc', 'queues?', 'cron', 'documentation',
        'runbooks?', 'saml', 'oidc', 'sessions?', 'tokens?', 'logout', 'specs?', 'knowledge base', 'portfolios?', 'versioning', 'versioned', 'codes?'],
];

$counts = array_fill_keys(array_keys($clusters), 0);
$assigned = [];
$unassigned = [];
$buckets = array_fill_keys(array_keys($clusters), []);

foreach ($rows as $id => $title) {
    $hay = mb_strtolower((string) $title);
    $hit = null;
    foreach ($clusters as $name => $words) {
        foreach ($words as $w) {
            if (preg_match('/(?<![\w-])'.$w.'(?![\w-])/i', $hay) === 1) {
                $hit = $name;
                break 2;
            }
        }
    }
    if ($hit === null) {
        $unassigned[$id] = $title;
    } else {
        $counts[$hit]++;
        $assigned[$id] = $hit;
        $buckets[$hit][] = $title;
    }
}

$total = count($rows);
echo "threads in `method` : $total\n";
echo 'assigned            : '.count($assigned).' ('.round(count($assigned) / $total * 100, 1)."%)\n";
echo 'unassigned          : '.count($unassigned).' ('.round(count($unassigned) / $total * 100, 1)."%)\n\n";

// what vocabulary dominates the unassigned set?
$stop = ['the', 'a', 'an', 'is', 'are', 'do', 'does', 'how', 'what', 'why', 'when', 'which', 'you', 'your',
    'to', 'of', 'in', 'on', 'at', 'by', 'for', 'and', 'or', 'it', 'that', 'this', 'with', 'if', 'from',
    'should', 'can', 'be', 'not', 'no', 'still', 'actually', 'really', 'much', 'does'];
$uTerms = [];
foreach ($unassigned as $t) {
    $clean = mb_strtolower((string) preg_replace('/[^a-z0-9\s\-\']+/i', ' ', $t));
    foreach (array_filter(preg_split('/\s+/', trim($clean)) ?: [], fn ($w) => $w !== '' && mb_strlen($w) > 3 && ! in_array($w, $stop, true)) as $w) {
        $uTerms[$w] = ($uTerms[$w] ?? 0) + 1;
    }
}
arsort($uTerms);
echo "top 120 terms inside the unassigned set:\n";
$i = 0;
foreach ($uTerms as $t => $c) { if (++$i > 120) { break; } printf("  %4d  %s\n", $c, $t); }
$uOut = __DIR__.'/../docs/seo-audit/_method-unassigned.txt';
$fh = fopen($uOut, 'w');
fwrite($fh, "unassigned term frequency\n");
foreach ($uTerms as $t => $c) { fwrite($fh, sprintf("%5d  %s\n", $c, $t)); }
fwrite($fh, "\nunassigned titles\n");
foreach ($unassigned as $id => $t) { fwrite($fh, sprintf("%6d  %s\n", $id, $t)); }
fclose($fh);

arsort($counts);
foreach ($counts as $name => $c) {
    printf("  %-28s %5d\n", $name, $c);
}

$out = __DIR__.'/../docs/seo-audit/_method-clusters.txt';
$fh = fopen($out, 'w');
fwrite($fh, "cluster counts\n");
foreach ($counts as $name => $c) { fwrite($fh, sprintf("%-28s %5d\n", $name, $c)); }
fwrite($fh, "\nunassigned titles (first 120)\n");
$i = 0;
foreach ($unassigned as $id => $t) { if (++$i > 120) { break; } fwrite($fh, sprintf("%6d  %s\n", $id, $t)); }
fwrite($fh, "\nsamples per cluster (first 8)\n");
foreach ($buckets as $name => $titles) {
    fwrite($fh, "\n## $name\n");
    foreach (array_slice($titles, 0, 8) as $t) { fwrite($fh, "   $t\n"); }
}
fclose($fh);
echo "\n-> docs/seo-audit/_method-clusters.txt\n";
