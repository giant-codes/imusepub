<?php

declare(strict_types=1);

/**
 * Build tools/data/hova-specs.txt from the scraped tools/data/_hova-posts.json.
 *
 * One row per Hova Techs post: slug|title|question|topics|product|X,Y|mode|date
 * The date is the post's own published date, carried through to the unit file verbatim.
 *
 * Usage: php tools/build-hova-specs.php
 */

$root = dirname(__DIR__);
$raw = (string) file_get_contents($root.'/tools/data/_hova-posts.json');
$raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw;
$json = json_decode($raw, true) ?: [];
if ($json === []) {
    fwrite(STDERR, "No posts parsed from _hova-posts.json\n");
    exit(2);
}

$isCard = static fn (string $t): bool => (bool) preg_match('/\b(carding|cardable|bins?|non[- ]?vbv|cvv|3ds|3-d|cashout|card)\b/i', $t);
$isLinux = static fn (string $t): bool => (bool) preg_match('/\b(linux|systemd|kernel|raid|oom|runc|containerd|ssh|bash|iptables|tcp|nic|sysctl|boot|ansible|nginx|mysql|postgres)\b/i', $t);
$isWin = static fn (string $t): bool => (bool) preg_match('/\b(windows|powershell|wsus|driver|active directory|group policy)\b/i', $t);
$isPriv = static fn (string $t): bool => (bool) preg_match('/\b(privacy|tracking|fingerprint|browser|dns|vpn|opsec|proxy|cookie|tor)\b/i', $t);
$isDark = static fn (string $t): bool => (bool) preg_match('/\b(dark web|onion|market|telegram)\b/i', $t);
$isFraud = static fn (string $t): bool => (bool) preg_match('/\b(fraud|scam|phishing|chargeback|identity)\b/i', $t);

$rows = [];
$seenSlug = [];
foreach ($json as $post) {
    $url = (string) ($post['url'] ?? '');
    $title = trim((string) ($post['title'] ?? ''));
    $desc = trim((string) ($post['desc'] ?? ''));
    $date = substr((string) ($post['pub'] ?? ''), 0, 10);
    if ($title === '' || $url === '' || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        continue;
    }
    $title = trim(preg_replace('/\s*[-–|]\s*Hova Techs\s*$/i', '', $title) ?? $title);
    $slug = trim(parse_url($url, PHP_URL_PATH) ?: '', '/');
    $slug = preg_replace('/[^a-z0-9-]/', '-', strtolower($slug)) ?: 'hova';
    $slug = trim(preg_replace('/-+/', '-', $slug) ?? $slug, '-');
    if ($slug === '' || isset($seenSlug[$slug])) {
        continue;
    }
    $seenSlug[$slug] = true;

    $hay = $title.' '.$slug;
    if ($isCard($hay) || $isFraud($hay)) {
        $topics = 'carding,fraud';
        $mode = 'g';
        $product = 'a card';
    } elseif ($isDark($hay)) {
        $topics = 'dark-web,markets';
        $mode = 'g';
        $product = 'a wallet';
    } elseif ($isLinux($hay)) {
        $topics = 'linux,cybersecurity';
        $mode = 'h';
        $product = 'a linux host';
    } elseif ($isWin($hay)) {
        $topics = 'windows,cybersecurity';
        $mode = 'h';
        $product = 'a windows host';
    } elseif ($isPriv($hay)) {
        $topics = 'privacy,opsec';
        $mode = 'h';
        $product = 'a privacy setup';
    } else {
        $topics = 'cybersecurity,guides';
        $mode = 'h';
        $product = 'a setup';
    }

    // Two salient slug words for the {X}/{Y} slots.
    $stop = ['the', 'and', 'for', 'with', 'your', 'from', 'how', 'why', 'are', 'you', 'what', 'that', 'not', 'its', 'into', 'guide', '2026', 'on', 'in', 'of', 'to', 'a'];
    $words = array_values(array_filter(explode('-', $slug), fn ($w): bool => strlen($w) > 3 && ! in_array($w, $stop, true)));
    $x = $words[0] ?? 'basics';
    $y = $words[1] ?? ($words[0] ?? 'setup');

    $question = $desc !== '' ? $desc : $title;
    $question = trim(preg_replace('/\s+/', ' ', $question) ?? $question);
    $question = mb_substr($question, 0, 240);

    $rows[] = implode('|', [$slug, $title, $question, $topics, $product, $x.','.$y, $mode, $date]);
}

$header = "# Hova Techs -> discussions. slug|title|question|topics|product|X,Y|mode|date\n"
    ."# One row per post; date is the post's own published date.\n";
file_put_contents($root.'/tools/data/hova-specs.txt', $header.implode("\n", $rows)."\n");
printf("rows=%d dates=%d\n", count($rows), count(array_unique(array_map(fn ($r): string => explode('|', $r)[7], $rows))));
