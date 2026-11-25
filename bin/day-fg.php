<?php

/**
 * Day-scoped F/G runner. Resolves a day's published items by published_at, runs F
 * (structural reconciliation per item) and G (realism:verify --batch), then emits ONE
 * verdict line suitable for appending to a log.
 *
 *   php artisan tinker bin/day-fg.php 2026-11-24
 *
 * The date comes from FG_DAY when set (reliable under cron) and falls back to argv, then to
 * yesterday — `$argv` is not dependable through `artisan tinker <file> <arg>`.
 */
$date = getenv('FG_DAY') ?: ($argv[1] ?? now()->subDay()->toDateString());
$from = $date.' 00:00:00';
$to = date('Y-m-d H:i:s', strtotime($from.' +1 day'));

$ids = DB::table('questions')->where('published_at', '>=', $from)->where('published_at', '<', $to)
    ->orderBy('id')->pluck('id')->map(fn ($i) => (int) $i)->all();

if ($ids === []) {
    echo 'FG '.$date.' items=0 F=pass G=pass verdict=PASS (empty day)'.PHP_EOL;

    return;
}

$fail = [];

// Payload map, so F is anchored to the payload the item was published from rather than to raw
// counts — local lacks live's post-dump rows, so a count comparison across sides would report
// phantom differences.
$payloads = [];
if (\Illuminate\Support\Facades\Schema::hasTable('scheduled_discussions')) {
    foreach (DB::table('scheduled_discussions')->whereIn('published_question_id', $ids)->get(['published_question_id', 'payload']) as $row) {
        $p = json_decode((string) $row->payload, true);
        if (is_array($p)) {
            $payloads[(int) $row->published_question_id] = $p;
        }
    }
}

foreach ($ids as $qid) {
    $q = DB::table('questions')->where('id', $qid)->first(['slug', 'created_at', 'published_at', 'updated_at']);
    if ($q === null) {
        $fail[] = "#{$qid} missing";

        continue;
    }

    if ((string) $q->published_at !== (string) $q->created_at) {
        $fail[] = "#{$qid} published_at!=created_at";
    }
    if ($q->updated_at !== null && strtotime((string) $q->updated_at) < strtotime((string) $q->published_at)) {
        $fail[] = "#{$qid} updated<published";
    }

    $payload = $payloads[$qid] ?? null;
    if ($payload !== null) {
        if (isset($payload['slug']) && (string) $payload['slug'] !== (string) $q->slug) {
            $fail[] = "#{$qid} slug!=payload";
        }
        if (is_array($payload['answers'] ?? null)) {
            $got = DB::table('answers')->where('question_id', $qid)->count();
            if ($got !== count($payload['answers'])) {
                $fail[] = "#{$qid} answer count {$got}!=payload";
            }
        }
    }

    $aids = DB::table('answers')->where('question_id', $qid)->pluck('id')->all();
    $stamps = array_filter([(string) $q->published_at]);
    foreach (DB::table('answers')->where('question_id', $qid)->pluck('created_at') as $t) {
        $stamps[] = (string) $t;
    }
    if ($aids !== []) {
        foreach (DB::table('answer_comments')->whereIn('answer_id', $aids)->pluck('created_at') as $t) {
            $stamps[] = (string) $t;
        }
    }
    if (count($stamps) !== count(array_unique($stamps))) {
        $fail[] = "#{$qid} duplicate child timestamp";
    }

    if (DB::table('question_likes')->where('question_id', $qid)->count() !== \App\Support\LikeCount::question($qid)) {
        $fail[] = "#{$qid} question like parity";
    }
}

// G: the batch verifier, contract rules only. --prod is mandatory here: under cron there is no
// PHPUNIT_COMPOSER_INSTALL and the env is production, so a guarded command would block and the
// failure would look identical to a real one. Regenerate sitemaps before this when a publish
// has just happened. (Local's hook is a no-op until drip content exists.)
Artisan::call('realism:verify', ['--batch' => implode(',', $ids), '--prod' => true, '--sample-http' => 12]);
$gOut = Artisan::output();
$gPass = str_contains($gOut, 'Verify passed');
$shape = '';
if (preg_match('/shape=\S+[^\r\n]*/', $gOut, $m)) {
    $shape = trim($m[0]);
}

$verdict = ($fail === [] && $gPass) ? 'PASS' : 'FAIL';
echo 'FG '.$date.' items='.count($ids).' F='.($fail === [] ? 'pass' : 'fail:'.implode('; ', array_slice($fail, 0, 5)))
    .' G='.($gPass ? 'pass' : 'fail').($shape !== '' ? ' '.$shape : '').' verdict='.$verdict.PHP_EOL;
