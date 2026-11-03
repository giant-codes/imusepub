<?php

declare(strict_types=1);

/** Refresh only the code/media archive after a verified, unchanged database restore. */
define('QUESVI_BACKUP_LIBRARY_ONLY', true);
require __DIR__.'/discussion-import-backup-restore.php';

$stage = 'arguments';
$batch = $zipPath = $zipName = null;
$lock = null;
$failed = false;
$files = $tables = 0;
$receiptsUpdated = false;

try {
    if (PHP_SAPI !== 'cli' || PHP_OS_FAMILY !== 'Windows' || ($argc ?? 0) !== 1) {
        qvFail('E_CODE_REFRESH_ARGUMENTS');
    }
    foreach (['pdo_mysql', 'openssl', 'zip'] as $extension) {
        if (! extension_loaded($extension)) { qvFail('E_RUNTIME_DEPENDENCY'); }
    }
    $project = realpath(dirname(__DIR__));
    if (! is_string($project) || strtolower(qvNormal($project)) !== strtolower(QUESVI_PROJECT_ROOT)) {
        qvFail('E_PROJECT_BOUNDARY');
    }
    require $project.'/vendor/autoload.php';

    $stage = 'private_preflight';
    $sid = qvCurrentSid();
    $privateRoot = realpath(QUESVI_BACKUP_ROOT);
    if (! is_string($privateRoot) || strtolower(qvNormal($privateRoot)) !== strtolower(QUESVI_BACKUP_ROOT)
        || is_link(QUESVI_BACKUP_ROOT)) { qvFail('E_PRIVATE_BOUNDARY'); }
    $privateRoot = qvNormal($privateRoot);
    $latestPath = $privateRoot.'/latest-target.json';
    if (! is_file($latestPath) || is_link($latestPath)) { qvFail('E_PRIVATE_BOUNDARY'); }
    qvRestrictAcl($latestPath, $sid, false);
    $savedBytes = file_get_contents($latestPath);
    if (! is_string($savedBytes)) { qvFail('E_CODE_REFRESH_RECEIPT'); }
    $saved = json_decode($savedBytes, true, 64, JSON_THROW_ON_ERROR);
    if (! is_array($saved) || ($saved['status'] ?? null) !== 'backup_restore_verified'
        || preg_match('/^B-[a-f0-9]{24}$/D', (string) ($saved['backup_id'] ?? '')) !== 1
        || ($saved['clone_database'] ?? null) !== 'quesvi_import_rehearsal_311eb8477d296e33') {
        qvFail('E_CODE_REFRESH_RECEIPT');
    }
    foreach (['backup_verified', 'isolated_restore_verified', 'source_integrity_verified',
        'code_media_verified', 'private_temporary_files_removed'] as $flag) {
        if (($saved[$flag] ?? false) !== true) { qvFail('E_CODE_REFRESH_VERIFIED_BACKUP_REQUIRED'); }
    }
    $expectedBatch = $privateRoot.'/backups/'.$saved['backup_id'];
    $resolvedBatch = realpath((string) ($saved['backup_directory'] ?? ''));
    if (! is_string($resolvedBatch) || strtolower(qvNormal($resolvedBatch)) !== strtolower(qvNormal($expectedBatch))
        || ! qvInside($resolvedBatch, $privateRoot.'/backups') || is_link($expectedBatch)) {
        qvFail('E_PRIVATE_BOUNDARY');
    }
    $batch = qvNormal($resolvedBatch);
    qvRestrictAcl($batch, $sid, true);
    $lockPath = $batch.'/resume.lock';
    if (is_link($lockPath) || (file_exists($lockPath) && ! is_file($lockPath))) {
        qvFail('E_PRIVATE_BOUNDARY');
    }
    $lock = fopen($lockPath, 'c+b');
    if (! is_resource($lock) || ! flock($lock, LOCK_EX | LOCK_NB)) { qvFail('E_CODE_REFRESH_BUSY'); }
    $batchReceiptPath = $batch.'/backup-result.json';
    if (! is_file($batchReceiptPath) || is_link($batchReceiptPath)) { qvFail('E_PRIVATE_BOUNDARY'); }
    qvRestrictAcl($batchReceiptPath, $sid, false);
    if (file_get_contents($latestPath) !== $savedBytes || file_get_contents($batchReceiptPath) !== $savedBytes) {
        qvFail('E_CODE_REFRESH_RECEIPT_CHANGED');
    }

    $stage = 'configuration';
    $loaded = qvLoadConfig($project);
    $connection = $loaded['connection'];
    if (($saved['source_config_fingerprint'] ?? null) !== $loaded['fingerprint']
        || ($saved['source_config_file_hash'] ?? null) !== $loaded['config_file_hash']
        || $connection['database'] === $saved['clone_database']) { qvFail('E_CONFIG_CHANGED'); }

    $stage = 'existing_database_backup';
    $paths = [];
    foreach (['key' => $batch.'/backup.key',
        'database' => $saved['database_archive_path'] ?? $batch.'/database.qenc',
        'integrity' => $saved['source_db_integrity_path'] ?? $batch.'/source-db-integrity.json',
        'previous_project' => $saved['project_archive_path'] ?? $batch.'/project-media.qenc'] as $role => $candidate) {
        if (! is_string($candidate) || is_link($candidate)) { qvFail('E_PRIVATE_BOUNDARY'); }
        $resolved = realpath($candidate);
        if (! is_string($resolved) || ! is_file($resolved) || qvNormal(dirname($resolved)) !== $batch) {
            qvFail('E_PRIVATE_BOUNDARY');
        }
        qvRestrictAcl($resolved, $sid, false);
        $paths[$role] = qvNormal($resolved);
    }
    $key = file_get_contents($paths['key']);
    if (! is_string($key) || strlen($key) !== 32) { qvFail('E_PRIVATE_KEY'); }
    if (hash_file('sha256', $paths['database']) !== ($saved['database_dump_encrypted_sha256'] ?? null)
        || hash_file('sha256', $paths['previous_project']) !== ($saved['project_archive_encrypted_sha256'] ?? null)) {
        qvFail('E_CODE_REFRESH_ARCHIVE_CHANGED');
    }
    $databaseSummary = qvDecrypt($paths['database'], $key, 'database');
    if (($databaseSummary['sha256'] ?? null) !== ($saved['database_dump_plain_sha256'] ?? null)
        || ($databaseSummary['bytes'] ?? null) !== ($saved['database_dump_bytes'] ?? null)) {
        qvFail('E_BACKUP_AUTHENTICATION');
    }
    $savedSnapshot = json_decode((string) file_get_contents($paths['integrity']), true, 64, JSON_THROW_ON_ERROR);
    if (! is_array($savedSnapshot) || $savedSnapshot === []) { qvFail('E_CODE_REFRESH_SOURCE_SNAPSHOT'); }

    $stage = 'source_preflight';
    $source = qvConnect($connection);
    if ($source->query('SELECT DATABASE()')->fetchColumn() !== $connection['database']
        || qvSnapshot($source, $connection['database']) !== $savedSnapshot) { qvFail('E_SOURCE_CHANGED'); }
    $tables = count($savedSnapshot);
    $version = 'V-'.bin2hex(random_bytes(12));
    $priorLatestPath = $batch.'/receipt-latest-before-code-'.$version.'.json';
    $priorBatchPath = $batch.'/receipt-batch-before-code-'.$version.'.json';
    qvPrivateWrite($priorLatestPath, $savedBytes);
    qvPrivateWrite($priorBatchPath, $savedBytes);
    $projectPath = $batch.'/project-media-code-'.$version.'.qenc';
    $inventoryPath = $batch.'/project-inventory-code-'.$version.'.json';
    $zipName = 'project-media-code-'.$version.'.tmp.zip';
    $zipPath = $batch.'/'.$zipName;
    foreach ([$projectPath, $inventoryPath, $zipPath] as $newPath) {
        if (file_exists($newPath) || is_link($newPath)) { qvFail('E_EXISTING_TEMPORARY_FILE'); }
    }

    $stage = 'fresh_code_media_backup';
    $archive = qvArchiveProject($project, $zipPath, $projectPath, $key);
    qvCleanupExact($zipPath, $batch, $zipName);
    $zipPath = null;
    qvPrivateWrite($inventoryPath, json_encode($archive['inventory'], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    $files = $archive['file_count'];
    if (qvSnapshot($source, $connection['database']) !== $savedSnapshot
        || qvLoadConfig($project)['config_file_hash'] !== $loaded['config_file_hash']
        || hash_file('sha256', $paths['database']) !== $saved['database_dump_encrypted_sha256']) {
        qvFail('E_SOURCE_CHANGED');
    }

    $stage = 'receipt_update';
    if (file_get_contents($latestPath) !== $savedBytes || file_get_contents($batchReceiptPath) !== $savedBytes) {
        qvFail('E_CODE_REFRESH_RECEIPT_CHANGED');
    }
    $history = $saved['archive_history'] ?? [];
    if (! is_array($history)) { qvFail('E_CODE_REFRESH_RECEIPT'); }
    $history[] = ['operation' => 'code_media_refresh', 'latest_receipt_path' => $priorLatestPath,
        'batch_receipt_path' => $priorBatchPath, 'project_archive_path' => $paths['previous_project'],
        'project_inventory_path' => $saved['project_inventory_path'] ?? $batch.'/project-inventory.json',
        'project_inventory_sha256' => $saved['project_inventory_sha256'] ?? null,
        'project_archive_plain_sha256' => $saved['project_archive_plain_sha256'] ?? null,
        'project_archive_encrypted_sha256' => $saved['project_archive_encrypted_sha256'] ?? null,
        'project_files' => $saved['project_files'] ?? null,
        'backup_verified' => true, 'code_media_verified' => true, 'isolated_restore_verified' => true];
    $manifest = array_replace($saved, ['project_archive_path' => $projectPath,
        'project_inventory_path' => $inventoryPath, 'project_inventory_sha256' => $archive['inventory_sha256'],
        'project_archive_plain_sha256' => $archive['archive']['sha256'],
        'project_archive_encrypted_sha256' => hash_file('sha256', $projectPath),
        'project_files' => $files, 'archive_history' => $history]);
    qvManifest($privateRoot, $batch, $manifest, $sid);
    $expectedBytes = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    if (file_get_contents($latestPath) !== $expectedBytes || file_get_contents($batchReceiptPath) !== $expectedBytes) {
        qvFail('E_CODE_REFRESH_RECEIPT_WRITE');
    }
    $receiptsUpdated = true;
} catch (Throwable $failure) {
    $failed = true;
    $code = $failure instanceof QuesviBackupFailure ? $failure->safeCode : 'E_CODE_REFRESH_FAILED';
} finally {
    try {
        if (is_string($zipName)) { qvCleanupExact($zipPath, $batch, $zipName); }
    } catch (Throwable) {
        $failed = true; $code = 'E_CODE_REFRESH_CLEANUP_FAILED'; $stage = 'private_cleanup';
    }
    if (is_resource($lock)) { flock($lock, LOCK_UN); fclose($lock); }
    restore_error_handler();
}

$output = ['status' => $failed ? 'code_media_refresh_failed' : 'code_media_backup_refreshed',
    'files' => $files, 'tables' => $tables, 'receipts_updated' => $receiptsUpdated,
    'database_writes' => 0, 'restores_executed' => 0, 'source_files_modified' => 0];
if ($failed) { $output['stage'] = $stage; $output['code'] = $code; }
echo json_encode($output, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).PHP_EOL;
exit($failed ? 1 : 0);
