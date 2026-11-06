<?php

declare(strict_types=1);

/** Is the DB reachable over the local socket from the web node? Read-only. */

$webNode = gethostname();
echo 'web node hostname = '.$webNode.PHP_EOL;

$sock = '/var/lib/mysql/mysql.sock';
echo 'socket present on web node = '.(file_exists($sock) ? 'yes' : 'no').' ('.$sock.')'.PHP_EOL;

$env = [];
foreach (file(__DIR__.'/.env') as $l) {
    if (preg_match('/^([A-Z_]+)=(.*)$/', trim($l), $m)) {
        $env[$m[1]] = trim($m[2], "\"'");
    }
}

// current: TCP
$t0 = microtime(true);
$tcp = new PDO('mysql:host='.$env['DB_HOST'].';port='.$env['DB_PORT'].';dbname='.$env['DB_DATABASE'], $env['DB_USERNAME'], $env['DB_PASSWORD']);
$tcp->query('SELECT 1')->fetch();
$tcpMs = round((microtime(true) - $t0) * 1000, 1);
echo 'TCP connect+query  = '.$tcpMs.' ms'.PHP_EOL;
$r = $tcp->query('SHOW STATUS LIKE "Connections"')->fetch(PDO::FETCH_ASSOC);
echo 'server connections = '.$r['Value'].PHP_EOL;

// candidate: socket
try {
    $t0 = microtime(true);
    $unix = new PDO('mysql:unix_socket='.$sock.';dbname='.$env['DB_DATABASE'], $env['DB_USERNAME'], $env['DB_PASSWORD']);
    $unix->query('SELECT 1')->fetch();
    $unixMs = round((microtime(true) - $t0) * 1000, 1);
    echo 'socket connect+query = '.$unixMs.' ms'.PHP_EOL;
    echo 'VERDICT: socket works from the web node'.PHP_EOL;
} catch (Throwable $e) {
    echo 'socket FAILED: '.$e->getMessage().PHP_EOL;
    echo 'VERDICT: DB is on a different node; TCP is required'.PHP_EOL;
}
