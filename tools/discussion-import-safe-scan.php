<?php

declare(strict_types=1);

use App\DiscussionImport\ImportFormatException;
use App\DiscussionImport\PrivateStructuralScan;
use App\DiscussionImport\SafeScanReport;

require dirname(__DIR__).'/vendor/autoload.php';

ini_set('display_errors', '0');
set_error_handler(static function (): never {
    throw new ImportFormatException('E_RUNTIME_WARNING');
});

try {
    if (PHP_SAPI !== 'cli' || $argc < 3 || $argc > 5) {
        throw new ImportFormatException('E_ARGUMENTS');
    }
    $stopAfter = $argc >= 4 && ctype_digit($argv[3]) ? (int) $argv[3] : 0;
    $profileHash = $argc === 5 ? App\DiscussionImport\ImportProfile::fromJson((string) file_get_contents($argv[4]))->hash : null;
    $report = (new PrivateStructuralScan())->run($argv[1], $argv[2], $stopAfter, $profileHash);
    fwrite(STDOUT, SafeScanReport::encode($report)."\n");
    exit(0);
} catch (ImportFormatException $failure) {
    fwrite(STDOUT, json_encode(['status' => 'failed', 'code' => $failure->safeCode], JSON_UNESCAPED_SLASHES)."\n");
    exit(1);
} catch (Throwable) {
    fwrite(STDOUT, "{\"status\":\"failed\",\"code\":\"E_SCAN_FAILED\"}\n");
    exit(1);
} finally {
    restore_error_handler();
}
