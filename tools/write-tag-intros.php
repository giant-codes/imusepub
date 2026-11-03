<?php
/**
 * Editorial intros for the busiest tags.
 *
 * `topic_admin_metadata.description` renders above the tag listing; `meta_description` is the
 * same thought trimmed for the SERP. Both are hand-drafted and safe to overwrite by hand — this
 * tool only touches the slugs listed below.
 *
 * Also writes docs/seo-audit/tag-intros.md so the copy can be reviewed without the database.
 *
 * Usage: php tools/write-tag-intros.php [--apply]
 */

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

$apply = in_array('--apply', $argv, true);

/** slug => [visible intro (2-3 sentences), meta description] */
$intros = [];

$intros += [
    'method' => [
        'This is the working end of the site: step-by-step methods people actually run, from the first attempt to the money leaving the other side. Threads here tend to open with a route and then argue about where it breaks. If you are new, start with the highest-engagement threads above rather than the newest.',
        'Step-by-step carding and cashout methods, plus the arguments about where each one really breaks.',
    ],
    'crypto' => [
        'Coins appear here in two roles: the rail you move value through, and the thing worth discussing for its own sake. Threads cover on-ramps and off-ramps, wallet hygiene and key recovery, chain analysis, and what happens when an exchange dies. The recurring conclusion is that the chain is rarely the weak point; the account is.',
        'Crypto on-ramps, off-ramps, wallet hygiene and chain analysis, and why the account is the weak point.',
    ],
    'glossary' => [
        'Definitions live here, one term per thread, written to be read once and referred back to. Where a term is genuinely contested the thread says so rather than picking a side. Use this tag when the rest of the site is using a word you have not met.',
        'Plain definitions of the jargon used across the site, one term per thread, including contested ones.',
    ],
    'carding' => [
        'Everything about using a card that is not yours: BIN selection, checking, AVS and 3DS behaviour, and the long tail of what actually authorises. Per-country and per-bank behaviour is treated as separate subjects rather than one. Read the checking threads before the method threads if you are starting out.',
        'Carding fundamentals: BIN behaviour, checking, AVS and 3DS, and what actually authorises.',
    ],
    'banks' => [
        'Bank-side subjects: logins and the device checks behind them, transfers and limits, neobanks against high-street, and how different countries handle identity at the door. Threads here are usually about why one specific portal behaves the way it does. Region matters far more than the headline rules.',
        'Bank logins, transfers, limits and portal behaviour, by region and by bank type.',
    ],
    'ops' => [
        'The running of things: what to do first, in what order, and how to keep it repeatable across attempts. Covers timing, sizing, seasonality and the checklists people actually keep. Less glamorous than the method threads and usually more decisive.',
        'Operating discipline for carding runs: ordering, sizing, timing, checklists and seasonality.',
    ],
    'opsec' => [
        'Staying unlinked: browsers and profiles, socks and their quality, device hygiene, metadata, and the lifecycle of an identity from creation to retirement. The theme running through all of it is consistency — most leaks come from changing one thing and not the others.',
        'OPSEC for carding: profiles, socks, device hygiene, metadata and identity lifecycle.',
    ],
];

$intros += [
    'definitions' => [
        'Longer-form definitions and explainers, for the times a one-line glossary entry is not enough. These are the threads to read when you want the mechanism rather than the label. Deliberately overlaps with the glossary tag.',
        'Long-form explainers of the mechanisms, for when a one-line glossary entry is not enough.',
    ],
    'cards' => [
        'Card products rather than card use: BIN taxonomy, prepaid against debit and credit behaviour, business and co-branded ranges, virtual cards, and issuer appetite. The point is understanding why two cards from the same country behave nothing alike.',
        'Card products and BIN taxonomy: prepaid, debit, credit, business and virtual ranges.',
    ],
    'cardex' => [
        'Threads about a single shop and its catalogue, from individual listings through whole categories to the policy pages. Prices are quoted as listed and they move, so treat any figure here as a date stamp. The neighbouring tag for other stockists is sites.',
        'cardexmarket.shop catalogue threads: listings, categories, prices and shop policy.',
    ],
    'money' => [
        'Moving value after the fact: rails, currencies, conversion, fees, and the timing that decides whether a transfer lands when you need it. Threads often compare two routes and conclude that the cheaper one costs more somewhere else.',
        'Rails, currencies, fees and timing for moving value, and why the cheap route is rarely cheap.',
    ],
    'tools' => [
        'The software and hardware the work leans on: checkers, writers, shells, panels, automation and the tooling around them. Recommendations come with the standing caveat that a tool is only as good as its operator. Where something is bought rather than built, the thread usually names where.',
        'Tools of the trade: checkers, writers, shells, panels and automation, with the operator caveat.',
    ],
    'cashout' => [
        'The last mile: turning authorisations into money you can hold. Covers linkables, off-ramps, fees, holds, and the many ways an otherwise clean run fails at the final step. Expect disagreement, because this step depends most on where you are.',
        'Cashout end to end: linkables, off-ramps, fees, holds and the many ways the last mile fails.',
    ],
    'core' => [
        'Foundational material that the rest of the site quietly assumes. If a thread elsewhere lost you in its first paragraph, the answer is probably in here. Deliberately slow-paced, and jargon-free wherever jargon can be avoided.',
        'Foundational carding material the rest of the site assumes, written without unnecessary jargon.',
    ],
];

// __BATCH_2__
$intros += [
    'hardware' => [
        'The physical side of the work: readers and writers, skimmers, terminals, chips and cloning, plus the bench equipment that makes hardware debugging possible. Threads here are usually diagnostic — a symptom, and the short list of causes worth ruling out first.',
        'Hardware for carding: readers, writers, skimmers, terminals, chips and bench diagnostics.',
    ],
    'security' => [
        'A defensive reading of the same subject: how merchant fraud engines score you, what an issuer actually sees, and why a decline really happened. Written mostly by people who have sat on the other side of the transaction. The best tag here if you want reasons rather than recipes.',
        'The defensive side: fraud scoring, issuer views, and the real reason a transaction declined.',
    ],
    'dark-web' => [
        'The layer itself rather than the trade done on it: transport, hidden services, marketplace mechanics, and the archaeology of markets that died. Also covers what running anything with .onion in front of it is actually like.',
        'The dark web itself: transport, hidden services, marketplace mechanics and market archaeology.',
    ],
    'markets' => [
        'Venues and the shape of the market: where things are bought and sold, how grading and reputation work, and what changes when a large venue closes. Threads here age faster than most, so read the dates.',
        'Where things trade, how grading and reputation work, and what changes when a venue closes.',
    ],
    'payments' => [
        'Payment rails and processors as a subject in their own right: gateways, orchestrators, 3DS vendors, tokenisation and acquirer behaviour. The overlap with the security tag is deliberate — this is the plumbing, that is the scoring.',
        'Payment plumbing: gateways, orchestrators, 3DS vendors, tokenisation and acquirer behaviour.',
    ],
    'sites' => [
        'Retailers and the sites worth trying: checkout stacks, what each one checks, and where the cart platform makes a difference. Threads are usually comparative and go stale quickly. Site-specific notes live here; the shop catalogue tag is cardex.',
        'Retailers and their checkout stacks, compared, with notes on what each one checks.',
    ],
];

$markdown = "# Tag intros (hand-drafted, safe to edit)\n\n"
    ."Rendered above the tag listing for tags with 5+ threads. Edit the copy here and in the tool,\n"
    ."then re-run `php tools/write-tag-intros.php --apply`.\n\n";

$written = 0;
foreach ($intros as $slug => [$intro, $meta]) {
    $topic = DB::table('topics')->where('slug', $slug)->first(['id', 'slug', 'name']);
    if (! $topic) {
        echo 'MISSING tag: '.$slug.PHP_EOL;
        continue;
    }

    $count = (int) DB::table('question_topics as qt')->join('questions as q', 'q.id', '=', 'qt.question_id')
        ->where('qt.topic_id', $topic->id)->whereNull('q.hidden_at')->whereNotNull('q.published_at')->count();

    echo str_pad($slug, 14).'threads='.str_pad((string) $count, 6).'intro='.str_pad((string) strlen($intro), 4).'meta='.strlen($meta).' chars'.PHP_EOL;

    if ($apply) {
        $exists = DB::table('topic_admin_metadata')->where('topic_id', $topic->id)->exists();
        if ($exists) {
            DB::table('topic_admin_metadata')->where('topic_id', $topic->id)
                ->update(['description' => $intro, 'meta_description' => $meta, 'updated_at' => now()]);
        } else {
            DB::table('topic_admin_metadata')->insert(['topic_id' => $topic->id, 'description' => $intro, 'meta_description' => $meta, 'updated_at' => now()]);
        }
        $written++;
    }

    $markdown .= '## '.$slug.' — '.$count.' threads'."\n\n".$intro."\n\n> ".$meta."\n\n";
}

file_put_contents(__DIR__.'/../docs/seo-audit/tag-intros.md', $markdown);
echo PHP_EOL.'doc written: docs/seo-audit/tag-intros.md'.PHP_EOL;
echo ($apply ? 'APPLIED to '.$written.' tags' : 'DRY RUN').PHP_EOL;
