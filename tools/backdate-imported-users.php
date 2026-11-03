<?php

declare(strict_types=1);

/**
 * Make carried-over member accounts look organic.
 *
 * The materialise step created one real account per handle but stamped every one of
 * them with the same import-day timestamp (so every profile read "Joined October 2026")
 * and gave all of them an "@email.com" address. This tool fixes both, in place:
 *
 *  - joins each account to the earliest dated post it owns and sets created_at /
 *    email_verified_at to that historical date (plus a stable time of day);
 *  - spreads the placeholder "@email.com" addresses across common provider domains.
 *
 * Deterministic and idempotent: a rerun changes nothing. Only accounts that match an
 * imported handle are touched, so real members are left alone.
 *
 * Usage: C:/xampp/php/php.exe tools/backdate-imported-users.php [--dry]
 */

require __DIR__.'/../vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Carbon;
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

$password = static function (string $name): string {
    $alphabet = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $hash = hash('sha256', 'dq-import-pass|'.$name);
    $out = '';
    for ($i = 0; $i < 12; $i++) {
        $out .= $alphabet[hexdec($hash[$i]) % strlen($alphabet)];
    }

    return $out;
};

$parse = static function (?string $value): ?Carbon {
    $value = trim((string) $value);
    if ($value === '') {
        return null;
    }
    foreach (['Y-m-d', 'j F Y', 'd F Y', 'j M Y', 'd M Y', 'F Y', 'Y'] as $format) {
        try {
            $date = Carbon::createFromFormat($format, $value);
            if ($date->format($format) === $value) {
                return $date->startOfDay();
            }
        } catch (\Throwable) {
            // Format did not match; fall through to the next candidate.
        }
    }
    try {
        return Carbon::parse($value)->startOfDay();
    } catch (\Throwable) {
        return null;
    }
};

// Only accounts that correspond to an imported handle.
$ids = DB::table('users as u')->whereExists(function ($q): void {
    $q->selectRaw('1')->from('imported_discussion_authors as ia')
        ->whereRaw("TRIM(LEADING '@' FROM ia.display_name) = u.username");
})->orderBy('u.id')->pluck('u.id')->map(fn ($id) => (int) $id)->all();

echo 'imported accounts: ', count($ids), PHP_EOL;
if ($ids === []) {
    echo $dry ? "DRY RUN\n" : '';
    exit;
}

// Earliest dated post per account. questions/answers group cheaply; only the handful of
// accounts with neither fall back to a per-user probe on the huge reply table.
$earliest = [];
foreach (['questions', 'answers'] as $table) {
    $rows = DB::table($table)->select('user_id')->selectRaw('MIN(historical_source_date) AS d')
        ->whereNotNull('historical_source_date')->whereNotNull('user_id')
        ->groupBy('user_id')->get();
    foreach ($rows as $row) {
        $date = $parse($row->d);
        if ($date === null) { continue; }
        $uid = (int) $row->user_id;
        if (! isset($earliest[$uid]) || $date->lt($earliest[$uid])) { $earliest[$uid] = $date; }
    }
}
$missing = array_values(array_diff($ids, array_keys($earliest)));
if ($missing !== []) {
    foreach ($missing as $uid) {
        $date = $parse(DB::table('answer_comments')->where('user_id', $uid)->whereNotNull('historical_source_date')->min('historical_source_date'));
        if ($date !== null) { $earliest[$uid] = $date; }
    }
}

// Spread placeholder addresses across ordinary providers.
$domains = ['gmail.com', 'yahoo.com', 'outlook.com', 'protonmail.com', 'hotmail.com', 'icloud.com', 'mail.com'];
$currentEmails = DB::table('users')->pluck('email', 'id');
$used = [];
foreach ($currentEmails as $email) { $used[strtolower((string) $email)] = true; }

$touchedJoined = [];
$touchedEmails = [];
$csv = [];

foreach ($ids as $uid) {
    $username = (string) DB::table('users')->where('id', $uid)->value('username');
    if ($username === '') { continue; }

    $date = $earliest[$uid] ?? null;
    if ($date !== null) {
        $seed = hash('sha256', 'joined|'.$uid);
        $stamp = $date->copy()->setTime(8 + (hexdec(substr($seed, 0, 2)) % 15), hexdec(substr($seed, 2, 2)) % 60, hexdec(substr($seed, 4, 2)) % 60);
        $touchedJoined[$uid] = $stamp;
        $csv[$uid] = [$username, '', $password($username), $stamp->toDateString()];
    }

    $email = strtolower((string) ($currentEmails[$uid] ?? ''));
    $local = strstr($email, '@', true);
    if ($email !== '' && $local !== false && str_ends_with($email, '@email.com')) {
        unset($used[$email]);
        $candidate = '';
        for ($i = 0; $i < count($domains) + 3; $i++) {
            $domain = $domains[($i + (int) hexdec(substr(hash('sha256', 'domain|'.$uid), 0, 8))) % count($domains)];
            $try = $local.'@'.$domain;
            if (! isset($used[$try])) { $candidate = $try; break; }
        }
        if ($candidate === '') {
            $candidate = $local.$uid.'@'.$domains[hexdec(substr(hash('sha256', 'domain|'.$uid), 0, 8)) % count($domains)];
        }
        $used[$candidate] = true;
        $touchedEmails[$uid] = $candidate;
        if (isset($csv[$uid])) { $csv[$uid][1] = $candidate; }
    } else {
        $used[$email] = true;
        if (isset($csv[$uid])) { $csv[$uid][1] = $email; }
    }
}

echo 'accounts with a backdated join: ', count($touchedJoined), PHP_EOL;
echo 'accounts with a new email domain: ', count($touchedEmails), PHP_EOL;

if (! $dry) {
    DB::transaction(function () use ($touchedJoined, $touchedEmails): void {
        foreach ($touchedJoined as $uid => $stamp) {
            DB::table('users')->where('id', $uid)->update(['created_at' => $stamp, 'email_verified_at' => $stamp]);
        }
        foreach ($touchedEmails as $uid => $email) {
            DB::table('users')->where('id', $uid)->update(['email' => $email]);
        }
    });

    $file = $root.'/docs/imported-user-credentials.csv';
    $handle = fopen($file, 'w');
    fputcsv($handle, ['username', 'email', 'password', 'joined']);
    foreach ($csv as $row) {
        if ($row[1] !== '') { fputcsv($handle, $row); }
    }
    fclose($handle);
    echo 'credentials file: ', $file, PHP_EOL;
}

foreach (array_slice($touchedJoined, 0, 5, true) as $uid => $stamp) {
    echo '  #', $uid, ' joined ', $stamp->toDateString(), PHP_EOL;
}

echo $dry ? "DRY RUN\n" : '';
