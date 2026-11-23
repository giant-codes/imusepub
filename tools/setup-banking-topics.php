<?php

declare(strict_types=1);

/**
 * Creates (or refreshes) the banking-layer hub topics and their two-sentence intro copy, and
 * writes the cross-link block that points the crypto wallets hub at the banking one.
 *
 * The intro is topic_admin_metadata.description, which the topic hub renders as a paragraph
 * under the H1; meta_description is set separately so an intro containing a link never leaks a
 * tag into the meta description. Idempotent.
 *
 * Usage: C:/xampp/php/php.exe tools/setup-banking-topics.php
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

// Four new hubs for the banking layer.
$new = [
    'banking-wallets' => [
        'name' => 'Banking Wallets',
        'description' => 'A wallet account is where a card turns into a balance, and where a bank relationship gets tested without one. These threads cover holds, verification, freezes, limits and the difference between a wallet and a rail.',
        'meta_description' => 'How wallet accounts and PayPal actually behave: holds, verification, freezes, limits and the difference between a wallet balance and a bank rail.',
    ],
    'two-factor-mfa' => [
        'name' => 'Two-Factor MFA',
        'description' => 'A second factor is only as strong as the channel it arrives on, and SMS is the weakest one a bank offers. These threads cover SIM swaps, port-out locks, authenticator apps, hardware keys and passkeys.',
        'meta_description' => 'Second factors at banks explained: why SMS is the weakest, how SIM swaps and port outs work, and whether apps, keys and passkeys actually help.',
    ],
    'issuer-policy' => [
        'name' => 'Issuer Policy',
        'description' => '3DS posture is set per issuer and per range, it changes without notice, and a BIN list is only ever a snapshot. These threads cover non-VBV ranges, why issuer policy beats a list, and how fast the ground moves.',
        'meta_description' => 'Issuer 3DS policy explained: non-VBV ranges, credit unions versus national banks, and why issuer posture beats a BIN list that ages by the quarter.',
    ],
    'off-ramps' => [
        'name' => 'Off-Ramps',
        'description' => 'A crypto off-ramp is where a chain position becomes a bank balance, and the KYC tier sets the ceiling long before the rate does. These threads cover bank legs, chain hops and what a hop actually breaks.',
        'meta_description' => 'Crypto off-ramps explained: which rails still take a bank transfer, how KYC tier caps a cashout, and what a chain hop really breaks in a trail.',
    ],
];

// Six existing hubs the new articles extend; intros added where the hub had none.
$extend = [
    'statements' => [
        'name' => 'Statements',
        'description' => 'A statement PDF is checked for its shape as much as its numbers, and its metadata leaks as much as its balance. These threads cover proof of address, proof of funds and what a producer string gives away.',
        'meta_description' => 'Bank statements as paperwork and as leaks: what a statement PDF must show, and what its metadata, fonts and layout give away.',
    ],
    'kyc' => [
        'name' => 'kyc',
        'description' => 'KYC is a stack of checks, and the liveness step is the one being attacked directly now. These threads cover document flows, injection attacks and where verification actually fails.',
        'meta_description' => 'KYC checks explained: how liveness and document verification differ, where injection attacks land, and why the failure is usually the format.',
    ],
    'scams' => [
        'name' => 'scams',
        'description' => 'Most scams fail at the payout rather than the pitch, and the payout runs through a bank account and an off-ramp. These threads cover the money side of a scam chain and how to tell a real withdrawal from a staged one.',
        'meta_description' => 'The money side of scams: why payouts route through bank accounts and off-ramps, and how to tell a genuine withdrawal from a staged one.',
    ],
    'business' => [
        'name' => 'Business',
        'description' => 'A trading name is not an entity and a registered agent is not an owner, and the gap between them is where shells hide. These threads cover registries, aged shells and how to check whether a company exists.',
        'meta_description' => 'Checking whether a company exists: trading name versus registered entity, what a registered agent tells you, and which registries are public.',
    ],
    'fingerprint' => [
        'name' => 'fingerprint',
        'description' => 'A bank fingerprints more than the browser, from the TLS handshake to device and network tells. These threads cover what a portal reads about the machine you log in from.',
        'meta_description' => 'What a bank portal fingerprints: TLS handshakes, device tells, datacentre and mobile IPs, and how one login looks different from another.',
    ],
    'osint' => [
        'name' => 'osint',
        'description' => 'Open sources on a person are stale, inconsistent and often uncorrectable, which is exactly what a bank has to trust. These threads cover data brokers, people-search opt-outs and wallet OSINT.',
        'meta_description' => 'Data brokers and people search explained: what records they hold, how fast removals re-index, and why a bank trusts a record you cannot correct.',
    ],
];

foreach ([$new, $extend] as $set) {
    foreach ($set as $slug => $hub) {
        DB::table('topics')->insertOrIgnore(['name' => $hub['name'], 'slug' => $slug]);
        $topicId = (int) DB::table('topics')->where('slug', $slug)->value('id');
        $row = ['description' => $hub['description'], 'meta_description' => $hub['meta_description'], 'updated_at' => now()];
        if (DB::table('topic_admin_metadata')->where('topic_id', $topicId)->exists()) {
            DB::table('topic_admin_metadata')->where('topic_id', $topicId)->update($row);
        } else {
            DB::table('topic_admin_metadata')->insert($row + ['topic_id' => $topicId, 'featured' => 0, 'hidden' => 0]);
        }
        printf("hub ready: /topics/%s (#%d)\n", $slug, $topicId);
    }
}

// The crypto wallets hub is crypto-only, so it gets a block pointing at the banking one.
$walletsId = (int) DB::table('topics')->where('slug', 'wallets')->value('id');
if ($walletsId > 0) {
    $block = 'Crypto wallets hold keys and banking wallets hold balances, and the two share nothing except the word. If your question is about a card, a balance or a hold rather than a seed, <a href="https://darkquora.com/topics/banking-wallets">start with the banking wallets hub</a>.';
    $meta = 'Crypto wallets hold keys, banking wallets hold balances. Which hub you want depends on whether the question is about a seed or a card.';
    if (DB::table('topic_admin_metadata')->where('topic_id', $walletsId)->exists()) {
        DB::table('topic_admin_metadata')->where('topic_id', $walletsId)->update(['description' => $block, 'meta_description' => $meta, 'updated_at' => now()]);
    } else {
        DB::table('topic_admin_metadata')->insert(['topic_id' => $walletsId, 'description' => $block, 'meta_description' => $meta, 'featured' => 0, 'hidden' => 0, 'updated_at' => now()]);
    }
    echo "wallets hub cross-link to banking-wallets written\n";
}


