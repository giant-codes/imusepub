<?php

declare(strict_types=1);

/**
 * Creates (or refreshes) the bank-cluster hub topics and their two-sentence intro copy.
 *
 * The intro is topic_admin_metadata.description, which the topic hub renders as a paragraph
 * under the H1; meta_description is set separately so an intro containing a link never leaks a
 * tag into the meta description. Idempotent.
 *
 * Usage: C:/xampp/php/php.exe tools/setup-bank-topics.php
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

$hubs = [
    'bank-drops' => [
        'name' => 'Bank Drops',
        'description' => 'A bank drop is a receiving account you control, not an address. These threads cover survival, splits, freezing and the moment to burn one.',
        'meta_description' => 'Bank drops explained: what a drop account is, how one survives, how splits work and when to burn it. Public operator discussions.',
    ],
    'bank-takeover' => [
        'name' => 'Bank Takeover',
        'description' => 'A takeover is a different animal to buying a log, because you are holding a live session and someone else\'s phone. These threads cover device binding, OTP routes and how takeovers get reversed.',
        'meta_description' => 'Bank account takeover explained: device binding, OTP interception, SIM swaps and how takeovers get reversed. Public operator discussions.',
    ],
    'business-banking' => [
        'name' => 'Business Banking',
        'description' => 'A business account needs entity paperwork long before it needs a bank, and it freezes faster for it. These threads cover sole prop versus LLC, EINs, registered agents and merchant risk.',
        'meta_description' => 'Business banking for operators: sole prop versus LLC, EINs, registered agents, merchant accounts and why business accounts freeze faster.',
    ],
    'statements' => [
        'name' => 'Statements',
        'description' => 'A statement PDF is checked for its shape as much as its numbers. These threads cover proof of address, proof of funds and how strictly names and dates are matched.',
        'meta_description' => 'Bank statements as paperwork: what a statement PDF must show, proof of address and funds, and how strictly names and dates get matched.',
    ],
];

foreach ($hubs as $slug => $hub) {
    DB::table('topics')->insertOrIgnore(['name' => $hub['name'], 'slug' => $slug]);
    $topicId = (int) DB::table('topics')->where('slug', $slug)->value('id');
    $existing = DB::table('topic_admin_metadata')->where('topic_id', $topicId)->exists();
    $row = ['description' => $hub['description'], 'meta_description' => $hub['meta_description'], 'updated_at' => now()];
    if ($existing) {
        DB::table('topic_admin_metadata')->where('topic_id', $topicId)->update($row);
    } else {
        DB::table('topic_admin_metadata')->insert($row + ['topic_id' => $topicId, 'featured' => 0, 'hidden' => 0]);
    }
    printf("hub ready: /topics/%s (#%d)\n", $slug, $topicId);
}

// The parcel-drops hub gets two extra sentences and one link, at the top, into bank-drops.
$dropsId = (int) DB::table('topics')->where('slug', 'drops')->value('id');
if ($dropsId > 0) {
    $block = 'Parcel drops receive post and bank drops receive money, and the two fail in completely different ways. If your question is about money rather than boxes, <a href="https://darkquora.com/topics/bank-drops">start with the bank drops hub</a>.';
    $meta = 'Parcel drops receive post and bank drops receive money. Which one you actually need changes the timing, the risk and the paperwork.';
    if (DB::table('topic_admin_metadata')->where('topic_id', $dropsId)->exists()) {
        DB::table('topic_admin_metadata')->where('topic_id', $dropsId)->update(['description' => $block, 'meta_description' => $meta, 'updated_at' => now()]);
    } else {
        DB::table('topic_admin_metadata')->insert(['topic_id' => $dropsId, 'description' => $block, 'meta_description' => $meta, 'featured' => 0, 'hidden' => 0, 'updated_at' => now()]);
    }
    echo "drops hub intro + bank-drops link block written\n";
}
