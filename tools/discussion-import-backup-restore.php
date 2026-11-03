<?php

declare(strict_types=1);

/** Standalone approved-local backup/isolated restore. Never bootstrap the application. */
ini_set('display_errors', '0');
ini_set('log_errors', '0');

final class QuesviBackupFailure extends RuntimeException
{
    public function __construct(public readonly string $safeCode) { parent::__construct($safeCode); }
}

set_error_handler(static function (): never { throw new QuesviBackupFailure('E_RUNTIME_WARNING'); });

const QUESVI_BACKUP_ROOT = 'C:/Users/kikom/AppData/Local/QuesviImportPrivate';
const QUESVI_PROJECT_ROOT = 'C:/xampp/htdocs/quesvi';
const QUESVI_DUMP_BINARY = 'C:/xampp/mysql/bin/mysqldump.exe';
const QUESVI_MYSQL_BINARY = 'C:/xampp/mysql/bin/mysql.exe';
const QUESVI_BACKUP_MAGIC = "QVIBKP2\n";
const QUESVI_BACKUP_CHUNK = 65536;

function qvFail(string $code): never { throw new QuesviBackupFailure($code); }
function qvNormal(string $path): string { return rtrim(str_replace('\\', '/', $path), '/'); }
function qvInside(string $path, string $root): bool
{
    return str_starts_with(strtolower(qvNormal($path).'/'), strtolower(qvNormal($root).'/'));
}
function qvIdentifier(string $identifier): string
{
    if ($identifier === '' || strlen($identifier) > 64 || str_contains($identifier, "\0")) { qvFail('E_IDENTIFIER'); }
    return '`'.str_replace('`', '``', $identifier).'`';
}
function qvWriteAll(mixed $stream, string $bytes): void
{
    while ($bytes !== '') {
        $written = fwrite($stream, $bytes);
        if (! is_int($written) || $written < 1) { qvFail('E_PRIVATE_WRITE'); }
        $bytes = substr($bytes, $written);
    }
}
function qvExact(mixed $stream, int $length): string
{
    $bytes = '';
    while (strlen($bytes) < $length) {
        $next = fread($stream, $length - strlen($bytes));
        if (! is_string($next) || $next === '') { qvFail('E_ENCRYPTED_STREAM'); }
        $bytes .= $next;
    }
    return $bytes;
}
function qvPrivateWrite(string $path, string $bytes): void
{
    $handle = fopen($path, 'xb');
    if (! is_resource($handle)) { qvFail('E_PRIVATE_WRITE'); }
    try { qvWriteAll($handle, $bytes); if (! fflush($handle)) { qvFail('E_PRIVATE_WRITE'); } }
    finally { fclose($handle); }
}
function qvQuietCommand(array $command, string $safeCode = 'E_PERMISSION_SETUP'): string
{
    $process = proc_open($command, [0 => ['file', 'NUL', 'rb'], 1 => ['pipe', 'w'], 2 => ['file', 'NUL', 'wb']],
        $pipes, null, null, ['bypass_shell' => true]);
    if (! is_resource($process)) { qvFail($safeCode); }
    $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
    if (proc_close($process) !== 0 || ! is_string($output)) { qvFail($safeCode); }
    return $output;
}
function qvCurrentSid(): string
{
    $lines = preg_split('/\r\n|\r|\n/', trim(qvQuietCommand(['C:/Windows/System32/whoami.exe', '/user', '/fo', 'csv', '/nh'])));
    if (! is_array($lines) || count($lines) !== 1) { qvFail('E_PERMISSION_SETUP'); }
    $fields = str_getcsv($lines[0]); $sid = $fields[1] ?? '';
    if (preg_match('/^S-1-[0-9-]+$/D', $sid) !== 1) { qvFail('E_PERMISSION_SETUP'); }
    return $sid;
}
function qvRestrictAcl(string $path, string $sid, bool $directory): void
{
    $inherit = $directory ? '(OI)(CI)' : '';
    qvQuietCommand(['C:/Windows/System32/icacls.exe', $path, '/inheritance:r', '/grant:r',
        '*'.$sid.':'.$inherit.'F', '*S-1-5-18:'.$inherit.'F'], 'E_PRIVATE_ACL_SET');
    // Inspect the native tool's SDDL, keeping every path and SID inside this process.
    $verifyPath=dirname($path).'/acl-check-'.bin2hex(random_bytes(8)).'.tmp';
    try {
        qvQuietCommand(['C:/Windows/System32/icacls.exe',$path,'/save',$verifyPath,'/q'],'E_PRIVATE_ACL_VERIFY');
        $saved=file_get_contents($verifyPath);
        if(str_starts_with($saved,"\xFF\xFE"))$saved=iconv('UTF-16LE','UTF-8',substr($saved,2));
        elseif(str_contains($saved,"\0"))$saved=iconv('UTF-16LE','UTF-8',$saved);
        if(!is_string($saved))qvFail('E_PRIVATE_ACL_VERIFY');
        $lines=preg_split('/\r\n|\r|\n/',trim($saved));$dacl=$lines[1]??'';
        preg_match_all('/\(([^()]*)\)/',$dacl,$diagnosticAces);
        $GLOBALS['qv_acl_diagnostics']=['protected'=>str_starts_with($dacl,'D:P'),'ace_count'=>count($diagnosticAces[1]),'allowed_identity_aces'=>0,'full_control_aces'=>0];
        foreach($diagnosticAces[1] as $ace){$f=explode(';',$ace);$identity=($f[5]??'')==='SY'?'S-1-5-18':($f[5]??'');
            if(in_array($identity,[$sid,'S-1-5-18'],true))$GLOBALS['qv_acl_diagnostics']['allowed_identity_aces']++;
            if(in_array(strtoupper($f[2]??''),['FA','0X1F01FF'],true))$GLOBALS['qv_acl_diagnostics']['full_control_aces']++;}
        if(preg_match('/^D:P(?:AI|AR)*(\(.*\))$/D',$dacl,$match)!==1)qvFail('E_PRIVATE_ACL_NOT_EXACT');
        preg_match_all('/\(([^()]*)\)/',$match[1],$aces);
        if(count($aces[1])!==2||implode('',array_map(static fn($a)=>'('.$a.')',$aces[1]))!==$match[1])qvFail('E_PRIVATE_ACL_NOT_EXACT');
        $seen=[];
        foreach($aces[1] as $ace){$fields=explode(';',$ace);if(count($fields)!==6||$fields[0]!=='A'
            ||!in_array($fields[1],$directory?['OICI','CIOI']:[''],true)
            ||!in_array(strtoupper($fields[2]),['FA','0X1F01FF'],true)||$fields[3]!==''||$fields[4]!=='')qvFail('E_PRIVATE_ACL_NOT_EXACT');
            $identity=$fields[5]==='SY'?'S-1-5-18':$fields[5];if(!in_array($identity,[$sid,'S-1-5-18'],true))qvFail('E_PRIVATE_ACL_NOT_EXACT');$seen[$identity]=true;}
        if(count($seen)!==2)qvFail('E_PRIVATE_ACL_NOT_EXACT');
    } finally {
        if(is_file($verifyPath)&&!is_link($verifyPath)){if(!unlink($verifyPath))qvFail('E_PRIVATE_ACL_VERIFY_CLEANUP');}
    }
}
function qvPrivateDirectory(string $path, string $boundary, string $sid): void
{
    if (! qvInside($path, $boundary) || is_link($path)) { qvFail('E_PRIVATE_BOUNDARY'); }
    if (file_exists($path) || ! mkdir($path, 0700, true)) { qvFail('E_PRIVATE_WRITE'); }
    $resolved = realpath($path);
    if (! is_string($resolved) || ! qvInside($resolved, $boundary)) { qvFail('E_PRIVATE_BOUNDARY'); }
    qvRestrictAcl($resolved, $sid, true);
}
function qvLoadConfig(string $project): array
{
    $cachePath = $project.'/bootstrap/cache/config.php';
    $cached = null;
    if (is_file($cachePath)) {
        $cached = (static fn (string $path): mixed => require $path)($cachePath);
        if (! is_array($cached)) { qvFail('E_CONFIG'); }
        $driver = $cached['database']['default'] ?? null;
        $connection = $cached['database']['connections'][$driver] ?? null;
        $identity = hash_file('sha256', $cachePath);
    } else {
        $envPath = $project.'/.env';
        $env = \Dotenv\Dotenv::parse((string) file_get_contents($envPath));
        $driver = $env['DB_CONNECTION'] ?? 'mysql';
        $connection = ['driver' => $driver, 'host' => $env['DB_HOST'] ?? '127.0.0.1',
            'port' => $env['DB_PORT'] ?? '3306', 'database' => $env['DB_DATABASE'] ?? '',
            'username' => $env['DB_USERNAME'] ?? '', 'password' => $env['DB_PASSWORD'] ?? '',
            'url' => $env['DB_URL'] ?? null, 'unix_socket' => $env['DB_SOCKET'] ?? '',
            'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'prefix' => '', 'strict' => true];
        $identity = hash_file('sha256', $envPath);
    }
    if (! is_array($connection) || ! in_array($driver, ['mysql', 'mariadb'], true)
        || ! in_array(strtolower((string) ($connection['host'] ?? '')), ['localhost', '127.0.0.1', '::1'], true)
        || (string) ($connection['url'] ?? '') !== '' || (string) ($connection['unix_socket'] ?? '') !== ''
        || isset($connection['read']) || isset($connection['write']) || (string) ($connection['prefix'] ?? '') !== '') {
        qvFail('E_LOCAL_TARGET_POLICY');
    }
    $database = (string) ($connection['database'] ?? '');
    if (preg_match('/(^|[^a-z0-9])quesvi([^a-z0-9]|$)/i', $database) !== 1
        || stripos($database, 'davero') !== false || str_starts_with(strtolower($database), 'quesvi_import_rehearsal_')
        || preg_match('/^[a-zA-Z0-9_]+$/D', $database) !== 1
        || ! ctype_digit((string) ($connection['port'] ?? ''))
        || (int) $connection['port'] < 1 || (int) $connection['port'] > 65535
        || ! is_string($connection['username'] ?? null) || $connection['username'] === ''
        || ! is_string($connection['password'] ?? null)) { qvFail('E_LOCAL_TARGET_POLICY'); }
    if (! is_array($cached)) { qvFail('E_CACHED_CONFIG_REQUIRED_FOR_ISOLATION'); }
    $fingerprint = hash('sha256', implode('|', [$driver, strtolower((string) $connection['host']),
        (string) $connection['port'], $database]));
    return ['driver' => $driver, 'connection' => $connection, 'cached' => $cached,
        'config_file_hash' => $identity, 'fingerprint' => $fingerprint];
}
function qvConnect(array $connection, ?string $database = null): PDO
{
    $dsn = 'mysql:host='.$connection['host'].';port='.$connection['port'].';dbname='.($database ?? $connection['database']).';charset=utf8mb4';
    return new PDO($dsn, $connection['username'], $connection['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false, PDO::ATTR_TIMEOUT => 5]);
}
function qvAssertPlainInnoDb(PDO $pdo, string $database): array
{
    $query = $pdo->prepare('SELECT TABLE_NAME, TABLE_TYPE, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=? ORDER BY TABLE_NAME');
    $query->execute([$database]); $rows = $query->fetchAll(PDO::FETCH_ASSOC);
    if ($rows === []) { qvFail('E_EMPTY_SCHEMA'); }
    foreach ($rows as $row) {
        if ($row['TABLE_TYPE'] !== 'BASE TABLE' || strtoupper((string) $row['ENGINE']) !== 'INNODB') { qvFail('E_UNSUPPORTED_SCHEMA_OBJECT'); }
    }
    foreach (['ROUTINES' => 'ROUTINE_SCHEMA', 'TRIGGERS' => 'TRIGGER_SCHEMA', 'EVENTS' => 'EVENT_SCHEMA'] as $table => $column) {
        $count = $pdo->prepare('SELECT COUNT(*) FROM information_schema.'.$table.' WHERE '.$column.'=?');
        $count->execute([$database]); if ((int) $count->fetchColumn() !== 0) { qvFail('E_UNSUPPORTED_SCHEMA_OBJECT'); }
    }
    $foreign = $pdo->prepare('SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=? AND REFERENCED_TABLE_SCHEMA IS NOT NULL AND REFERENCED_TABLE_SCHEMA<>?');
    $foreign->execute([$database, $database]);
    if ((int) $foreign->fetchColumn() !== 0) { qvFail('E_CROSS_SCHEMA_REFERENCE'); }
    return array_column($rows, 'TABLE_NAME');
}
function qvSnapshot(PDO $pdo, string $database): array
{
    $snapshot = [];
    foreach (qvAssertPlainInnoDb($pdo, $database) as $table) {
        $qualified = qvIdentifier($database).'.'.qvIdentifier($table);
        $count = $pdo->query('SELECT COUNT(*) FROM '.$qualified)->fetchColumn();
        $checksum = $pdo->query('CHECKSUM TABLE '.$qualified.' EXTENDED')->fetch(PDO::FETCH_ASSOC);
        $create = $pdo->query('SHOW CREATE TABLE '.$qualified)->fetch(PDO::FETCH_NUM);
        if (! is_array($checksum) || ! isset($checksum['Checksum']) || $checksum['Checksum'] === null
            || ! is_array($create) || ! is_string($create[1] ?? null)) { qvFail('E_CHECKSUM_UNAVAILABLE'); }
        $snapshot[$table] = ['rows' => (string) $count, 'checksum' => (string) $checksum['Checksum'],
            'schema_sha256' => hash('sha256', $create[1])];
    }
    ksort($snapshot, SORT_STRING);
    return $snapshot;
}
function qvEncrypt(mixed $input, string $destination, string $key, string $purpose): array
{
    $output = fopen($destination, 'xb');
    if (! is_resource($output)) { qvFail('E_PRIVATE_WRITE'); }
    $streamId = random_bytes(16); $index = 0; $bytes = 0; $hash = hash_init('sha256');
    try {
        qvWriteAll($output, QUESVI_BACKUP_MAGIC.$streamId);
        while (! feof($input)) {
            $chunk = fread($input, QUESVI_BACKUP_CHUNK);
            if (! is_string($chunk) || ($chunk === '' && ! feof($input))) { qvFail('E_BACKUP_STREAM'); }
            if ($chunk === '') { break; }
            hash_update($hash, $chunk); $bytes += strlen($chunk);
            qvEncryptedRecord($output, $chunk, $key, $purpose, $streamId, $index++, 'D');
        }
        $sha = hash_final($hash);
        $summary = json_encode(['bytes' => $bytes, 'chunks' => $index, 'sha256' => $sha], JSON_THROW_ON_ERROR);
        qvEncryptedRecord($output, $summary, $key, $purpose, $streamId, $index, 'E');
        if (! fflush($output)) { qvFail('E_PRIVATE_WRITE'); }
        return ['bytes' => $bytes, 'chunks' => $index, 'sha256' => $sha];
    } finally { fclose($output); }
}
function qvEncryptedRecord(mixed $output, string $plain, string $key, string $purpose, string $streamId, int $index, string $type): void
{
    $nonce = random_bytes(12); $tag = '';
    $aad = 'QuesviBackup:v2|'.$purpose.'|'.bin2hex($streamId).'|'.$index.'|'.$type;
    $cipher = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, $aad, 16);
    if (! is_string($cipher) || strlen($tag) !== 16) { qvFail('E_BACKUP_ENCRYPTION'); }
    qvWriteAll($output, $type.pack('N', strlen($cipher)).$nonce.$tag.$cipher);
}
function qvDecrypt(string $path, string $key, string $purpose, mixed $destination = null): array
{
    $input = fopen($path, 'rb');
    if (! is_resource($input)) { qvFail('E_ENCRYPTED_STREAM'); }
    $index = 0; $bytes = 0; $hash = hash_init('sha256');
    try {
        if (qvExact($input, strlen(QUESVI_BACKUP_MAGIC)) !== QUESVI_BACKUP_MAGIC) { qvFail('E_ENCRYPTED_STREAM'); }
        $streamId = qvExact($input, 16);
        while (true) {
            $type = qvExact($input, 1); $length = unpack('Nlength', qvExact($input, 4))['length'];
            if (! in_array($type, ['D', 'E'], true) || $length < 1 || $length > QUESVI_BACKUP_CHUNK) { qvFail('E_ENCRYPTED_STREAM'); }
            $nonce = qvExact($input, 12); $tag = qvExact($input, 16); $cipher = qvExact($input, $length);
            $aad = 'QuesviBackup:v2|'.$purpose.'|'.bin2hex($streamId).'|'.$index.'|'.$type;
            $plain = openssl_decrypt($cipher, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, $aad);
            if (! is_string($plain)) { qvFail('E_BACKUP_AUTHENTICATION'); }
            if ($type === 'D') {
                hash_update($hash, $plain); $bytes += strlen($plain); $index++;
                if (is_resource($destination)) { qvWriteAll($destination, $plain); }
            } else {
                $summary = json_decode($plain, true, 8, JSON_THROW_ON_ERROR); $sha = hash_final($hash);
                if (! is_array($summary) || ($summary['bytes'] ?? null) !== $bytes || ($summary['chunks'] ?? null) !== $index
                    || ! hash_equals((string) ($summary['sha256'] ?? ''), $sha) || fread($input, 1) !== '') { qvFail('E_BACKUP_AUTHENTICATION'); }
                return ['bytes' => $bytes, 'chunks' => $index, 'sha256' => $sha];
            }
        }
    } finally { fclose($input); }
}
function qvOptionValue(string $value): string
{
    if (str_contains($value, "\0")) { qvFail('E_CONFIG'); }
    return '"'.strtr($value, ['\\' => '\\\\', '"' => '\\"', "\n" => '\\n', "\r" => '\\r', "\t" => '\\t']).'"';
}
function qvClientOptions(array $connection): string
{
    return "[client]\nprotocol=tcp\nhost=".qvOptionValue((string) $connection['host'])."\nport=".(int) $connection['port']
        ."\nuser=".qvOptionValue($connection['username'])."\npassword=".qvOptionValue($connection['password'])
        ."\ndefault-character-set=utf8mb4\n";
}
function qvPrepareTemporarySql(string $path, string $options, string $encryptedPath): string
{
    $batch = realpath(dirname($options));
    $encryptedDirectory = realpath(dirname($encryptedPath));
    $temporaryDirectory = realpath(dirname($path));
    if (! is_string($batch) || ! is_string($encryptedDirectory) || ! is_string($temporaryDirectory)
        || qvNormal($batch) !== qvNormal($encryptedDirectory) || qvNormal($batch) !== qvNormal($temporaryDirectory)
        || basename($path) !== 'temporary.sql' || file_exists($path) || is_link($path)) { qvFail('E_PRIVATE_BOUNDARY'); }
    qvPrivateWrite($path, '');
    return $batch;
}
function qvDump(array $connection, string $options, string $destination, string $key, string $temporarySql, bool $skipDrop = false): array
{
    $batch = qvPrepareTemporarySql($temporarySql, $options, $destination);
    try {
        // Native result-file output avoids Windows anonymous-pipe EOF deadlocks.
        // The exact temporary file inherits the already-verified private batch ACL.
        $command = [QUESVI_DUMP_BINARY, '--defaults-file='.$options, '--single-transaction', '--routines', '--events',
            '--triggers', '--hex-blob', '--skip-comments', '--no-tablespaces', '--default-character-set=utf8mb4',
            '--result-file='.$temporarySql, ...($skipDrop ? ['--skip-add-drop-table'] : []), '--', $connection['database']];
        $process = proc_open($command, [0 => ['file', 'NUL', 'rb'], 1 => ['file', 'NUL', 'wb'], 2 => ['file', 'NUL', 'wb']],
            $pipes, null, null, ['bypass_shell' => true]);
        if (! is_resource($process) || proc_close($process) !== 0) { qvFail('E_DUMP_PROCESS'); }
        $input = fopen($temporarySql, 'rb');
        if (! is_resource($input)) { qvFail('E_DUMP_PROCESS'); }
        try { $summary = qvEncrypt($input, $destination, $key, 'database'); }
        finally { fclose($input); }
        if ($summary['bytes'] < 1) { qvFail('E_DUMP_PROCESS'); }
        if (qvDecrypt($destination, $key, 'database') !== $summary) { qvFail('E_BACKUP_AUTHENTICATION'); }
        return $summary;
    } finally { qvCleanupExact($temporarySql, $batch, 'temporary.sql'); }
}
function qvRestore(string $clone, string $options, string $dump, string $key, string $temporarySql): void
{
    if (preg_match('/^quesvi_import_rehearsal_[a-f0-9]{16}$/D', $clone) !== 1) { qvFail('E_CLONE_IDENTITY'); }
    $batch = qvPrepareTemporarySql($temporarySql, $options, $dump);
    try {
        $plain = fopen($temporarySql, 'r+b');
        if (! is_resource($plain)) { qvFail('E_RESTORE_PROCESS'); }
        try {
            $summary = qvDecrypt($dump, $key, 'database', $plain);
            if (! fflush($plain)) { qvFail('E_PRIVATE_WRITE'); }
        } finally { fclose($plain); }
        // Authenticate the entire stream and verify the private file before starting mysql.
        clearstatcache(true, $temporarySql);
        if (filesize($temporarySql) !== $summary['bytes']
            || ! hash_equals($summary['sha256'], (string) hash_file('sha256', $temporarySql))) { qvFail('E_BACKUP_AUTHENTICATION'); }
        $command = [QUESVI_MYSQL_BINARY, '--defaults-file='.$options, '--binary-mode', '--default-character-set=utf8mb4', '--', $clone];
        $process = proc_open($command, [0 => ['file', $temporarySql, 'rb'], 1 => ['file', 'NUL', 'wb'], 2 => ['file', 'NUL', 'wb']],
            $pipes, null, null, ['bypass_shell' => true]);
        if (! is_resource($process) || proc_close($process) !== 0) { qvFail('E_RESTORE_PROCESS'); }
    } finally { qvCleanupExact($temporarySql, $batch, 'temporary.sql'); }
}
function qvProjectInventory(string $project): array
{
    $inventory = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($project, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
    foreach ($iterator as $entry) {
        if ($entry->isLink()) { qvFail('E_PROJECT_LINK'); }
        $absolute = realpath($entry->getPathname());
        if (! is_string($absolute) || ! qvInside($absolute, $project)) { qvFail('E_PROJECT_BOUNDARY'); }
        $relative = substr(qvNormal($absolute), strlen(qvNormal($project)) + 1);
        if ($relative === '' || str_contains($relative, '..')) { qvFail('E_PROJECT_BOUNDARY'); }
        if ($entry->isDir()) { $inventory[$relative] = ['type' => 'directory']; }
        elseif ($entry->isFile()) {
            $hash = hash_file('sha256', $absolute);
            if (! is_string($hash)) { qvFail('E_PROJECT_READ'); }
            $inventory[$relative] = ['type' => 'file', 'bytes' => filesize($absolute), 'sha256' => $hash];
        } else { qvFail('E_PROJECT_FILE_TYPE'); }
    }
    ksort($inventory, SORT_STRING);
    return $inventory;
}
function qvArchiveProject(string $project, string $zipPath, string $destination, string $key): array
{
    $before = qvProjectInventory($project); $zip = new ZipArchive();
    if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::EXCL) !== true) { qvFail('E_PROJECT_ARCHIVE'); }
    try {
        foreach ($before as $relative => $entry) {
            $ok = $entry['type'] === 'directory' ? $zip->addEmptyDir($relative) : $zip->addFile($project.'/'.$relative, $relative);
            if (! $ok) { qvFail('E_PROJECT_ARCHIVE'); }
        }
    } finally { if (! $zip->close()) { qvFail('E_PROJECT_ARCHIVE'); } }
    $after = qvProjectInventory($project);
    if ($before !== $after) { qvFail('E_PROJECT_CHANGED'); }
    $verify = new ZipArchive();
    if ($verify->open($zipPath, ZipArchive::CHECKCONS) !== true || $verify->numFiles !== count($before)) { qvFail('E_PROJECT_ARCHIVE'); }
    try {
        foreach ($before as $relative => $entry) {
            if ($entry['type'] === 'directory') {
                if ($verify->locateName(rtrim($relative, '/').'/') === false) { qvFail('E_PROJECT_ARCHIVE'); }
                continue;
            }
            $member = $verify->getStream($relative);
            if (! is_resource($member)) { qvFail('E_PROJECT_ARCHIVE'); }
            $hash = hash_init('sha256'); $length = 0;
            try {
                while (! feof($member)) {
                    $chunk = fread($member, QUESVI_BACKUP_CHUNK);
                    if (! is_string($chunk) || ($chunk === '' && ! feof($member))) { qvFail('E_PROJECT_ARCHIVE'); }
                    hash_update($hash, $chunk); $length += strlen($chunk);
                }
            } finally { fclose($member); }
            if ($length !== $entry['bytes'] || ! hash_equals($entry['sha256'], hash_final($hash))) { qvFail('E_PROJECT_ARCHIVE'); }
        }
    } finally { $verify->close(); }
    $input = fopen($zipPath, 'rb');
    if (! is_resource($input)) { qvFail('E_PROJECT_ARCHIVE'); }
    try { $summary = qvEncrypt($input, $destination, $key, 'project-media'); }
    finally { fclose($input); }
    if (qvDecrypt($destination, $key, 'project-media') !== $summary) { qvFail('E_BACKUP_AUTHENTICATION'); }
    return ['file_count' => count(array_filter($before, static fn (array $entry): bool => $entry['type'] === 'file')),
        'inventory_sha256' => hash('sha256', json_encode($before, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)),
        'archive' => $summary, 'inventory' => $before];
}
function qvIsolatedConfig(array $source, array $connection, string $clone, string $batch): array
{
    $storage = $batch.'/isolated-storage';
    foreach (['private', 'public', 'framework/sessions', 'framework/views', 'framework/cache', 'logs'] as $subdirectory) {
        if (! is_dir($storage.'/'.$subdirectory) && ! mkdir($storage.'/'.$subdirectory, 0700, true)) { qvFail('E_PRIVATE_WRITE'); }
    }
    unset($connection['url'], $connection['unix_socket'], $connection['read'], $connection['write'], $connection['sticky']);
    $connection['driver'] = 'mysql'; $connection['database'] = $clone; $connection['url'] = null; $connection['unix_socket'] = '';
    $connection['options'] = [PDO::ATTR_TIMEOUT => 5, PDO::ATTR_EMULATE_PREPARES => false];
    $source['app']['env'] = 'testing'; $source['app']['debug'] = false; $source['app']['url'] = 'http://localhost/quesvi-import-isolated';
    $source['database']['default'] = 'mysql'; $source['database']['connections'] = ['mysql' => $connection]; $source['database']['redis'] = [];
    $source['cache'] = ['default' => 'array', 'stores' => ['array' => ['driver' => 'array', 'serialize' => false]], 'prefix' => 'quesvi_import_isolated_'];
    $source['session']['driver'] = 'array'; $source['session']['connection'] = null; $source['session']['store'] = null;
    $source['session']['files'] = $storage.'/framework/sessions'; $source['session']['cookie'] = 'quesvi_import_isolated_'.bin2hex(random_bytes(8));
    $source['session']['path'] = '/quesvi-import-isolated'; $source['session']['domain'] = null;
    $source['queue'] = ['default' => 'sync', 'connections' => ['sync' => ['driver' => 'sync']], 'failed' => ['driver' => 'null']];
    $source['mail'] = ['default' => 'array', 'mailers' => ['array' => ['transport' => 'array']],
        'from' => ['address' => 'synthetic@example.invalid', 'name' => 'Synthetic rehearsal']];
    $source['broadcasting'] = ['default' => 'null', 'connections' => ['null' => ['driver' => 'null']]];
    $source['filesystems'] = ['default' => 'local', 'disks' => ['local' => ['driver' => 'local', 'root' => $storage.'/private', 'throw' => true],
        'public' => ['driver' => 'local', 'root' => $storage.'/public', 'url' => 'http://localhost/quesvi-import-isolated/storage', 'visibility' => 'private', 'throw' => true]], 'links' => []];
    $source['view']['compiled'] = $storage.'/framework/views';
    $source['logging'] = ['default' => 'null', 'channels' => ['null' => ['driver' => 'monolog', 'handler' => \Monolog\Handler\NullHandler::class]]];
    $source['quesvi']['isolated'] = true; $source['quesvi']['indexing'] = false;
    $source['services'] = []; $source['telegram'] = ['enabled' => false];
    foreach (['pulse', 'telescope', 'nightwatch', 'activitylog'] as $feature) { $source[$feature]['enabled'] = false; }
    $source['scout']['driver'] = null; $source['sentry']['dsn'] = null; $source['bugsnag']['api_key'] = null;
    return $source;
}
function qvManifest(string $root, string $batch, array $manifest, string $sid): void
{
    $json = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    $attempt = $batch.'/backup-result.json';
    if (is_file($attempt)) { file_put_contents($attempt, $json, LOCK_EX); } else { qvPrivateWrite($attempt, $json); }
    $latest = $root.'/latest-target.json';
    if (is_link($latest)) { qvFail('E_PRIVATE_BOUNDARY'); }
    if (! is_file($latest)) { qvPrivateWrite($latest, ''); }
    qvRestrictAcl($latest, $sid, false);
    if (file_put_contents($latest, $json, LOCK_EX) === false) { qvFail('E_PRIVATE_WRITE'); }
}
function qvCleanupExact(?string $path, ?string $batch, string $expectedBasename): void
{
    if ($path === null || $batch === null || (! file_exists($path) && ! is_link($path))) { return; }
    if (! is_file($path) || is_link($path)) { qvFail('E_CLEANUP_BOUNDARY'); }
    $resolved = realpath($path); $batchResolved = realpath($batch);
    if (! is_string($resolved) || ! is_string($batchResolved) || is_link($path)
        || qvNormal(dirname($resolved)) !== qvNormal($batchResolved) || basename($resolved) !== $expectedBasename) { qvFail('E_CLEANUP_BOUNDARY'); }
    if (! unlink($resolved)) { qvFail('E_CLEANUP_FAILED'); }
}

if (defined('QUESVI_BACKUP_LIBRARY_ONLY') && QUESVI_BACKUP_LIBRARY_ONLY === true) { return; }

$stage = 'initialization'; $backupId = null; $batch = $options = $zipPath = $temporarySql = $sid = null;
$manifest = ['schema_version' => 1, 'status' => 'incomplete', 'backup_verified' => false, 'isolated_restore_verified' => false,
    'source_integrity_verified' => false, 'code_media_verified' => false, 'source_tables' => 0, 'project_files' => 0,
    'migrations_executed' => 0, 'source_database_mutated' => false, 'clone_retained' => false];
$failed = false;
try {
    if (PHP_SAPI !== 'cli' || PHP_OS_FAMILY !== 'Windows' || ($argc ?? 0) !== 1) { qvFail('E_RUNTIME_POLICY'); }
    foreach (['pdo_mysql', 'openssl', 'zip'] as $extension) { if (! extension_loaded($extension)) { qvFail('E_RUNTIME_DEPENDENCY'); } }
    $project = realpath(dirname(__DIR__));
    if (! is_string($project) || strtolower(qvNormal($project)) !== strtolower(QUESVI_PROJECT_ROOT)) { qvFail('E_PROJECT_BOUNDARY'); }
    require $project.'/vendor/autoload.php';
    $stage = 'configuration'; $loaded = qvLoadConfig($project); $connection = $loaded['connection'];
    if (! is_file(QUESVI_DUMP_BINARY) || ! is_file(QUESVI_MYSQL_BINARY)) { qvFail('E_RUNTIME_DEPENDENCY'); }
    $stage = 'private_storage'; $sid = qvCurrentSid();
    if (! is_dir(QUESVI_BACKUP_ROOT) && ! mkdir(QUESVI_BACKUP_ROOT, 0700, true)) { qvFail('E_PRIVATE_WRITE'); }
    $privateRoot = realpath(QUESVI_BACKUP_ROOT);
    if (! is_string($privateRoot) || strtolower(qvNormal($privateRoot)) !== strtolower(QUESVI_BACKUP_ROOT) || is_link(QUESVI_BACKUP_ROOT)) { qvFail('E_PRIVATE_BOUNDARY'); }
    $backupId = 'B-'.bin2hex(random_bytes(12)); $batch = $privateRoot.'/backups/'.$backupId;
    qvPrivateDirectory($batch, $privateRoot, $sid);
    $key = random_bytes(32); qvPrivateWrite($batch.'/backup.key', $key);
    $options = $batch.'/client-options.cnf'; $zipPath = $batch.'/project-media.tmp.zip'; $temporarySql = $batch.'/temporary.sql';
    qvPrivateWrite($options, qvClientOptions($connection));
    $manifest += ['backup_id' => $backupId, 'backup_directory' => qvNormal($batch),
        'source_config_fingerprint' => $loaded['fingerprint'], 'source_config_file_hash' => $loaded['config_file_hash']];

    $stage = 'source_preflight'; $source = qvConnect($connection);
    if ($source->query('SELECT DATABASE()')->fetchColumn() !== $connection['database']) { qvFail('E_LOCAL_TARGET_POLICY'); }
    $before = qvSnapshot($source, $connection['database']); $manifest['source_tables'] = count($before);
    $migrationState = $source->prepare('SELECT COUNT(*) FROM '.qvIdentifier($connection['database']).'.`migrations` WHERE `migration` IN (?, ?)');
    $migrationState->execute(['2026_10_30_000000_add_private_discussion_import_support', '2026_10_30_001000_complete_historical_discussion_import']);
    if ((int) $migrationState->fetchColumn() !== 0) { qvFail('E_IMPORT_MIGRATION_STATE_CHANGED'); }
    $manifest['import_migrations_unapplied'] = true;
    $charsetQuery = $source->prepare('SELECT DEFAULT_CHARACTER_SET_NAME, DEFAULT_COLLATION_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME=?');
    $charsetQuery->execute([$connection['database']]); $charset = $charsetQuery->fetch(PDO::FETCH_ASSOC);
    if (! is_array($charset) || preg_match('/^[a-z0-9_]+$/Di', (string) $charset['DEFAULT_CHARACTER_SET_NAME']) !== 1
        || preg_match('/^[a-z0-9_]+$/Di', (string) $charset['DEFAULT_COLLATION_NAME']) !== 1) { qvFail('E_SCHEMA_CHARSET'); }

    $stage = 'database_backup'; $dumpPath = $batch.'/database.qenc'; $dump = qvDump($connection, $options, $dumpPath, $key, $temporarySql);
    if (qvSnapshot($source, $connection['database']) !== $before) { qvFail('E_SOURCE_CHANGED'); }
    $manifest['database_dump_plain_sha256'] = $dump['sha256']; $manifest['database_dump_encrypted_sha256'] = hash_file('sha256', $dumpPath);
    $manifest['database_dump_bytes'] = $dump['bytes'];

    $stage = 'code_media_backup'; $archive = qvArchiveProject($project, $zipPath, $batch.'/project-media.qenc', $key);
    qvCleanupExact($zipPath, $batch, 'project-media.tmp.zip'); $zipPath = null;
    $manifest['project_files'] = $archive['file_count']; $manifest['project_inventory_sha256'] = $archive['inventory_sha256'];
    $manifest['project_archive_plain_sha256'] = $archive['archive']['sha256'];
    $manifest['project_archive_encrypted_sha256'] = hash_file('sha256', $batch.'/project-media.qenc');
    $manifest['code_media_verified'] = true;
    qvPrivateWrite($batch.'/project-inventory.json', json_encode($archive['inventory'], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    if (qvSnapshot($source, $connection['database']) !== $before || qvLoadConfig($project)['config_file_hash'] !== $loaded['config_file_hash']) { qvFail('E_SOURCE_CHANGED'); }
    $manifest['source_integrity_verified'] = true; $manifest['backup_verified'] = true;
    qvPrivateWrite($batch.'/source-db-integrity.json', json_encode($before, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

    $stage = 'clone_create'; $clone = 'quesvi_import_rehearsal_'.bin2hex(random_bytes(8));
    $manifest['clone_database'] = $clone; $manifest['clone_creation_attempted'] = true;
    qvManifest($privateRoot, $batch, $manifest, $sid);
    $source->exec('CREATE DATABASE '.qvIdentifier($clone).' CHARACTER SET '.$charset['DEFAULT_CHARACTER_SET_NAME'].' COLLATE '.$charset['DEFAULT_COLLATION_NAME']);
    $manifest['clone_retained'] = true;
    qvManifest($privateRoot, $batch, $manifest, $sid);
    $stage = 'clone_restore'; qvRestore($clone, $options, $dumpPath, $key, $temporarySql);
    $stage = 'clone_verification'; $isolated = qvConnect($connection, $clone);
    if ($isolated->query('SELECT DATABASE()')->fetchColumn() !== $clone || qvSnapshot($isolated, $clone) !== $before) { qvFail('E_RESTORE_MISMATCH'); }
    $manifest['isolated_restore_verified'] = true;
    $stage = 'isolated_configuration';
    $isolatedConfig = qvIsolatedConfig($loaded['cached'], $connection, $clone, $batch);
    $isolatedConfigPath = $batch.'/isolated-config.php';
    qvPrivateWrite($isolatedConfigPath, "<?php\nreturn ".var_export($isolatedConfig, true).";\n");
    $manifest['isolated_config_cache'] = qvNormal($isolatedConfigPath);
    $manifest['isolated_config_sha256'] = hash_file('sha256', $isolatedConfigPath);
    $manifest['status'] = 'backup_restore_verified'; $manifest['completed_at'] = gmdate('c');
    qvManifest($privateRoot, $batch, $manifest, $sid);
} catch (Throwable $failure) {
    $failed = true; $manifest['status'] = 'failed'; $manifest['stage'] = $stage;
    $manifest['code'] = $failure instanceof QuesviBackupFailure ? $failure->safeCode
        : ($failure instanceof PDOException && in_array((int)($failure->errorInfo[1]??0),[1044,1045],true)
            ? 'E_DATABASE_SCOPE_DENIED' : 'E_BACKUP_RESTORE_FAILED');
    $manifest['primary_stage'] = $manifest['stage']; $manifest['primary_code'] = $manifest['code'];
    if (is_string($batch) && is_string($sid)) {
        try { qvManifest(QUESVI_BACKUP_ROOT, $batch, $manifest, $sid); } catch (Throwable) { /* never display private failures */ }
    }
} finally {
    try {
        qvCleanupExact($temporarySql, $batch, 'temporary.sql');
        qvCleanupExact($options, $batch, 'client-options.cnf'); qvCleanupExact($zipPath, $batch, 'project-media.tmp.zip');
        $manifest['private_temporary_files_removed'] = true;
        if (is_string($batch) && is_string($sid)) { qvManifest(QUESVI_BACKUP_ROOT, $batch, $manifest, $sid); }
    }
    catch (Throwable) {
        $failed = true; $manifest['status'] = 'failed'; $manifest['stage'] = 'private_cleanup'; $manifest['code'] = 'E_CLEANUP_FAILED';
        if (is_string($batch) && is_string($sid)) {
            try { qvManifest(QUESVI_BACKUP_ROOT, $batch, $manifest, $sid); } catch (Throwable) { /* keep displayed result sanitized */ }
        }
    }
    restore_error_handler();
}

$output = ['status' => $failed ? 'failed' : 'backup_restore_verified', 'backup_id' => $backupId,
    'backup_verified' => $manifest['backup_verified'], 'isolated_restore_verified' => $manifest['isolated_restore_verified'],
    'source_integrity_verified' => $manifest['source_integrity_verified'], 'code_media_verified' => $manifest['code_media_verified'],
    'tables' => $manifest['source_tables'], 'files' => $manifest['project_files'], 'clone_retained' => $manifest['clone_retained'],
    'source_database_mutated' => false, 'migrations_executed' => 0];
if ($failed) { $output['stage'] = $manifest['stage'] ?? $stage; $output['code'] = $manifest['code'] ?? 'E_BACKUP_RESTORE_FAILED';
    $output['primary_stage'] = $manifest['primary_stage'] ?? $stage; $output['primary_code'] = $manifest['primary_code'] ?? $output['code']; }
fwrite(STDOUT, json_encode($output, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
exit($failed ? 1 : 0);
