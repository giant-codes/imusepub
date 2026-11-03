<?php

declare(strict_types=1);

// Reads only connection identity and schema metadata; NEVER executes the prepared grant.
define('QUESVI_BACKUP_LIBRARY_ONLY', true);
require __DIR__.'/discussion-import-backup-restore.php';

function qvGrantSqlLiteral(string $value): string
{
    // The generated admin session explicitly uses NO_BACKSLASH_ESCAPES.
    if (preg_match('/[\x00-\x1F\x7F]/', $value) === 1) { qvFail('E_GRANT_ACCOUNT'); }
    return "'".str_replace("'", "''", $value)."'";
}

function qvGrantSql(string $target, string $account, string $charset, string $collation): string
{
    if ($target !== 'quesvi_import_rehearsal_311eb8477d296e33'
        || preg_match('/^[a-z0-9_]+$/iD', $charset) !== 1
        || preg_match('/^[a-z0-9_]+$/iD', $collation) !== 1) { qvFail('E_GRANT_SCOPE'); }
    $at = strrpos($account, '@');
    if ($at === false || $at === 0 || $at === strlen($account)-1) { qvFail('E_GRANT_ACCOUNT'); }
    $user = substr($account, 0, $at); $host = substr($account, $at+1);
    // MariaDB database-level GRANT names are patterns: escape every underscore.
    $grantPattern = strtr($target, ['\\'=>'\\\\', '_'=>'\\_', '%'=>'\\%']);
    $grantee = qvGrantSqlLiteral($user).'@'.qvGrantSqlLiteral($host);
    return "-- Prepared for the existing authenticated Quesvi account. No new user/password.\n"
        ."SET @quesvi_previous_sql_mode = @@SESSION.sql_mode;\n"
        ."SET SESSION sql_mode = CONCAT_WS(',', NULLIF(@@SESSION.sql_mode, ''), 'NO_BACKSLASH_ESCAPES', 'NO_AUTO_CREATE_USER');\n"
        .'CREATE DATABASE IF NOT EXISTS '.qvIdentifier($target).' CHARACTER SET '.$charset.' COLLATE '.$collation.";\n"
        .'GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, REFERENCES, DROP, LOCK TABLES ON '
        .qvIdentifier($grantPattern).'.* TO '.$grantee.";\n"
        ."SET SESSION sql_mode = @quesvi_previous_sql_mode;\n";
}

if (defined('QUESVI_GRANT_LIBRARY_ONLY')) { return; }

try {
    if (PHP_SAPI !== 'cli' || $argc !== 1) { qvFail('E_GRANT_ARGUMENTS'); }
    require dirname(__DIR__).'/vendor/autoload.php';
    $loaded = qvLoadConfig(QUESVI_PROJECT_ROOT); $config = $loaded['connection'];
    $pdo = qvConnect($config);
    $account = (string) $pdo->query('SELECT CURRENT_USER()')->fetchColumn();
    $q = $pdo->prepare('SELECT DEFAULT_CHARACTER_SET_NAME, DEFAULT_COLLATION_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME=?');
    $q->execute([$config['database']]); $charset = $q->fetch(PDO::FETCH_ASSOC);
    if (! is_array($charset)) { qvFail('E_GRANT_SOURCE_METADATA'); }
    $receipt = json_decode((string) file_get_contents(QUESVI_BACKUP_ROOT.'/latest-target.json'), true, 64, JSON_THROW_ON_ERROR);
    $target = 'quesvi_import_rehearsal_311eb8477d296e33';
    if (($receipt['clone_database'] ?? null) !== $target) { qvFail('E_GRANT_SCOPE'); }
    $sql = qvGrantSql($target, $account, (string) $charset['DEFAULT_CHARACTER_SET_NAME'], (string) $charset['DEFAULT_COLLATION_NAME']);
    $directory = QUESVI_BACKUP_ROOT.'/grant-'.bin2hex(random_bytes(8));
    qvPrivateDirectory($directory, QUESVI_BACKUP_ROOT, qvCurrentSid());
    $sqlPath = $directory.'/grant.sql'; $optionsPath = $directory.'/endpoint.cnf';
    qvPrivateWrite($sqlPath, $sql);
    // Endpoint only. The administrator identity/password are supplied interactively.
    qvPrivateWrite($optionsPath, "[client]\nprotocol=tcp\nhost=".qvOptionValue((string)$config['host'])
        ."\nport=".(int)$config['port']."\ndefault-character-set=utf8mb4\n");
    echo json_encode(['status'=>'grant_prepared_not_executed','sql_file'=>str_replace('\\','/',$sqlPath),
        'client_options'=>str_replace('\\','/',$optionsPath),'target_schema'=>$target,
        'application_rows_read'=>0,'database_writes'=>0], JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable $failure) {
    echo json_encode(['status'=>'grant_preparation_failed', 'code'=>$failure instanceof QuesviBackupFailure?$failure->safeCode:'E_GRANT_PREPARATION',
        'application_rows_read'=>0,'database_writes'=>0]).PHP_EOL; exit(1);
} finally { restore_error_handler(); }
