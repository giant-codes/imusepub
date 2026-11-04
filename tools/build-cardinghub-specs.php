<?php

declare(strict_types=1);

/**
 * Turns the cardingsecrets.is WordPress export (tools/_cs_posts/*.json) into an authorable
 * spec file at tools/data/cardingsecrets-specs.txt.
 *
 * Each source post becomes one discussion. The post title is reframed into a natural,
 * human-sounding question that keeps the original keywords, and the post date is carried
 * through so the discussion is timestamped with the real publish date.
 *
 * Row format: slug|title|question|topics|product|subject|X,Y|mode|YYYY-MM-DD
 *
 * Usage: C:/xampp/php/php.exe tools/build-cardingsecrets-specs.php [--limit=N] [--preview=N]
 */

$root = dirname(__DIR__);
$inDir = $root.'/tools/_hub_posts';
$outFile = $root.'/tools/data/cardinghub-specs.txt';

$limit = 0;
$preview = 40;
foreach ($argv as $arg) {
    if (preg_match('/^--limit=(\d+)$/', $arg, $m)) {
        $limit = (int) $m[1];
    }
    if (preg_match('/^--preview=(\d+)$/', $arg, $m)) {
        $preview = (int) $m[1];
    }
}

$files = glob($inDir.'/posts*.json') ?: [];
if ($files === []) {
    fwrite(STDERR, "No post JSON found in {$inDir}\n");
    exit(2);
}
sort($files);

$posts = [];
$rowIndex = 1000;
foreach ($files as $file) {
    $raw = (string) file_get_contents($file);
    $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw;
    $rows = json_decode($raw, true);
    foreach ((array) $rows as $row) {
        $title = is_array($row['title'] ?? null) ? (string) ($row['title']['rendered'] ?? '') : (string) ($row['title'] ?? '');
        if ($title === '' || ! isset($row['slug'], $row['date'])) {
            continue;
        }
        $posts[] = ['title' => ['rendered' => $title], 'slug' => (string) $row['slug'], 'date' => (string) $row['date'], 'id' => (int) ($row['id'] ?? ++$rowIndex)];
    }
}
usort($posts, static fn (array $a, array $b): int => strcmp($a['date'], $b['date']));
if ($limit > 0) {
    $posts = array_slice($posts, 0, $limit);
}
echo 'source posts: ', count($posts), PHP_EOL;

/* ------------------------------------------------------------------ helpers -- */

$cleanTitle = static function (string $raw): string {
    $t = html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $t = preg_replace('/^[^\p{L}\p{N}#]+/u', '', $t) ?? $t;              // leading emoji/symbols
    $t = preg_replace('/\b(20\d\d)\b/', '', $t) ?? $t;                   // years
    $t = preg_replace('/\([^)]*\)/', '', $t) ?? $t;                      // parentheticals
    $t = preg_replace('/\s*[|–—]\s*/u', ' ', $t) ?? $t;                  // separators
    $t = str_replace(['!', ':', '#'], ' ', $t);
    $t = preg_replace('/\b(Live & Verified|Recently Tested)\b/i', '', $t) ?? $t;
    $t = preg_replace('/\$[0-9][0-9,\.]*/', ' ', $t) ?? $t;                 // money amounts
    $t = preg_replace('/\bA ?(to|-)? ?Z\b/i', ' ', $t) ?? $t;               // A-Z / A to Z
    $t = str_replace(['&', '+', '/', '%'], ' ', $t);
    $t = preg_replace('/\s+/', ' ', $t) ?? $t;

    return trim($t, " \t.,;:-");
};

$acronyms = ['CC', 'BT', 'BTC', 'ETH', 'SOL', 'USDT', 'NFT', 'KYC', 'VBV', 'AVS', 'OTP', 'NFC', 'PC',
    'UC', 'USA', 'UK', 'EU', 'TV', 'PUBG', 'VIP', 'AI', 'FOG', 'ATM', 'MSC', 'ROI',
    'OLED', 'HP', 'HSN', 'SSD', 'RDP', 'VPN', 'FPV', 'ABT', 'OWC', 'NZXT'];

/** Normalise shouty ALL CAPS words to normal case, keeping known acronyms upper. */
$tidy = static function (string $t) use ($acronyms): string {
    $words = preg_split('/\s+/', $t) ?: [];
    foreach ($words as $i => $w) {
        if (preg_match('/^[A-Z0-9][A-Z0-9\.\-]*$/', $w) && mb_strlen($w) > 1 && ! in_array($w, $acronyms, true)) {
            $words[$i] = ucfirst(mb_strtolower($w, 'UTF-8'));
        } elseif (in_array(strtoupper($w), $acronyms, true)) {
            $words[$i] = strtoupper($w);
        }
    }

    return implode(' ', $words);
};

$kinds = static function (string $t) {
    $k = 'generic';
    $l = strtolower($t);
    if (preg_match('/\bbins?\b/', $l)) {
        $k = 'bins';
    } elseif (preg_match('/checker/', $l)) {
        $k = 'checker';
    } elseif (preg_match('/otp bot|otp bots|\bbots\b/', $l)) {
        $k = 'otpbot';
    } elseif (preg_match('/prox(y|ies)/', $l)) {
        $k = 'proxies';
    } elseif (preg_match('/\btools?\b|software|panel|automation/', $l)) {
        $k = 'tools';
    } elseif (preg_match('/cardable (sites|site|crypto|websites)|sites list|cardable sites|non ?vbv sites|non ?vbv site/', $l)) {
        $k = 'sites';
    } elseif (preg_match('/non ?vbv card\b|get a non vbv|getting a non vbv/', $l)) {
        $k = 'nonvbvcard';
    } elseif (preg_match('/gift ?card/', $l)) {
        $k = 'giftcard';
    } elseif (preg_match('/how to /', $l)) {
        $k = 'howto';
    } elseif (preg_match('/carding method|carding methods|carding strategy|carding guide|carding proof|carding software|carding forum|carding on |carding bottoms|carding method list|automated .*carding|.* carding method/', $l)) {
        $k = 'method';
    } elseif (preg_match('/\bcarded\b/', $l)) {
        $k = 'method';
    } elseif (preg_match('/\bmethod\b|\bcarding\b/', $l)) {
        $k = 'method';
    }

    return $k;
};

$topicsFor = static function (string $t) {
    $l = strtolower($t);
    $topics = ['carding'];
    if (preg_match('/bitcoin|\bbtc\b/', $l)) {
        $topics[] = 'bitcoin';
    }
    if (preg_match('/solana|\bsol\b/', $l)) {
        $topics[] = 'solana';
    }
    if (preg_match('/ethereum|\beth\b/', $l)) {
        $topics[] = 'ethereum';
    }
    if (preg_match('/altcoin|crypto|coin|wallet|usdt/', $l)) {
        $topics[] = 'crypto';
    }
    if (preg_match('/non ?vbv/', $l)) {
        $topics[] = 'non-vbv';
    }
    if (preg_match('/\bbins?\b/', $l)) {
        $topics[] = 'bins';
    }
    if (preg_match('/gift ?card/', $l)) {
        $topics[] = 'gift cards';
    }
    if (preg_match('/site|shopping|retailer|clothing|fashion|electronics|store/', $l)) {
        $topics[] = 'sites';
    }
    if (preg_match('/betting|gambling|casino/', $l)) {
        $topics[] = 'gambling';
    }
    if (preg_match('/tool|software|checker|bot|proxy|proxies|genie/', $l)) {
        $topics[] = 'tools';
    }
    if (preg_match('/dump|pin/', $l)) {
        $topics[] = 'dumps';
    }
    if (preg_match('/news|proof|forum/', $l)) {
        $topics[] = 'community';
    }

    return implode(',', array_values(array_unique(array_slice($topics, 0, 3))));
};

$slugify = static function (string $t): string {
    $t = strtolower($t);
    $t = preg_replace('/[^a-z0-9]+/', '-', $t) ?? $t;

    return trim($t, '-');
};

$stop = ['a', 'an', 'the', 'top', 'best', 'latest', 'updated', 'verified', 'proven', 'ultimate', 'greatest',
    'new', 'list', 'guide', 'review', 'videos', 'video', 'tutorial', 'software', 'forum', 'proof',
    'automated', 'ai', 'genie', 'easy', 'fast', 'quick', 'getting', 'get', 'master', 'mastering', 'how',
    'to', 'in', 'on', 'of', 'for', 'and', 'with', 'using', 'your', 'you', 'is', 'are', 'carding', 'method',
    'methods', 'strategy', 'carders', 'target', 'targeting', 'this', 'fail-proof', 'profit', 'now',
    'summary', 'free', 'full', 'content', 'removed', 'simple', 'genius', 'crazy', 'epic', 'clever',
    'brilliant', 'fresh', 'unlimited', 'drip', 'super', 'amazing', 'here', 'hot', 'delete',
    'another', 'works', 'goes', 'gets', 'carded', 'by', 'it', 'this', 'that', 'into', 'on', 'with'];

$nameOf = static function (string $t) use ($stop): string {
    $t = str_replace(['(', ')', '|', '–', '—', '!', ':', '#', '+', '/'], ' ', $t);
    $words = preg_split('/\s+/', trim($t)) ?: [];
    $kept = [];
    foreach ($words as $w) {
        $lw = strtolower(trim($w, " \t.,;"));
        if ($lw === '' || in_array($lw, $stop, true) || preg_match('/^\d+$/', $lw) === 1) {
            continue;
        }
        $kept[] = $w;
    }

    $seen = [];
    $uniq = [];
    foreach ($kept as $w) {
        $k = strtolower($w);
        if (isset($seen[$k])) {
            continue;
        }
        $seen[$k] = true;
        $uniq[] = $w;
    }

    return trim(implode(' ', $uniq), " \t.,;:-");
};

$brand = static function (string $s): string {
    return str_ireplace(
        ['paypal', 'ubereats.com', 'ubereats', 'bitrefill', 'ubisoft', 'bitcoin', 'ethereum', 'solana', 'litecoin', 'dogecoin', 'giftcard',
            'macbook', 'iphone', 'ipad', 'tiktok', 'cashapp', 'bitcoindepot', 'ikea', 'oled', 'ssd ', 'vpn', 'rdp', 'nfc', 'avs', 'nike', 'youtube'],
        ['PayPal', 'UberEats.com', 'UberEats', 'Bitrefill', 'Ubisoft', 'Bitcoin', 'Ethereum', 'Solana', 'Litecoin', 'Dogecoin', 'gift card',
            'MacBook', 'iPhone', 'iPad', 'TikTok', 'Cash App', 'BitcoinDepot', 'IKEA', 'OLED', 'SSD ', 'VPN', 'RDP', 'NFC', 'AVS', 'Nike', 'YouTube'],
        $s
    );
};

$region = static function (string $t): string {
    $map = ['usa' => 'USA', ' us ' => 'USA', 'united states' => 'USA', 'canada' => 'Canadian',
        'canadian' => 'Canadian', 'uk' => 'UK', 'united kingdom' => 'UK', 'europe' => 'European',
        'worldwide' => 'worldwide', 'india' => 'Indian', 'nigeria' => 'Nigerian', 'germany' => 'German',
        'australia' => 'Australian'];
    $l = ' '.strtolower($t).' ';
    foreach ($map as $needle => $label) {
        if (str_contains($l, $needle)) {
            return $label;
        }
    }

    return '';
};

$period = static function (string $t): string {
    $l = strtolower($t);
    if (preg_match('/\bq([1-4])\b/', $l, $m)) {
        return 'Q'.$m[1];
    }
    if (str_contains($l, 'summer')) {
        return 'summer';
    }
    foreach (['january', 'february', 'march', 'april', 'may', 'june', 'july', 'august', 'september', 'october', 'november', 'december'] as $month) {
        if (str_contains($l, $month)) {
            return ucfirst($month);
        }
    }

    return '';
};
$bodies = [
    'method' => ['Been reading up on this one and the guides all disagree. What is the version that actually works right now?',
        'Everyone names a different route. Which way round does this one actually go, and what gets cards killed?',
        'New to this method and want to do it properly the first time. What is the step people always skip?',
        'Running this on small tickets first. Any part that bites you before you are warm?'],
    'bins' => ['Tired of bins that decline on the first try. Which of these are actually authorising this month?',
        'Need something fresh for a small test order. What is working for you and where does it fail?',
        'Half these lists look copied from each other. Which of these bins still hold up in practice?'],
    'sites' => ['Which of these are still cardable, and what do they actually check at checkout?',
        'Trying a low value order here first. Anything about this stack that stands out?',
        'Do these still take a first attempt cleanly, or do they want a phone call or an ID?'],
    'checker' => ['Which one is accurate enough to trust before an order, and which is just guesswork?',
        'A checker only helps if it is current. Does this one actually line up with reality?'],
    'otpbot' => ['2FA is the part that breaks a good run. Which of these handles it cleanly?',
        'Anyone actually using one of these daily? What does it cost and where does it miss?'],
    'proxies' => ['Quality varies more than the price does. Which kind of proxy is worth it here?',
        'What actually keeps a session clean, and what is just marketing talk?'],
    'nonvbvcard' => ['Want a non-VBV card that is not stale out of the box. Where do you get a good one?',
        'How do you tell a real non-VBV card before it gets challenged mid order?'],
    'giftcard' => ['Gift cards are simple until the balance comes up short. How do you do this without losing value?',
        'Is this route still worth it, and how do you turn it around quickly?'],
    'howto' => ['Doing this for the first time and want the plain version. What is the order of steps?',
        'What does a clean run look like here for a beginner, start to finish?'],
    'generic' => ['Anyone actually run this recently? What is worth knowing before I try it?',
        'Curious how this holds up now. What is the honest version without the hype?'],
    'tools' => ['Which ones are actually worth paying for, and which are just noise?',
        'A tool is only as good as its operator, but some are still better. What do you use?'],
];

$buildQuestion = static function (string $clean, string $kind) use ($nameOf, $region, $period, $tidy, $brand): string {
    $name = $brand($tidy($nameOf($clean)));
    $name = preg_replace(['/\bBTC\b/i', '/\bBT\b/i', '/\bETH\b/i', '/\bSOL\b/i'], ['Bitcoin', 'Bitcoin', 'Ethereum', 'Solana'], $name) ?? $name;
    $name = implode(' ', array_values(array_unique(preg_split('/\s+/', $name) ?: [])));
    if (preg_match('/\bCC\b/', $name) === 1 && preg_match('/\b(Bitcoin|Ethereum|Solana|USDT)\b/', $name, $mm) === 1) {
        $rest = trim((string) preg_replace('/\b(CC|Bitcoin|Ethereum|Solana|USDT|to)\b/', '', $name));
        $rest = trim((string) preg_replace('/\s+/', ' ', $rest));
        $name = ($rest !== '' ? $rest.' ' : '').'CC to '.$mm[1];
    }
    $reg = $region($clean);
    $per = $period($clean);
    $nv = stripos($clean, 'non vbv') !== false || stripos($clean, 'non-vbv') !== false ? 'non-VBV ' : '';
    $rest = $brand($tidy((string) preg_replace('/^how to\s+/i', '', $clean)));
    $rest = trim((string) preg_replace('/\s*carding methods?\b/i', '', $rest));
    $giftName = trim((string) preg_replace('/\bgift ?cards?\b/i', '', $name));
    $giftName = trim((string) preg_replace('/\s+via$/i', '', $giftName));
    $lc = static fn (string $s): string => preg_match('/^[A-Z]{2}/', $s) === 1 ? $s : lcfirst($s);

    $q = match ($kind) {
        'bins' => ($reg !== '' || $per !== '')
            ? 'What are the best '.$nv.($reg !== '' ? $reg.' ' : '').'bins'.($per !== '' ? ' for '.$per : '').' right now?'
            : 'What are the best '.$nv.'bins right now?',
        'checker' => 'What is the best '.($name !== '' ? $name.' ' : '').'balance checker for carding?',
        'otpbot' => 'What is the best OTP bot for bypassing 2FA?',
        'proxies' => 'What are the best proxies for carding without getting flagged?',
        'tools' => 'What are the best carding tools and checkers right now?',
        'nonvbvcard' => 'How do you get a reliable non-VBV card?',
        'giftcard' => 'How do you card '.($giftName !== '' ? $giftName.' ' : '').'gift cards?',
        'sites' => $reg !== ''
            ? 'Which '.$reg.' sites are cardable right now?'
            : ($name !== '' ? 'Which sites are cardable for '.$name.'?' : 'Which cardable sites actually still work?'),
        'howto' => 'How do you '.$lc($rest !== '' ? $rest : 'get started').'?',
        'method' => $name !== ''
            ? 'What is the best '.$name.' carding method?'
            : 'What is the best carding method right now?',
        default => $name !== ''
            ? 'What is the best way to handle '.$lc($name).'?'
            : 'What should a beginner know here?',
    };

    return $tidy($q);
};

$products = ['method' => 'a carding method', 'bins' => 'a bin', 'sites' => 'a cardable site',
    'checker' => 'a balance checker', 'otpbot' => 'an otp bot', 'proxies' => 'a proxy', 'tools' => 'a tool',
    'nonvbvcard' => 'a non-vbv card', 'giftcard' => 'a gift card', 'howto' => 'a clean run', 'generic' => 'a setup'];

$xypool = ['bitcoin', 'crypto', 'non vbv', 'bins', 'sites', 'cards', 'shopping', 'tickets', 'balance', 'proxy'];

/* -------------------------------------------------------------------- build -- */

$out = [];
$out[] = '# cardinghub.cm import. slug|title|question|topics|product|subject|X,Y|mode|date';
$out[] = '# Humanised questions; date column is the source date (generator spreads across 2026).';

$usedTitles = [];
$usedSlugs = [];
$kindsCount = [];
mt_srand(20261104);

foreach ($posts as $post) {
    $raw = trim((string) $post['title']['rendered']);
    $raw = preg_replace('/\s+/', ' ', $raw) ?? $raw;
    $clean = $cleanTitle($raw);
    if ($clean === '') {
        $clean = trim($raw);
    }
    if (strcasecmp($clean, 'removed by admin') === 0) {
        continue;
    }

    $kind = $kinds($clean.' '.$raw);
    $kindsCount[$kind] = ($kindsCount[$kind] ?? 0) + 1;
    $question = $buildQuestion($clean, $kind);
    $question = trim(preg_replace('/\s+/', ' ', $question) ?? $question);

    // Keep every title unique across the site.
    $base = $question;
    $n = 0;
    while (isset($usedTitles[mb_strtolower($question)])) {
        $n++;
        $tag = match ($n) {
            1 => ' in '.date('F Y', strtotime($post['date'])),
            2 => ' ('.date('j M Y', strtotime($post['date'])).')',
            default => ' ('.$post['id'].')',
        };
        $question = $base.$tag;
        if ($n > 6) {
            break;
        }
    }
    $usedTitles[mb_strtolower($question)] = true;
    if (mb_strlen($question) > 178) {
        $question = rtrim(mb_substr($question, 0, 175), ' ').'...';
    }

    $slug = substr('hub-'.$slugify((string) $post['slug']), 0, 178);
    $try = $slug;
    $i = 2;
    while (isset($usedSlugs[$try])) {
        $try = $slug.'-'.$i++;
    }
    $slug = $try;
    $usedSlugs[$slug] = true;

    $topics = $topicsFor($clean.' '.$raw);
    $pool = $bodies[$kind];
    $body = $pool[abs(crc32((string) $post['slug'])) % count($pool)];
    $name = $nameOf($clean);
    $subject = $name !== '' ? mb_substr($name, 0, 40) : 'a run';
    $x = $xypool[abs(crc32($slug.'x')) % count($xypool)];
    $y = $xypool[abs(crc32($slug.'y')) % count($xypool)];
    $date = date('Y-m-d', strtotime((string) $post['date']));

    $out[] = implode('|', [$slug, $question, $body, $topics, $products[$kind], $subject, $x.','.$y, 'g', $date]);
}

file_put_contents($outFile, implode("\n", $out)."\n");
echo 'spec rows written: ', count($out) - 2, PHP_EOL;
echo 'kinds: ', json_encode($kindsCount), PHP_EOL;

$previewLines = array_slice($out, 2, $preview);
foreach ($previewLines as $line) {
    $f = explode('|', $line);
    echo substr($f[8], 0, 10), '  ', $f[1], PHP_EOL;
}

if (in_array('--debug', $argv, true)) {
    foreach (array_slice($posts, 0, 60) as $post) {
        $raw = trim((string) $post['title']['rendered']);
        $clean = $cleanTitle($raw);
        echo ($clean === '' ? $raw : $clean), '  ==>  ', $buildQuestion($clean, $kinds($clean.' '.$raw)), PHP_EOL;
    }
}

