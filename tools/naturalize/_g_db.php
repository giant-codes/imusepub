<?php

declare(strict_types=1);

/** Report DB connection mode and server limits. Read-only. */

$env = [];
foreach (file(__DIR__.'/.env') as $l) {
    if (preg_match('/^([A-Z_]+)=(.*)$/', trim($l), $m)) {
        $env[$m[1]] = trim($m[2], "\"'");
    }
}

$host = $env['DB_HOST'] ?? '(unset)';
$port = $env['DB_PORT'] ?? '(unset)';
$sock = $env['DB_SOCKET'] ?? '(absent)';

echo 'DB_HOST   = '.$host.PHP_EOL;
echo 'DB_PORT   = '.$port.PHP_EOL;
echo 'DB_SOCKET = '.($sock === '' ? '(empty -> no socket configured)' : $sock).PHP_EOL;

$dsn = 'mysql:host='.$host.';port='.($port ?: 3306).';dbname='.$env['DB_DATABASE'];
echo 'PDO DSN   = '.preg_replace('/dbname=.*$/', 'dbname=...', $dsn).PHP_EOL;
echo 'transport = '.(str_contains($dsn, 'port=') && $sock === '(absent)' ? 'TCP (port present, no socket)' : 'socket').PHP_EOL;

$pdo = new PDO($dsn, $env['DB_USERNAME'], $env['DB_PASSWORD']);
foreach (['max_connections', 'max_user_connections', 'wait_timeout', 'interactive_timeout', 'thread_cache_size', 'version', 'have_ssl'] as $v) {
    $r = $pdo->query('SHOW VARIABLES LIKE '.$pdo->quote($v))->fetch(PDO::FETCH_ASSOC);
    echo str_pad($v, 24).' = '.($r['Value'] ?? '(n/a)').PHP_EOL;
}
$r = $pdo->query('SELECT @@hostname, @@port, @@socket, @@datadir')->fetch(PDO::FETCH_ASSOC);
echo 'server hostname/port/socket = '.json_encode(array_slice($r, 0, 3)).PHP_EOL;
$r = $pdo->query('SHOW STATUS LIKE "Threads_connected"')->fetch(PDO::FETCH_ASSOC);
echo str_pad('threads_connected', 24).' = '.$r['Value'].PHP_EOL;
$r = $pdo->query('SELECT COUNT(*) c FROM information_schema.processlist')->fetch(PDO::FETCH_ASSOC);
echo str_pad('processlist_total', 24).' = '.$r['c'].PHP_EOL;
$stmt = $pdo->prepare('SELECT COUNT(*) c FROM information_schema.processlist WHERE user = ?');
$stmt->execute([$env['DB_USERNAME']]);
echo str_pad('connections_db_user', 24).' = '.$stmt->fetch(PDO::FETCH_ASSOC)['c'].PHP_EOL;
