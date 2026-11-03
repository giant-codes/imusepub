<?php

declare(strict_types=1);

/**
 * Repair blade files damaged by a bad scripted replace.
 *
 * A PowerShell nested array flattened, so instead of replacing whole strings the script
 * ran str_replace('a','p') then str_replace('u','s') across entire files. The transform
 * is therefore: every original "a" became "p", every original "u" became "s", and the
 * original "p" and "s" stayed as they were. That is ambiguous per letter, so this tool
 * reconstructs each token by generating the candidates (p -> p|a, s -> s|u) and picking
 * the one that exists in a vocabulary built from every untouched file in the project
 * plus the question titles and topic names in the database.
 *
 * Usage: C:/xampp/php/php.exe tools/demangle-views.php [--dry]
 */

require __DIR__.'/../vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

$root = dirname(__DIR__);
foreach (['LOCALAPPDATA' => 'C:/Users/kikom/AppData/Local', 'APP_CONFIG_CACHE' => $root.'/bootstrap/cache/config.php'] as $k => $v) {
    putenv($k.'='.$v);
    $_ENV[$k] = $v;
    $_SERVER[$k] = $v;
}
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$dry = in_array('--dry', $argv, true);
$all = in_array('--all', $argv, true);

// 1. Which view files are damaged? --all rescans every blade file (already fixed tokens
// keep their value, because a zero-change candidate wins the scoring).
$views = [];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/resources/views'));
foreach ($it as $file) {
    if (! $file->isFile() || ! str_ends_with((string) $file->getFilename(), '.blade.php')) {
        continue;
    }
    $body = (string) file_get_contents($file->getPathname());
    if ($all || str_contains($body, 'clpss=') || str_contains($body, 'sser_url') || str_contains($body, 'ppp_srl')) {
        $views[] = $file->getPathname();
    }
}
sort($views);
echo 'damaged files: ', count($views), PHP_EOL;

// 2. Vocabulary from untouched sources.
$vocab = [];
$bump = static function (string $text) use (&$vocab): void {
    foreach (preg_split('/[^A-Za-z0-9_]+/', $text) ?: [] as $word) {
        $word = strtolower(trim($word));
        if ($word !== '') {
            $vocab[$word] = ($vocab[$word] ?? 0) + 1;
        }
    }
};

foreach ([$root.'/app', $root.'/routes', $root.'/config', $root.'/public/assets/css', $root.'/public/assets/js', $root.'/resources/views', $root.'/database'] as $dir) {
    $rit = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir));
    foreach ($rit as $file) {
        if ($file->isFile() && in_array($file->getExtension(), ['php', 'css', 'js'], true) && ! in_array($file->getPathname(), $views, true)) {
            $bump((string) file_get_contents($file->getPathname()));
        }
    }
}
foreach (DB::table('questions')->select('title')->orderBy('id')->cursor() as $row) {
    $bump((string) $row->title);
}
foreach (DB::table('topics')->pluck('name') as $name) {
    $bump((string) $name);
}
foreach (DB::table('user_profile_details')->pluck('bio') as $bio) {
    $bump((string) $bio);
}
foreach (DB::table('imported_discussion_authors')->distinct()->limit(5000)->pluck('display_name') as $name) {
    $bump((string) $name);
}
echo 'vocabulary words: ', count($vocab), PHP_EOL;

// Common short words, so "as" cannot lose a scoring tie to "ps".
foreach (['as' => 900, 'an' => 800, 'all' => 700, 'us' => 400, 'ul' => 300, 'li' => 300, 'al' => 200, 'ap' => 150, 'up' => 150, 'at' => 150, 'if' => 900, 'is' => 900, 'it' => 800, 'in' => 900, 'on' => 800, 'or' => 700, 'of' => 900, 'to' => 900, 'do' => 400, 'no' => 200, 'so' => 200, 'ss' => 100, 'pp' => 100, 'sl' => 80, 'pn' => 60] as $word => $weight) {
    $vocab[$word] = max($vocab[$word] ?? 0, $weight);
}

// 3. Reconstruct. Each ambiguous letter yields two candidates; choose the variant that
// exists in the vocabulary, preferring the one that changes the fewest letters.
$fixToken = static function (string $token) use ($vocab): array {
    $positions = [];
    for ($i = 0, $len = strlen($token); $i < $len; $i++) {
        if (str_contains('pPsS', $token[$i])) {
            $positions[] = $i;
        }
    }
    if ($positions === []) {
        return [$token, 0, true];
    }

    $best = null;
    $combos = 1 << min(count($positions), 15);
    for ($mask = 0; $mask < $combos; $mask++) {
        $candidate = $token;
        $changes = 0;
        foreach ($positions as $bit => $pos) {
            if (! ($mask & (1 << $bit))) {
                continue;
            }
            $changes++;
            $candidate[$pos] = match ($token[$pos]) {
                'p' => 'a', 'P' => 'A', 's' => 'u', 'S' => 'U', default => $token[$pos],
            };
        }
        $key = strtolower($candidate);
        if (! isset($vocab[$key])) {
            continue;
        }
        $score = [$changes, -$vocab[$key]];
        if ($best === null || $score < $best[1]) {
            $best = [$candidate, $score];
        }
    }

    if ($best === null) {
        return [$token, 0, false];
    }

    return [$best[0], $best[1][0], true];
};

// Words that appear only inside the damaged files, so the vocabulary cannot know them.
$overrides = [
    'lpyosts' => 'layouts',
    'forelse' => 'forelse',
    'endforelse' => 'endforelse',
    'endsection' => 'endsection',
    'endphp' => 'endphp',
    'doctype' => 'doctype',
    'noscript' => 'noscript',
    'method_exists' => 'method_exists',
    'snrepdcosnt' => 'unreadCount',
    'cpnmoderpte' => 'canModerate',
    'csrrentsection' => 'currentSection',
    'npvsection' => 'navSection',
    'psthorized' => 'authorized',
    'cleprly' => 'clearly',
    'lpbeled' => 'labeled',
    'lpng' => 'lang',
    '_hepd' => '_head',
    'comppss' => 'compass',
    'ismemberdpshboprd' => 'isMemberDashboard',
    'slpsh' => 'slash',
    'stprs' => 'stars',
    'unmste' => 'Unmute',
    'diffforhsmpns' => 'diffForHumans',
    'ps' => 'as',
    'pn' => 'an',
    'sl' => 'ul',
    'whptsapp' => 'WhatsApp',
    'whptsppp' => 'whatsapp',
    'replying' => 'Replying',
    'thosghtfsl' => 'thoughtful',
    'repsoning' => 'reasoning',
    'spves' => 'saves',
    'discsss' => 'discuss',
    'spper' => 'super',
];

// Profile links move from /people/{id} to /user/{username}.
$linkFixes = [
    ["app_url('people/'.\$moderator->user_id)", 'user_url($moderator->username ?? null, (int) $moderator->user_id)'],
    ["app_url('people/'.\$member->id)", 'user_url($member->username ?? null, (int) $member->id)'],
    ["app_url('people/'.\$message->other->id)", 'user_url($message->other->username ?? null, (int) $message->other->id)'],
    ["app_url('people/'.\$row->other->id)", 'user_url($row->other->username ?? null, (int) $row->other->id)'],
    ["app_url('people/'.\$other->id)", 'user_url($other->username ?? null, (int) $other->id)'],
    ["app_url('people/'.\$question->user_id)", 'user_url($question->username ?? null, (int) $question->user_id)'],
    ["app_url('people/'.\$comment->user_id)", 'user_url($comment->username ?? null, (int) $comment->user_id)'],
    ["app_url('people/'.\$person->id)", 'user_url($person->username ?? null, (int) $person->id)'],
    ["app_url('people/'.\$answer->user_id)", 'user_url($answer->username ?? null, (int) $answer->user_id)'],
    ["app_url('people/'.auth()->id())", 'user_url(auth()->user()?->username, (int) auth()->id())'],
];

$totalFixed = 0;
$totalUnknown = 0;
foreach ($views as $path) {
    $body = (string) file_get_contents($path);
    $parts = preg_split('/([A-Za-z0-9_]+)/', $body, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
    $fixed = 0;
    $unknown = [];
    foreach ($parts as $index => $part) {
        if ($part === '' || preg_match('/^[A-Za-z0-9_]+$/', $part) !== 1) {
            continue;
        }
        [$new, $changes, $known] = $fixToken($part);
        // Overrides always win: some mangled forms ("ps", "pn", "sl") are themselves in
        // the vocabulary, so the zero-change candidate would otherwise keep them.
        $override = $overrides[strtolower($part)] ?? null;
        if ($override !== null) {
            $new = ctype_lower($part) ? strtolower($override) : $override;
            $known = true;
        }
        if ($new !== $part) {
            $parts[$index] = $new;
            $fixed++;
        } elseif (! $known && preg_match('/[pPsS]/', $part) === 1) {
            $unknown[$part] = true;
        }
    }
    $joined = implode('', $parts);
    foreach ($linkFixes as [$from, $to]) {
        $joined = str_replace($from, $to, $joined);
    }
    $totalFixed += $fixed;
    $totalUnknown += count($unknown);
    echo (basename($path)), ' fixed=', $fixed, ' unknown=', count($unknown), PHP_EOL;
    if ($unknown !== [] && $totalUnknown <= 40) {
        echo '   unknown: ', implode(', ', array_slice(array_keys($unknown), 0, 12)), PHP_EOL;
    }
    if (! $dry) {
        file_put_contents($path, $joined);
    }
}

echo 'total tokens fixed: ', $totalFixed, ' tokens left ambiguous: ', $totalUnknown, PHP_EOL;
echo $dry ? "DRY RUN\n" : '';

