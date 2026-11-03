<?php

declare(strict_types=1);

/** Owner-only reports. Real source bytes stay inside this local process; no database writes. */
use App\DiscussionImport\EligibilityBlockerReport;
use App\DiscussionImport\HistoricalDiscussionWriter;
use App\DiscussionImport\ImportProfile;
use App\DiscussionImport\LocalDiscussionImport;
use App\DiscussionImport\PrivateStructuralScan;
use App\DiscussionImport\ProvisionalTextParser;
use App\DiscussionImport\QuestionUnitEligibility;
use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Support\Facades\Facade;

ini_set('display_errors', '0');
ini_set('log_errors', '0');
ob_start();
define('QUESVI_BACKUP_LIBRARY_ONLY', true);
require __DIR__.'/discussion-import-backup-restore.php';
require __DIR__.'/discussion-repair-guide-content.php';

function qvRepairDecrypt(string $bytes, string $key): array
{
    if (strlen($bytes) < 28 || strlen($key) !== 32) { qvFail('E_REPAIR_STAGING'); }
    $plain = openssl_decrypt(substr($bytes, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA,
        substr($bytes, 0, 12), substr($bytes, 12, 16), 'QuesviImportPrivate:v2');
    if (! is_string($plain)) { qvFail('E_REPAIR_STAGING'); }
    $value = unserialize($plain, ['allowed_classes' => false]);
    if (! is_array($value)) { qvFail('E_REPAIR_STAGING'); }
    return $value;
}

function qvRepairQuote(string $value): string
{
    return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
}

function qvRepairNoIndex(string $path): void
{
    if (! qvInside($path, QUESVI_BACKUP_ROOT.'/repair-preparation')
        && ! qvInside($path, QUESVI_BACKUP_ROOT.'/repair-input')) { qvFail('E_REPAIR_BOUNDARY'); }
    $literal = "'".str_replace("'", "''", str_replace('/', '\\', $path))."'";
    $script = '$ErrorActionPreference="Stop"; $qvPath='.$literal.'; '
        .'$qvAttrs=[System.IO.File]::GetAttributes($qvPath); '
        .'[System.IO.File]::SetAttributes($qvPath,($qvAttrs -bor [System.IO.FileAttributes]::NotContentIndexed)); '
        .'if (([System.IO.File]::GetAttributes($qvPath) -band [System.IO.FileAttributes]::NotContentIndexed) -eq 0) { exit 1 }';
    // Encode code, not source data. The native setter also verifies the actual flag;
    // attrib can return success without applying it to forward-slash paths.
    qvQuietCommand(['C:/Windows/System32/WindowsPowerShell/v1.0/powershell.exe', '-NoProfile', '-NonInteractive',
        '-EncodedCommand', base64_encode(iconv('UTF-8', 'UTF-16LE', $script))], 'E_REPAIR_INDEX_ATTRIBUTE');
}

function qvRepairReliableTitle(array $unit, array $reasons): ?string
{
    $unsafe = ['E_BOUNDARY_UNSUPPORTED', 'E_UNIT_SOURCE_SPAN_UNASSIGNED', 'E_UNIT_UNASSIGNED_REGION',
        'E_QUESTION_CONTENT_SCOPE_UNRESOLVED', 'E_FILE_BOUNDARY_OR_COVERAGE_UNRESOLVED', 'E_METADATA_REPEATED'];
    $title = $unit['question_title_source'] ?? null;
    if (array_intersect($unsafe, $reasons) !== [] || ($unit['source_span_coverage_verified'] ?? false) !== true
        || count($unit['metadata']['H1'] ?? []) !== 1 || ! is_string($title) || trim($title) === ''
        || $title !== ($unit['metadata']['H1'][0]['raw'] ?? null)) { return null; }
    return $title;
}

function qvRepairDescription(string $code): array
{
    if (! isset(EligibilityBlockerReport::RULES[$code])) { qvFail('E_REPAIR_HOLD_CODE'); }
    return match ($code) {
        'E_FILE_BOUNDARY_OR_COVERAGE_UNRESOLVED', 'E_UNIT_SOURCE_SPAN_UNASSIGNED',
        'E_BOUNDARY_UNSUPPORTED', 'E_UNIT_UNASSIGNED_REGION' => [
            'Account for every original line and sibling unit; confirm question and answer ownership before correcting boundary syntax or manually splitting a copy.',
            'Owner formatting/coverage review; parser support if ownership remains ambiguous.'],
        'E_DATE_UNSUPPORTED', 'E_QUESTION_DATE_UNRESOLVED' => [
            'Express the same proven original question calendar day in an accepted Asked field. Do not invent a day or discard source precision.',
            'Equivalent formatting if the original day is known; parser support for genuine absence or other precision.'],
        'E_ANSWER_DATE_RECOGNITION_UNRESOLVED' => [
            'Separate the original answer date within its header and use an accepted equivalent representation only if the original day is known.',
            'Equivalent formatting if the original day is known; parser support for genuine absence or other precision.'],
        'E_HEADER_ATTRIBUTE_UNKNOWN' => [
            'Classify the bounded answer-header field using original provenance. Preserve ancillary metadata; never hide an unrecognized date-like field to force acceptance.',
            'Owner header-format review; parser support if field meaning or boundary remains unresolved.'],
        'E_REPLY_HEADER_UNRESOLVED' => [
            'Restore a proven author / em-dash / reply-body / terminal-day boundary, preserving every reply and continuation under its original containing answer.',
            'Formatting if boundaries and original day are certain; otherwise parser support or owner review.'],
        default => ['Keep the complete unit held and resolve the named source validation rule without dropping or rewriting content.', 'Parser support or owner review.'],
    };
}

function qvRepairOwnerEntry(array $entry): string
{
    // Deliberately select fields; never serialize a source unit or database row here.
    $out = 'Opaque source-unit ID: U-'.$entry['unit_id']."\n";
    if (is_string($entry['title'] ?? null)) { $out .= 'Visible question title: '.qvRepairQuote($entry['title'])."\n"; }
    if (isset($entry['question_id'])) {
        return $out.'Target Quesvi question ID: '.(int) $entry['question_id']."\n"
            .'Local question URL: '.$entry['url']."\nStatus: ".$entry['status']."\n"
            .'Read-only verification: '.$entry['verification']."\n\n";
    }
    $out .= 'Private source locator: '.qvRepairQuote($entry['locator'])."\nStatus: held\n";
    foreach ($entry['reasons'] as $code) {
        [$repair, $kind] = qvRepairDescription($code);
        $out .= 'Hold category: '.$code."\nRequired correction: ".$repair."\nRepair route: ".$kind."\n";
    }
    return $out."\n";
}

if (defined('QUESVI_REPAIR_PREPARATION_LIBRARY_ONLY')) { return; }

$stage = 'arguments'; $connection = null; $scanLock = $prepLock = null; $completed = false;
$emit = static function (array $safe) use (&$completed): void {
    while (ob_get_level() > 0) { ob_end_clean(); }
    $completed = true;
    echo json_encode($safe, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).PHP_EOL;
};
register_shutdown_function(static function () use (&$completed, $emit): void {
    if (! $completed) { $emit(['status' => 'repair_preparation_stopped', 'code' => 'E_REPAIR_RUNTIME']); }
});

try {
    if (PHP_SAPI !== 'cli' || PHP_OS_FAMILY !== 'Windows' || $argc !== 1) { qvFail('E_REPAIR_ARGUMENTS'); }
    require dirname(__DIR__).'/vendor/autoload.php';
    $project = realpath(dirname(__DIR__));
    if (! is_string($project) || strtolower(qvNormal($project)) !== strtolower(QUESVI_PROJECT_ROOT)) { qvFail('E_REPAIR_PROJECT'); }
    $private = QUESVI_BACKUP_ROOT; $source = 'C:/Users/kikom/Desktop/Quesvi'; $state = $private.'/state';
    foreach ([$private, $source, $state] as $directory) {
        if (! is_dir($directory) || is_link($directory) || strtolower(qvNormal((string) realpath($directory))) !== strtolower($directory)) { qvFail('E_REPAIR_BOUNDARY'); }
    }
    $sid = qvCurrentSid();
    $prepareDirectory = static function (string $path) use ($private, $sid): void {
        if (is_link($path) || ! qvInside($path, $private)) { qvFail('E_REPAIR_BOUNDARY'); }
        if (! file_exists($path)) { qvPrivateDirectory($path, $private, $sid); }
        elseif (! is_dir($path)) { qvFail('E_REPAIR_BOUNDARY'); }
        else { qvRestrictAcl($path, $sid, true); }
        qvRepairNoIndex($path);
    };
    $root = $private.'/repair-preparation'; $input = $private.'/repair-input';
    $prepareDirectory($root); $prepareDirectory($input); $prepareDirectory($root.'/templates'); $prepareDirectory($root.'/history');
    $lockPath = $root.'/preparation.lock';
    if (is_link($lockPath)) { qvFail('E_REPAIR_BOUNDARY'); }
    $prepLock = fopen($lockPath, 'c+b');
    if (! is_resource($prepLock) || ! flock($prepLock, LOCK_EX | LOCK_NB)) { qvFail('E_REPAIR_BUSY'); }
    $cycle = $root.'/history/C-'.bin2hex(random_bytes(12)); $prepareDirectory($cycle);
    $writeArtifact = static function (string $path, string $bytes) use ($root, $cycle, $sid): void {
        if (! qvInside($path, $root) || is_link($path)) { qvFail('E_REPAIR_BOUNDARY'); }
        if (file_exists($path)) {
            if (! is_file($path)) { qvFail('E_REPAIR_BOUNDARY'); }
            $previous = $cycle.'/previous-'.basename($path);
            qvPrivateWrite($previous, (string) file_get_contents($path)); qvRepairNoIndex($previous);
            if (file_put_contents($path, $bytes, LOCK_EX) !== strlen($bytes)) { qvFail('E_REPAIR_WRITE'); }
        } else { qvPrivateWrite($path, $bytes); }
        qvRestrictAcl($path, $sid, false);
        qvRepairNoIndex($path);
    };
    $stage = 'fabricated_template_verification';
    $proof = json_decode(qvQuietCommand([PHP_BINARY, __DIR__.'/verify-discussion-repair-templates.php'], 'E_REPAIR_TEMPLATES'), true, 64, JSON_THROW_ON_ERROR);
    $profile = ImportProfile::fromJson((string) file_get_contents($project.'/docs/discussion-import/local-structural-import-profile.json'));
    if (($proof['status'] ?? null) !== 'fabricated_repair_templates_verified' || ($proof['profile_hash'] ?? null) !== $profile->hash
        || ($proof['parser_version'] ?? null) !== ProvisionalTextParser::VERSION || ($proof['templates'] ?? 0) !== 4
        || ($proof['unchanged_retry_skips'] ?? 0) !== 4 || ($proof['synthetic_rows_retained'] ?? -1) !== 0
        || ($proof['working_database_access'] ?? true) !== false || ($proof['real_source_access'] ?? true) !== false) { qvFail('E_REPAIR_TEMPLATES'); }
    $templateFiles = ['01-complete-question.txt', '02-answer-ancillary-header.txt', '03-supported-dates.txt', '04-direct-reply-headers.txt', 'README.txt'];
    foreach ($templateFiles as $file) {
        $bytes = (string) file_get_contents($project.'/tests/Fixtures/discussion-repair-templates/'.$file);
        $writeArtifact($root.'/templates/'.$file, $bytes); $proof['artifact_hashes'][$file] = hash('sha256', $bytes);
    }
    $writeArtifact($root.'/template-verification.json', json_encode($proof, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

    $stage = 'protected_source_mapping';
    $scanLock = fopen($state.'/scan.lock', 'r+b');
    if (! is_resource($scanLock) || ! flock($scanLock, LOCK_SH | LOCK_NB)) { qvFail('E_REPAIR_SCAN_BUSY'); }
    $key = (string) file_get_contents($state.'/private.key');
    $scan = json_decode((string) file_get_contents($state.'/scan-state.json'), true, 64, JSON_THROW_ON_ERROR);
    $validation = qvRepairDecrypt((string) file_get_contents($state.'/unit-validation.enc'), $key);
    if (($scan['root_key'] ?? null) !== hash_hmac('sha256', strtolower($source), $key)
        || ($scan['parser'] ?? null) !== ProvisionalTextParser::VERSION || ($validation['parser'] ?? null) !== ProvisionalTextParser::VERSION
        || ($validation['version'] ?? null) !== QuestionUnitEligibility::VERSION || ($validation['profile_hash'] ?? null) !== $profile->hash) { qvFail('E_REPAIR_STAGING_VERSION'); }
    $allUnits = []; $byFile = []; $sourceHashes = [];
    foreach ($scan['files'] as $sourceKey => $saved) {
        if (preg_match('/^[a-f0-9]{64}$/D', $sourceKey) !== 1 || preg_match('/^payload-[a-f0-9]{64}\.enc$/D', $saved['payload'] ?? '') !== 1) { qvFail('E_REPAIR_STAGING'); }
        $payloadPath = $state.'/'.$saved['payload'];
        if (is_link($payloadPath)) { qvFail('E_REPAIR_BOUNDARY'); }
        $payload = qvRepairDecrypt((string) file_get_contents($payloadPath), $key);
        $relative = $payload['relative'] ?? null;
        if (! is_string($relative) || hash_hmac('sha256', $relative, $key) !== $sourceKey
            || preg_match('~(?:^|[\\\\/])\\.\\.(?:[\\\\/]|$)~', $relative) === 1) { qvFail('E_REPAIR_SOURCE_IDENTITY'); }
        $sourcePath = realpath($source.'/'.$relative);
        if (! is_string($sourcePath) || ! qvInside($sourcePath, $source) || is_link($source.'/'.$relative)
            || hash_file('sha256', $sourcePath) !== $saved['sha256'] || hash('sha256', $payload['original_bytes']) !== $saved['sha256']
            || ($scan['accepted_source_versions'][$sourceKey] ?? null) !== $saved['sha256']) { qvFail('E_REPAIR_SOURCE_CHANGED'); }
        $sourceHashes[$sourcePath] = $saved['sha256'];
        $analysis = (new ProvisionalTextParser())->parse($payload['original_bytes']);
        if ($analysis !== $payload['analysis']) { qvFail('E_REPAIR_ANALYSIS_CHANGED'); }
        $byFile[$sourceKey] = ['original_source_key' => $sourceKey, 'original_sha256' => $saved['sha256'], 'private_source_locator' => $relative,
            'units' => [], 'outside_regions' => [], 'original_file_completely_accounted_for' => false];
        foreach ($analysis['outside'] ?? [] as $region) {
            $byFile[$sourceKey]['outside_regions'][] = ['line' => (int) $region['line'], 'raw_sha256' => hash('sha256', $region['raw']),
                'disposition' => 'pending_owner_coverage_review'];
        }
        foreach ($analysis['units'] as $index => $unit) {
            $eligibility = (new QuestionUnitEligibility())->evaluate($unit, $analysis, $sourceKey, $saved['sha256'], $index + 1, $profile->hash);
            $id = $eligibility['source_record_key'];
            if (($validation['units'][$id] ?? null) !== $eligibility || isset($allUnits[$id])) { qvFail('E_REPAIR_ELIGIBILITY_CHANGED'); }
            foreach ($eligibility['reasons'] as $code) { qvRepairDescription($code); }
            $mapping = ['original_unit_id' => $id, 'original_source_key' => $sourceKey, 'original_sha256' => $saved['sha256'],
                'original_unit_fingerprint' => $eligibility['unit_fingerprint'], 'private_source_locator' => $relative,
                'original_occurrence' => $index + 1, 'original_line_start' => $unit['line'], 'original_line_end' => $unit['line_end'],
                'original_byte_span' => $unit['source_byte_span'], 'boundary_status' => 'parser_candidate_requires_owner_confirmation',
                'corrected_relative_path' => 'U-'.$id.'.txt', 'corrected_sha256' => null, 'intended_formatting_changes' => [],
                'hold_categories' => $eligibility['reasons'], 'status' => 'pending_owner_repair',
                'substantive_comparison' => 'not_evaluated_no_corrected_copy', 'original_provenance_payload' => $saved['payload'],
                'unassigned_regions' => array_map(static fn (array $r): array => ['line' => (int) $r['line'], 'raw_sha256' => hash('sha256', $r['raw']),
                    'disposition' => 'pending_owner_coverage_review'], $unit['unassigned'] ?? [])];
            $byFile[$sourceKey]['units'][] = $mapping;
            $allUnits[$id] = ['unit' => $unit, 'eligibility' => $eligibility, 'mapping' => $mapping];
        }
    }
    if (count($allUnits) !== count($validation['units']) || count($allUnits) !== 239) { qvFail('E_REPAIR_UNIT_RECONCILIATION'); }

    $stage = 'readonly_existing_receipts';
    $loaded = qvLoadConfig($project); $cfg = $loaded['connection'];
    $container = new Container(); Container::setInstance($container); Facade::setFacadeApplication($container);
    $capsule = new Manager($container); $capsule->addConnection($cfg, 'mysql');
    $container['config']['database.default'] = 'mysql'; $container->instance('db', $capsule->getDatabaseManager());
    $connection = $capsule->getConnection(); $connection->disableQueryLog(); $connection->unsetEventDispatcher();
    if ($connection->selectOne('SELECT DATABASE() AS selected_db')->selected_db !== $cfg['database']) { qvFail('E_REPAIR_TARGET'); }
    $connection->statement('SET TRANSACTION READ ONLY'); $connection->beginTransaction();
    $receipts = $connection->table('discussion_import_units')->get();
    $originalBatch = '3bfdbd78-8fbe-4abe-843a-85fcd92fb449';
    $writer = new HistoricalDiscussionWriter();
    $service = new LocalDiscussionImport(new PrivateStructuralScan(), $writer);
    $normalize = new ReflectionMethod(LocalDiscussionImport::class, 'normalizeUnit');
    $imported = []; $held = []; $verified = $changed = 0; $seenReceipts = [];
    $baseUrl = rtrim((string) ($loaded['cached']['app']['url'] ?? ''), '/');
    $parts = parse_url($baseUrl);
    if (! is_array($parts) || ! in_array(strtolower($parts['host'] ?? ''), ['localhost', '127.0.0.1', '::1'], true)
        || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true) || isset($parts['user']) || isset($parts['query']) || isset($parts['fragment'])) { qvFail('E_REPAIR_LOCAL_URL'); }
    foreach ($receipts as $receipt) {
        $id = $receipt->source_unit_key; $entry = $allUnits[$id] ?? null;
        if (! is_array($entry) || isset($seenReceipts[$id]) || $receipt->batch_id !== $originalBatch || $receipt->status !== 'imported'
            || $receipt->source_sha256 !== $entry['eligibility']['source_sha256'] || $receipt->unit_fingerprint !== $entry['eligibility']['unit_fingerprint']
            || $entry['eligibility']['status'] !== 'source_validated' || $receipt->question_id === null) { qvFail('E_REPAIR_RECEIPT_IDENTITY'); }
        $seenReceipts[$id] = true;
        $question = $connection->table('questions')->where('id', $receipt->question_id)->first(['id', 'title']);
        if (! is_object($question)) { qvFail('E_REPAIR_IMPORTED_TARGET_MISSING'); }
        $matches = $writer->targetStillMatches($normalize->invoke($service, $entry['unit']), $entry['eligibility'], $receipt, false);
        $verified += $matches ? 1 : 0; $changed += $matches ? 0 : 1;
        $imported[] = ['unit_id' => $id, 'title' => $question->title, 'question_id' => (int) $question->id,
            'url' => $baseUrl.'/home?section=question&id='.(int) $question->id, 'status' => $matches ? 'verified-existing' : 'imported',
            'verification' => $matches ? 'source_mapping_matches' : 'owner_review_required_target_changed_preserved'];
    }
    foreach ($allUnits as $id => $entry) {
        if (isset($seenReceipts[$id])) { continue; }
        if ($entry['eligibility']['status'] !== 'held') { qvFail('E_REPAIR_VALIDATED_RECEIPT_MISSING'); }
        $map = $entry['mapping'];
        $held[] = ['unit_id' => $id, 'title' => qvRepairReliableTitle($entry['unit'], $entry['eligibility']['reasons']),
            'locator' => $map['private_source_locator'].' | occurrence '.$map['original_occurrence'].' | lines '.$map['original_line_start'].'-'.$map['original_line_end'],
            'reasons' => $entry['eligibility']['reasons'], 'mapping' => $map];
    }
    if (count($imported) !== 133 || count($held) !== 106) { qvFail('E_REPAIR_RECEIPT_RECONCILIATION'); }
    $connection->rollBack();
    foreach ($sourceHashes as $path => $hash) { if (hash_file('sha256', $path) !== $hash) { qvFail('E_REPAIR_SOURCE_CHANGED'); } }
    $matrix = (new EligibilityBlockerReport())->aggregate(array_column($allUnits, 'eligibility'));
    $categories = []; foreach ($matrix['rows'] as $row) { if ($row['distinct_units'] > 0) { $categories[$row['code']] = $row['distinct_units']; } }

    $stage = 'owner_artifacts';
    $statusPath = $root.'/QUESVI-QUESTION-IMPORT-STATUS.txt'; $guidePath = $root.'/QUESVI-HELD-DISCUSSION-REPAIR-GUIDE.txt';
    $text = "QUESVI QUESTION IMPORT STATUS\nOwner-only local report. Do not paste its private contents into AI chat.\n"
        ."Snapshot: ".gmdate('c')."\nImported questions: ".count($imported)."\nHeld questions: ".count($held)
        ."\nVerified existing mappings: ".$verified."\nChanged targets preserved for owner review: ".$changed
        ."\nThis preparation performed no database writes or new imports. Earlier report snapshots are retained in history.\n\nIMPORTED QUESTIONS\n\n";
    foreach ($imported as $entry) { $text .= qvRepairOwnerEntry($entry); }
    $text .= "NOT IMPORTED\n\n"; foreach ($held as $entry) { $text .= qvRepairOwnerEntry($entry); }
    $writeArtifact($statusPath, $text); $writeArtifact($cycle.'/QUESVI-QUESTION-IMPORT-STATUS.txt', $text);
    $guide = qvDiscussionRepairGuideContent()."\n\nPROTECTED LOCAL PATHS\nStatus report: ".$statusPath."\nRepair input: ".$input
        ."\nVerified fabricated templates: ".$root."/templates\nAssociation manifest: ".$root."/QUESVI-REPAIR-MANIFEST.json"
        ."\nBoundary suggestions: ".$root."/QUESVI-FILE-BOUNDARY-REPAIR-SUGGESTIONS.json\n";
    $writeArtifact($guidePath, $guide);
    $manifest = ['version' => 1, 'parser_version' => ProvisionalTextParser::VERSION, 'profile_hash' => $profile->hash,
        'originals_read_only' => true, 'repair_input_directory' => $input, 'guarded_identity_binding_required_before_import' => true,
        'already_imported_unit_ids' => array_keys($seenReceipts), 'held_units' => array_column($held, 'mapping'), 'database_writes' => 0];
    $writeArtifact($root.'/QUESVI-REPAIR-MANIFEST.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    $boundaryFiles = array_values(array_filter($byFile, static fn (array $file): bool => count(array_filter($file['units'],
        static fn (array $unit): bool => in_array('E_FILE_BOUNDARY_OR_COVERAGE_UNRESOLVED', $unit['hold_categories'], true))) > 0));
    $writeArtifact($root.'/QUESVI-FILE-BOUNDARY-REPAIR-SUGGESTIONS.json', json_encode(['version' => 1,
        'automatic_splitting_authorized' => false, 'files' => $boundaryFiles], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    $safe = ['report_path' => $statusPath, 'guide_path' => $guidePath, 'templates_path' => $root.'/templates', 'repair_input_path' => $input,
        'imported_question_count' => count($imported), 'held_question_count' => count($held), 'aggregate_hold_categories' => $categories];
    $writeArtifact($cycle.'/aggregate-result.json', json_encode($safe, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    $emit($safe);
} catch (Throwable $failure) {
    $emit(['status' => 'repair_preparation_stopped', 'code' => $failure instanceof QuesviBackupFailure ? $failure->safeCode : 'E_REPAIR_PREPARATION', 'stage' => $stage]);
    exit(1);
} finally {
    if ($connection !== null && $connection->transactionLevel() > 0) { try { $connection->rollBack(); } catch (Throwable) {} }
    foreach ([$scanLock, $prepLock] as $lock) { if (is_resource($lock)) { flock($lock, LOCK_UN); fclose($lock); } }
    restore_error_handler();
}
