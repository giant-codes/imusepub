<?php

declare(strict_types=1);

/** Requires owner confirmation plus the supported runtime approval before execution. */
define('QUESVI_BACKUP_LIBRARY_ONLY', true);
require __DIR__.'/discussion-import-backup-restore.php';

function qvResumeEmptyTarget(PDO $target, string $clone): array
{
    if ($target->query('SELECT DATABASE()')->fetchColumn() !== $clone) { qvFail('E_CLONE_IDENTITY'); }
    $schema = $target->prepare('SELECT DEFAULT_CHARACTER_SET_NAME, DEFAULT_COLLATION_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME=?');
    $schema->execute([$clone]); $charset = $schema->fetch(PDO::FETCH_ASSOC);
    if (! is_array($charset)) { qvFail('E_EMPTY_TARGET_REQUIRED'); }
    foreach (['TABLES' => 'TABLE_SCHEMA', 'ROUTINES' => 'ROUTINE_SCHEMA', 'TRIGGERS' => 'TRIGGER_SCHEMA', 'EVENTS' => 'EVENT_SCHEMA'] as $table => $column) {
        $count = $target->prepare('SELECT COUNT(*) FROM information_schema.'.$table.' WHERE '.$column.'=?');
        $count->execute([$clone]);
        if ((int) $count->fetchColumn() !== 0) { qvFail('E_EMPTY_TARGET_REQUIRED'); }
    }
    return $charset;
}

$stage = 'owner_confirmation'; $backupId = $version = $batch = $sid = $options = $temporarySql = $zipPath = null;
$lock = null; $mayWriteReceipt = false; $failed = false;
$manifest = ['schema_version' => 1, 'status' => 'incomplete', 'backup_verified' => false,
    'isolated_restore_verified' => false, 'source_integrity_verified' => false, 'code_media_verified' => false,
    'source_tables' => 0, 'project_files' => 0, 'clone_retained' => false, 'source_database_mutated' => false,
    'migrations_executed' => 0, 'schema_created' => false];
try {
    // No configuration, receipt, or database is read before this explicit intent guard.
    if (PHP_SAPI !== 'cli' || PHP_OS_FAMILY !== 'Windows' || ($argc ?? 0) !== 2
        || ($argv[1] ?? '') !== '--owner-confirmed-empty-target') { qvFail('E_OWNER_CONFIRMATION_REQUIRED'); }
    foreach (['pdo_mysql', 'openssl', 'zip'] as $extension) { if (! extension_loaded($extension)) { qvFail('E_RUNTIME_DEPENDENCY'); } }
    $project = realpath(dirname(__DIR__));
    if (! is_string($project) || strtolower(qvNormal($project)) !== strtolower(QUESVI_PROJECT_ROOT)) { qvFail('E_PROJECT_BOUNDARY'); }
    require $project.'/vendor/autoload.php';
    if (! is_file(QUESVI_DUMP_BINARY) || ! is_file(QUESVI_MYSQL_BINARY)) { qvFail('E_RUNTIME_DEPENDENCY'); }

    $stage = 'private_preflight'; $sid = qvCurrentSid(); $privateRoot = realpath(QUESVI_BACKUP_ROOT);
    if (! is_string($privateRoot) || strtolower(qvNormal($privateRoot)) !== strtolower(QUESVI_BACKUP_ROOT)
        || is_link(QUESVI_BACKUP_ROOT)) { qvFail('E_PRIVATE_BOUNDARY'); }
    $latest = $privateRoot.'/latest-target.json';
    if (! is_file($latest) || is_link($latest)) { qvFail('E_PRIVATE_BOUNDARY'); }
    qvRestrictAcl($latest, $sid, false);
    $savedReceiptBytes = file_get_contents($latest);
    if (! is_string($savedReceiptBytes)) { qvFail('E_RESUME_RECEIPT'); }
    $saved = json_decode($savedReceiptBytes, true, 64, JSON_THROW_ON_ERROR);
    $priorVerified = is_array($saved) && ($saved['backup_verified'] ?? false) === true && ($saved['code_media_verified'] ?? false) === true;
    if (is_array($saved) && is_array($saved['archive_history'] ?? null)) {
        foreach ($saved['archive_history'] as $prior) {
            if (is_array($prior) && ($prior['backup_verified'] ?? false) === true && ($prior['code_media_verified'] ?? false) === true) { $priorVerified = true; }
        }
    }
    if (! is_array($saved) || preg_match('/^B-[a-f0-9]{24}$/D', (string) ($saved['backup_id'] ?? '')) !== 1
        || preg_match('/^quesvi_import_rehearsal_[a-f0-9]{16}$/D', (string) ($saved['clone_database'] ?? '')) !== 1
        || ! $priorVerified
        || preg_match('/^[a-f0-9]{64}$/D', (string) ($saved['source_config_fingerprint'] ?? '')) !== 1) { qvFail('E_RESUME_RECEIPT'); }
    $backupId = $saved['backup_id']; $clone = $saved['clone_database'];
    $expectedBatch = $privateRoot.'/backups/'.$backupId; $batchResolved = realpath((string) ($saved['backup_directory'] ?? ''));
    if (! is_string($batchResolved) || strtolower(qvNormal($batchResolved)) !== strtolower(qvNormal($expectedBatch))
        || ! qvInside($batchResolved, $privateRoot.'/backups') || is_link($expectedBatch)) { qvFail('E_PRIVATE_BOUNDARY'); }
    $batch = qvNormal($batchResolved); qvRestrictAcl($batch, $sid, true);
    if (is_link($batch.'/resume.lock') || (file_exists($batch.'/resume.lock') && ! is_file($batch.'/resume.lock'))) { qvFail('E_PRIVATE_BOUNDARY'); }
    $lock = fopen($batch.'/resume.lock', 'c+b');
    if (! is_resource($lock) || ! flock($lock, LOCK_EX | LOCK_NB)) { qvFail('E_RESUME_BUSY'); }
    if (file_get_contents($latest) !== $savedReceiptBytes) { qvFail('E_RESUME_RECEIPT_CHANGED'); }
    // Keep exact originals before qvManifest can update either existing receipt.
    $receiptSuffix = bin2hex(random_bytes(12));
    $priorLatestPath = $batch.'/receipt-latest-before-'.$receiptSuffix.'.json';
    $priorBatchPath = $batch.'/receipt-batch-before-'.$receiptSuffix.'.json';
    $originalBatchReceipt = $batch.'/backup-result.json';
    if (! is_file($originalBatchReceipt) || is_link($originalBatchReceipt)) { qvFail('E_RESUME_RECEIPT'); }
    $originalBatchReceiptBytes = file_get_contents($originalBatchReceipt);
    if (! is_string($originalBatchReceiptBytes)) { qvFail('E_RESUME_RECEIPT'); }
    qvPrivateWrite($priorLatestPath, $savedReceiptBytes);
    qvPrivateWrite($priorBatchPath, $originalBatchReceiptBytes);
    $mayWriteReceipt = true;
    // Preserve the recovery locator and original archive evidence on any preflight failure.
    $manifest = array_merge($saved, ['status' => 'resume_preflight', 'isolated_restore_verified' => false,
        'schema_created' => false, 'migrations_executed' => 0, 'source_database_mutated' => false,
        'previous_latest_receipt_path' => $priorLatestPath, 'previous_batch_receipt_path' => $priorBatchPath]);
    unset($manifest['stage'], $manifest['code'], $manifest['primary_stage'], $manifest['primary_code'], $manifest['completed_at']);
    foreach (['client-options.cnf', 'temporary.sql', 'project-media.tmp.zip'] as $temporaryName) {
        if (file_exists($batch.'/'.$temporaryName) || is_link($batch.'/'.$temporaryName)) { qvFail('E_EXISTING_TEMPORARY_FILE'); }
    }
    $keyPath = $batch.'/backup.key';
    if (! is_file($keyPath) || is_link($keyPath)) { qvFail('E_PRIVATE_BOUNDARY'); }
    qvRestrictAcl($keyPath, $sid, false); $key = file_get_contents($keyPath);
    if (! is_string($key) || strlen($key) !== 32) { qvFail('E_PRIVATE_KEY'); }

    $stage = 'configuration'; $loaded = qvLoadConfig($project); $connection = $loaded['connection'];
    if (! hash_equals($saved['source_config_fingerprint'], $loaded['fingerprint'])
        || ! hash_equals((string) ($saved['source_config_file_hash'] ?? ''), (string) $loaded['config_file_hash'])
        || $clone === $connection['database']) { qvFail('E_CONFIG_CHANGED'); }
    $version = 'V-'.bin2hex(random_bytes(12));
    $dumpPath = $batch.'/database-'.$version.'.qenc';
    $projectPath = $batch.'/project-media-'.$version.'.qenc';
    $integrityPath = $batch.'/source-db-integrity-'.$version.'.json';
    $inventoryPath = $batch.'/project-inventory-'.$version.'.json';
    $configPath = $batch.'/isolated-config-'.$version.'.php';
    $history = $saved['archive_history'] ?? [];
    if (! is_array($history)) { qvFail('E_RESUME_RECEIPT'); }
    $history[] = ['database_archive_path' => $saved['database_archive_path'] ?? $batch.'/database.qenc',
        'project_archive_path' => $saved['project_archive_path'] ?? $batch.'/project-media.qenc',
        'source_db_integrity_path' => $saved['source_db_integrity_path'] ?? $batch.'/source-db-integrity.json',
        'backup_verified' => $saved['backup_verified'] ?? false, 'code_media_verified' => $saved['code_media_verified'] ?? false,
        'database_dump_plain_sha256' => $saved['database_dump_plain_sha256'] ?? null,
        'project_archive_plain_sha256' => $saved['project_archive_plain_sha256'] ?? null,
        'status' => $saved['status'] ?? null, 'stage' => $saved['stage'] ?? null, 'code' => $saved['code'] ?? null,
        'latest_receipt_path' => $priorLatestPath, 'batch_receipt_path' => $priorBatchPath];
    $manifest = array_merge($manifest, ['backup_id' => $backupId, 'backup_directory' => $batch, 'clone_database' => $clone,
        'source_config_fingerprint' => $loaded['fingerprint'], 'source_config_file_hash' => $loaded['config_file_hash'],
        'resume_version' => $version, 'archive_history' => $history,
        'database_archive_path' => $dumpPath, 'project_archive_path' => $projectPath,
        'source_db_integrity_path' => $integrityPath, 'project_inventory_path' => $inventoryPath,
        'backup_verified' => false, 'source_integrity_verified' => false, 'code_media_verified' => false,
        'source_tables' => 0, 'project_files' => 0]);
    $options = $batch.'/client-options.cnf'; $temporarySql = $batch.'/temporary.sql'; $zipPath = $batch.'/project-media.tmp.zip';
    qvPrivateWrite($options, qvClientOptions($connection));

    $stage = 'empty_target_preflight';
    $target = qvConnect($connection, $clone); $targetCharset = qvResumeEmptyTarget($target, $clone);
    $manifest['clone_retained'] = true; $manifest['empty_target_verified'] = true;
    $stage = 'source_preflight'; $source = qvConnect($connection);
    if ($source->query('SELECT DATABASE()')->fetchColumn() !== $connection['database']) { qvFail('E_LOCAL_TARGET_POLICY'); }
    $before = qvSnapshot($source, $connection['database']); $manifest['source_tables'] = count($before);
    $migrations = $source->prepare('SELECT COUNT(*) FROM '.qvIdentifier($connection['database']).'.`migrations` WHERE `migration` IN (?, ?)');
    $migrations->execute(['2026_10_30_000000_add_private_discussion_import_support', '2026_10_30_001000_complete_historical_discussion_import']);
    if ((int) $migrations->fetchColumn() !== 0) { qvFail('E_IMPORT_MIGRATION_STATE_CHANGED'); }
    $manifest['import_migrations_unapplied'] = true;
    $charsetQuery = $source->prepare('SELECT DEFAULT_CHARACTER_SET_NAME, DEFAULT_COLLATION_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME=?');
    $charsetQuery->execute([$connection['database']]); $sourceCharset = $charsetQuery->fetch(PDO::FETCH_ASSOC);
    if (! is_array($sourceCharset) || $sourceCharset !== $targetCharset) { qvFail('E_TARGET_CHARSET_MISMATCH'); }
    qvManifest($privateRoot, $batch, $manifest, $sid);

    $stage = 'fresh_database_backup';
    $dump = qvDump($connection, $options, $dumpPath, $key, $temporarySql, true);
    if (qvSnapshot($source, $connection['database']) !== $before) { qvFail('E_SOURCE_CHANGED'); }
    $manifest['database_dump_plain_sha256'] = $dump['sha256'];
    $manifest['database_dump_encrypted_sha256'] = hash_file('sha256', $dumpPath); $manifest['database_dump_bytes'] = $dump['bytes'];
    $stage = 'fresh_code_media_backup';
    $archive = qvArchiveProject($project, $zipPath, $projectPath, $key);
    qvCleanupExact($zipPath, $batch, 'project-media.tmp.zip'); $zipPath = null;
    $manifest['project_files'] = $archive['file_count']; $manifest['project_inventory_sha256'] = $archive['inventory_sha256'];
    $manifest['project_archive_plain_sha256'] = $archive['archive']['sha256'];
    $manifest['project_archive_encrypted_sha256'] = hash_file('sha256', $projectPath);
    qvPrivateWrite($inventoryPath, json_encode($archive['inventory'], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    if (qvSnapshot($source, $connection['database']) !== $before
        || ! hash_equals((string) $loaded['config_file_hash'], (string) qvLoadConfig($project)['config_file_hash'])) { qvFail('E_SOURCE_CHANGED'); }
    qvPrivateWrite($integrityPath, json_encode($before, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    $manifest['backup_verified'] = true; $manifest['source_integrity_verified'] = true; $manifest['code_media_verified'] = true;
    qvManifest($privateRoot, $batch, $manifest, $sid);

    $stage = 'empty_target_recheck';
    if (qvResumeEmptyTarget($target, $clone) !== $sourceCharset) { qvFail('E_TARGET_CHARSET_MISMATCH'); }
    $stage = 'clone_restore'; qvRestore($clone, $options, $dumpPath, $key, $temporarySql);
    $stage = 'clone_verification';
    if (qvSnapshot($target, $clone) !== $before) { qvFail('E_RESTORE_MISMATCH'); }
    $manifest['isolated_restore_verified'] = true;
    $stage = 'isolated_configuration';
    $isolationRoot = $batch.'/isolation-'.$version; qvPrivateDirectory($isolationRoot, $batch, $sid);
    $isolatedConfig = qvIsolatedConfig($loaded['cached'], $connection, $clone, $isolationRoot);
    qvPrivateWrite($configPath, "<?php\nreturn ".var_export($isolatedConfig, true).";\n");
    $manifest['isolated_config_cache'] = $configPath; $manifest['isolated_config_sha256'] = hash_file('sha256', $configPath);
    $manifest['status'] = 'backup_restore_verified'; $manifest['completed_at'] = gmdate('c');
    qvManifest($privateRoot, $batch, $manifest, $sid);
} catch (Throwable $failure) {
    $failed = true; $manifest['status'] = 'failed'; $manifest['stage'] = $stage;
    $manifest['code'] = $failure instanceof QuesviBackupFailure ? $failure->safeCode
        : ($failure instanceof PDOException ? match((int)($failure->errorInfo[1]??0)) {
            1044,1045=>'E_REQUESTED_CLONE_ACCESS_DENIED',1049=>'E_REQUESTED_CLONE_MISSING',default=>'E_RESUME_RESTORE_FAILED'} : 'E_RESUME_RESTORE_FAILED');
    $manifest['primary_stage'] = $stage; $manifest['primary_code'] = $manifest['code'];
    if ($mayWriteReceipt && is_string($batch) && is_string($sid)) {
        try { qvManifest(QUESVI_BACKUP_ROOT, $batch, $manifest, $sid); } catch (Throwable) { /* sanitized result only */ }
    }
} finally {
    try {
        qvCleanupExact($temporarySql, $batch, 'temporary.sql'); qvCleanupExact($options, $batch, 'client-options.cnf');
        qvCleanupExact($zipPath, $batch, 'project-media.tmp.zip');
        $manifest['private_temporary_files_removed'] = true;
        if ($mayWriteReceipt && is_string($batch) && is_string($sid)) { qvManifest(QUESVI_BACKUP_ROOT, $batch, $manifest, $sid); }
    } catch (Throwable) {
        $failed = true; $manifest['status'] = 'failed'; $manifest['stage'] = 'private_cleanup'; $manifest['code'] = 'E_CLEANUP_FAILED';
        if ($mayWriteReceipt && is_string($batch) && is_string($sid)) {
            try { qvManifest(QUESVI_BACKUP_ROOT, $batch, $manifest, $sid); } catch (Throwable) { /* sanitized result only */ }
        }
    }
    if (is_resource($lock)) { flock($lock, LOCK_UN); fclose($lock); }
    restore_error_handler();
}

$output = ['status' => $failed ? 'failed' : 'backup_restore_verified', 'backup_id' => $backupId, 'version_id' => $version,
    'backup_verified' => $manifest['backup_verified'], 'isolated_restore_verified' => $manifest['isolated_restore_verified'],
    'source_integrity_verified' => $manifest['source_integrity_verified'], 'code_media_verified' => $manifest['code_media_verified'],
    'tables' => $manifest['source_tables'], 'files' => $manifest['project_files'], 'clone_retained' => $manifest['clone_retained'],
    'source_database_mutated' => false, 'migrations_executed' => 0, 'schema_created' => false];
if ($failed) { $output['stage'] = $manifest['stage'] ?? $stage; $output['code'] = $manifest['code'] ?? 'E_RESUME_RESTORE_FAILED';
    $output['primary_stage'] = $manifest['primary_stage'] ?? $stage; $output['primary_code'] = $manifest['primary_code'] ?? $output['code']; }
fwrite(STDOUT, json_encode($output, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
exit($failed ? 1 : 0);
