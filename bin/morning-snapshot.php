<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;

function getSnapshotUrl(string $path, ?string $bearer = null): array
{
    $headers = $bearer === null ? [] : ['Accept: application/json', 'Authorization: Bearer '.$bearer];
    $curl = curl_init('https://imusepub.com'.$path);
    curl_setopt_array($curl, [
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT => 18,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
    ]);
    $body = curl_exec($curl);

    return [$body === false ? 0 : (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE), $body];
}

function recentSnapshotTicks(string $log, int $now): array
{
    $handle = @fopen($log, 'rb');
    if ($handle === false) {
        throw new RuntimeException('Could not open schedule log.');
    }

    try {
        $stat = fstat($handle);
        if ($stat === false) {
            throw new RuntimeException('Could not stat schedule log.');
        }
        $size = $stat['size'];
        $start = max(0, $size - 32 * 1024);
        if (fseek($handle, $start) !== 0 || ($tail = stream_get_contents($handle, $size - $start)) === false) {
            throw new RuntimeException('Could not read schedule log.');
        }
    } finally {
        fclose($handle);
    }

    preg_match_all('/^TICK (\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z)\r?$/m', $tail, $matches);
    $cutoff = gmdate('Y-m-d\TH:i:s\Z', $now - 600);
    $latest = gmdate('Y-m-d\TH:i:s\Z', $now);

    return array_values(array_filter($matches[1], static fn (string $tick): bool => $tick >= $cutoff && $tick <= $latest));
}

function collectMorningSnapshot(string $home): array
{
    $now = time();
    $at = (new DateTimeImmutable('@'.$now))->setTimezone(new DateTimeZone('Africa/Kampala'));
    $evidence = [
        'captured_at_kampala' => $at->format(DATE_ATOM),
        'routes' => [],
        'down_marker' => null,
        'realism_due' => null,
        'tick_times_utc' => [],
        'status_http' => null,
        'fails_last_hour' => null,
        'last_fail_age_seconds' => null,
        'errors' => [],
    ];

    foreach (['/', '/people', '/topics'] as $path) {
        [$evidence['routes'][$path]] = getSnapshotUrl($path);
    }

    try {
        $evidence['tick_times_utc'] = recentSnapshotTicks($home.'/logs/schedule.log', $now);
    } catch (Throwable) {
        $evidence['errors'][] = 'Could not read recent TICK timestamps.';
    }

    if (! @chdir($home.'/domains/imusepub.com/current')) {
        $evidence['errors'][] = 'Could not enter the live release.';

        return $evidence + ['pass' => false];
    }

    $evidence['down_marker'] = file_exists('storage/framework/down') || is_link('storage/framework/down');

    try {
        require 'vendor/autoload.php';
        $app = require 'bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();
    } catch (Throwable) {
        $evidence['errors'][] = 'Could not bootstrap Laravel.';

        return $evidence + ['pass' => false];
    }

    try {
        if (Artisan::call('realism:due') === 0 && ctype_digit($due = trim(Artisan::output()))) {
            $evidence['realism_due'] = (int) $due;
        }
    } catch (Throwable) {
        $evidence['errors'][] = 'Could not read the Laravel due count.';
    }

    $secret = (string) config('services.tick.secret');
    if ($secret !== '') {
        [$evidence['status_http'], $body] = getSnapshotUrl('/_tick/status', $secret);
        if (is_string($body) && is_array($status = json_decode($body, true))) {
            $evidence['fails_last_hour'] = is_int($status['fails_last_hour'] ?? null) ? $status['fails_last_hour'] : null;
            $evidence['last_fail_age_seconds'] = is_int($status['last_fail_age_seconds'] ?? null) ? $status['last_fail_age_seconds'] : null;
        }
    } else {
        $evidence['errors'][] = 'The status credential is unavailable.';
    }

    return $evidence + ['pass' => count(array_filter($evidence['routes'], static fn (int $code): bool => $code === 200)) === 3
        && $evidence['down_marker'] === false
        && $evidence['realism_due'] === 0
        && $evidence['tick_times_utc'] !== []
        && $evidence['status_http'] === 200
        && $evidence['fails_last_hour'] === 0];
}

function runMorningSnapshot(array $args): int
{
    $date = $args[1] ?? '';
    $home = dirname(__DIR__);
    if ($date === '--preview') {
        $evidence = collectMorningSnapshot($home);
        echo json_encode($evidence, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL;

        return $evidence['pass'] ? 0 : 1;
    }

    if (! preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)) {
        fwrite(STDERR, "Supply the single UTC date as YYYY-MM-DD.\n");

        return 2;
    }
    if (gmdate('Y-m-d') !== $date) {
        return 0;
    }

    umask(0077);
    $output = $home.'/logs/imusepub-0545-'.$date.'.json';
    $lock = fopen($output.'.lock', 'c');
    if ($lock === false) {
        throw new RuntimeException('Could not open the snapshot lock.');
    }

    try {
        if (! flock($lock, LOCK_EX | LOCK_NB) || file_exists($output)) {
            return 0;
        }

        $evidence = collectMorningSnapshot($home);
        $json = json_encode($evidence, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL;
        $temp = tempnam(dirname($output), 'imusepub-0545-');
        if ($temp === false) {
            throw new RuntimeException('Could not stage the snapshot result.');
        }

        try {
            if (file_put_contents($temp, $json) !== strlen($json) || ! rename($temp, $output)) {
                throw new RuntimeException('Could not save the snapshot result.');
            }
        } finally {
            if (is_file($temp)) {
                unlink($temp);
            }
        }

        echo $json;

        return $evidence['pass'] ? 0 : 1;
    } finally {
        fclose($lock);
    }
}

if (PHP_SAPI === 'cli') {
    exit(runMorningSnapshot($argv));
}
