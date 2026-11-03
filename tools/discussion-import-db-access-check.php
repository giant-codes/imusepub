<?php

declare(strict_types=1);

// Approval-scoped, read-only connection check. No framework boot or application logger.
ini_set('display_errors', '0');
ini_set('log_errors', '0');
set_error_handler(static function (): never { throw new RuntimeException('E_DIAGNOSTIC_WARNING'); });
try {
    if (PHP_SAPI !== 'cli') { throw new RuntimeException('E_CLI_REQUIRED'); }
    $root = dirname(__DIR__);
    require $root.'/vendor/autoload.php';
    if (is_file($root.'/bootstrap/cache/config.php')) {
        $all = require $root.'/bootstrap/cache/config.php';
        $driver = $all['database']['default'] ?? '';
        $config = $all['database']['connections'][$driver] ?? [];
    } else {
        $env = Dotenv\Dotenv::parse((string) file_get_contents($root.'/.env'));
        $driver = $env['DB_CONNECTION'] ?? 'mysql';
        $config = ['host' => $env['DB_HOST'] ?? '', 'port' => $env['DB_PORT'] ?? '3306',
            'database' => $env['DB_DATABASE'] ?? '', 'username' => $env['DB_USERNAME'] ?? '',
            'password' => $env['DB_PASSWORD'] ?? '', 'url' => $env['DB_URL'] ?? null];
    }
    if ($driver !== 'mysql' || ! empty($config['url'])
        || ! in_array(strtolower((string) ($config['host'] ?? '')), ['localhost', '127.0.0.1', '::1'], true)
        || preg_match('/(^|[^a-z0-9])quesvi([^a-z0-9]|$)/i', (string) ($config['database'] ?? '')) !== 1) {
        throw new RuntimeException('E_TARGET_SCOPE');
    }
    $dsn = 'mysql:host='.$config['host'].';port='.($config['port'] ?? 3306).';dbname='.$config['database'].';charset=utf8mb4';
    $pdo = new PDO($dsn, (string) ($config['username'] ?? ''), (string) ($config['password'] ?? ''),
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 3]);
    $matches = hash_equals((string) $config['database'], (string) $pdo->query('SELECT DATABASE()')->fetchColumn());
    if (in_array($argv[1] ?? '', ['--clone-permission','--verify-clone'],true) && $matches) {
        $receipt=json_decode(file_get_contents('C:/Users/kikom/AppData/Local/QuesviImportPrivate/latest-target.json'),true,64,JSON_THROW_ON_ERROR);
        $candidate=$receipt['clone_database']??'';
        if(preg_match('/^quesvi_import_rehearsal_[a-f0-9]{16}$/D',$candidate)!==1)throw new RuntimeException('E_SCOPE');
        if(($argv[1]??'')==='--verify-clone'){
            try{$cloneDsn='mysql:host='.$config['host'].';port='.($config['port']??3306).';dbname='.$candidate.';charset=utf8mb4';
                $clonePdo=new PDO($cloneDsn,(string)$config['username'],(string)$config['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_TIMEOUT=>3]);
                $q=$clonePdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=?');$q->execute([$candidate]);
                echo json_encode(['status'=>'requested_clone_access_verified','tables'=>(int)$q->fetchColumn(),'writes'=>0,'application_rows_read'=>0]).PHP_EOL;exit(0);
            }catch(PDOException $e){$code=(int)($e->errorInfo[1]??0);$status=match($code){1044,1045=>'requested_clone_access_denied',1049=>'requested_clone_missing',default=>'requested_clone_unavailable'};
                echo json_encode(['status'=>$status,'writes'=>0,'application_rows_read'=>0]).PHP_EOL;exit(1);}
        }
        $canCreate=false;$global=false;
        foreach($pdo->query('SHOW GRANTS')->fetchAll(PDO::FETCH_COLUMN) as $grant){
            if(preg_match('/^GRANT (.+?) ON (.+?) TO /i',$grant,$m)!==1||preg_match('/ALL PRIVILEGES|\bCREATE\b/i',$m[1])!==1)continue;
            if($m[2]==='*.*'){$canCreate=true;$global=true;continue;}
            if(preg_match('/^`((?:``|[^`])+)`\.\*$/D',$m[2],$scope)!==1)continue;
            $pattern=str_replace('``','`',$scope[1]);$regex='';
            for($i=0;$i<strlen($pattern);$i++){if($pattern[$i]==='\\'&&isset($pattern[$i+1])){$regex.=preg_quote($pattern[++$i],'/');}elseif($pattern[$i]==='%')$regex.='.*';elseif($pattern[$i]==='_')$regex.='.';else $regex.=preg_quote($pattern[$i],'/');}
            if(preg_match('/^'.$regex.'$/iD',$candidate)===1)$canCreate=true;
        }
        echo json_encode(['status'=>'clone_permission_inspected','rehearsal_schema'=>$candidate,'can_create_requested_schema'=>$canCreate,'global_create_grant'=>$global,'writes'=>0,'application_rows_read'=>0]).PHP_EOL;exit(0);
    }
    if (($argv[1] ?? '') === '--backup-status' && $matches) {
        $q=$pdo->prepare("SELECT SUM(COMMAND='Query') AS active_queries, SUM(STATE LIKE '%lock%') AS lock_waits, SUM(COMMAND='Sleep') AS sleeping_connections FROM information_schema.PROCESSLIST WHERE DB=? AND ID<>CONNECTION_ID()");
        $q->execute([$config['database']]);$r=$q->fetch(PDO::FETCH_ASSOC);
        echo json_encode(['status'=>'backup_connection_state','active_queries'=>(int)$r['active_queries'],'lock_waits'=>(int)$r['lock_waits'],'sleeping_connections'=>(int)$r['sleeping_connections'],'writes'=>0]).PHP_EOL;exit(0);
    }
    if (($argv[1] ?? '') === '--inspect' && $matches) {
        $tableQuery = $pdo->prepare('SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=? AND TABLE_TYPE=\'BASE TABLE\'');
        $tableQuery->execute([$config['database']]); $tables = $tableQuery->fetchAll(PDO::FETCH_KEY_PAIR);
        $nonTransactional = count(array_filter($tables, static fn ($engine): bool => strtoupper((string) $engine) !== 'INNODB'));
        $migrationStates = [];
        foreach (['2026_10_30_000000_add_private_discussion_import_support','2026_10_30_001000_complete_historical_discussion_import'] as $name) {
            $exists = false;
            if (isset($tables['migrations'])) { $q=$pdo->prepare('SELECT COUNT(*) FROM migrations WHERE migration=?');$q->execute([$name]);$exists=(int)$q->fetchColumn()>0; }
            $migrationStates[] = $exists ? 'applied' : 'unapplied';
        }
        $grants = implode(' ', $pdo->query('SHOW GRANTS')->fetchAll(PDO::FETCH_COLUMN));
        $objectCounts=[];
        foreach (['VIEWS','ROUTINES','TRIGGERS','EVENTS'] as $kind) {
            $schemaColumn = $kind === 'ROUTINES' ? 'ROUTINE_SCHEMA' : ($kind === 'TRIGGERS' ? 'TRIGGER_SCHEMA' : ($kind === 'EVENTS' ? 'EVENT_SCHEMA' : 'TABLE_SCHEMA'));
            $q=$pdo->prepare('SELECT COUNT(*) FROM information_schema.'.$kind.' WHERE '.$schemaColumn.'=?');$q->execute([$config['database']]);$objectCounts[strtolower($kind)]=(int)$q->fetchColumn();
        }
        echo json_encode(['status'=>'metadata_inspected','destination_verified'=>true,
            'engine_family'=>str_contains(strtolower((string)$pdo->query('SELECT VERSION()')->fetchColumn()),'mariadb')?'MariaDB':'MySQL',
            'base_tables'=>count($tables),'non_innodb_tables'=>$nonTransactional,'import_migration_states'=>$migrationStates,
            'has_broad_or_create_grant'=>preg_match('/ALL PRIVILEGES|\bCREATE\b/i',$grants)===1,
            'database_object_counts'=>$objectCounts,
            'application_rows_read'=>0,'writes'=>0]).PHP_EOL;
        exit(0);
    }
    echo json_encode(['status' => $matches ? 'connected_destination_verified' : 'destination_mismatch',
        'read_only_metadata_check' => true, 'application_rows_read' => 0, 'writes' => 0]).PHP_EOL;
} catch (Throwable $failure) {
    $message = strtolower($failure->getMessage());
    $status = str_contains($message, '10013') || str_contains($message, 'permission denied') ? 'permission_denied'
        : (str_contains($message, '1045') || str_contains($message, 'access denied') ? 'authentication_denied'
        : (str_contains($message, '10061') || str_contains($message, 'refused') ? 'connection_refused'
        : (str_contains($message, '10060') || str_contains($message, 'timed out') ? 'timeout' : 'unavailable')));
    echo json_encode(['status' => $status, 'read_only_metadata_check' => true, 'application_rows_read' => 0, 'writes' => 0]).PHP_EOL;
    exit(1);
} finally { restore_error_handler(); }
