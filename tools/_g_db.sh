#!/usr/bin/env bash
set -uo pipefail
cd "$HOME/domains/darkquora.com/public_html"

echo "=== .env: keys present (values masked) ==="
grep -E '^[A-Z_]+=' .env | sed -E 's/=(.{0,3}).*/=\1***/' | head -40

echo
echo "=== DB_* keys exactly as configured (host/port/socket are not secret) ==="
grep -E '^(DB_CONNECTION|DB_HOST|DB_PORT|DB_DATABASE|DB_SOCKET|DB_USERNAME)=' .env

echo
echo "=== is DB_SOCKET set? ==="
php -r '
$env = [];
foreach (file(".env") as $l) { if (preg_match("/^([A-Z_]+)=(.*)$/", trim($l), $m)) { $env[$m[1]] = trim($m[2], "\"'"); } }
echo "DB_HOST=".($env["DB_HOST"] ?? "(unset)").PHP_EOL;
echo "DB_PORT=".($env["DB_PORT"] ?? "(unset)").PHP_EOL;
echo "DB_SOCKET=".(($env["DB_SOCKET"] ?? "") === "" ? "(empty -> no socket)" : $env["DB_SOCKET"]).PHP_EOL;
'

echo
echo "=== mysql server limits ==="
php -r '
$env = [];
foreach (file(".env") as $l) { if (preg_match("/^([A-Z_]+)=(.*)$/", trim($l), $m)) { $env[$m[1]] = trim($m[2], "\"'"); } }
$pdo = new PDO("mysql:host=".$env["DB_HOST"].";port=".($env["DB_PORT"] ?: 3306).";dbname=".$env["DB_DATABASE"], $env["DB_USERNAME"], $env["DB_PASSWORD"]);
foreach (["max_connections","wait_timeout","interactive_timeout","max_user_connections","thread_cache_size","version"] as $v) {
    $r = $pdo->query("SHOW VARIABLES LIKE ".$pdo->quote($v))->fetch();
    echo str_pad($v, 24)." = ".$r["Value"].PHP_EOL;
}
$r = $pdo->query("SHOW STATUS LIKE \"Threads_connected\"")->fetch();
echo str_pad("threads_connected", 24)." = ".$r["Value"].PHP_EOL;
$r = $pdo->query("SELECT @@hostname, @@port, @@socket")->fetch();
echo "server hostname/port/socket = ".json_encode($r).PHP_EOL;
$r = $pdo->query("SELECT COUNT(*) c FROM information_schema.processlist WHERE user = ".$pdo->quote($env["DB_USERNAME"]))->fetch();
echo "connections for this db user = ".$r["c"].PHP_EOL;
'

echo
echo "=== how does the app connect? (Laravel DSN as built) ==="
php artisan tinker --execute 'echo "host=".config("database.connections.mysql.host")." port=".config("database.connections.mysql.port")." socket=[".config("database.connections.mysql.unix_socket")."]".PHP_EOL;' 2>&1 | tail -3
