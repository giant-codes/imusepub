#!/usr/bin/env bash
# Switch the app from TCP to the local MySQL socket (same host, verified reachable).
set -uo pipefail
cd "$HOME/domains/darkquora.com/public_html"

stamp=$(date +%Y%m%d-%H%M%S)
cp -a .env ".env.bak-$stamp"
echo "backed up .env -> .env.bak-$stamp"

if grep -q '^DB_SOCKET=' .env; then
    sed -i "s|^DB_SOCKET=.*|DB_SOCKET=/var/lib/mysql/mysql.sock|" .env
    echo "DB_SOCKET updated"
else
    # insert right after DB_PORT so the DB block stays readable
    sed -i "s|^DB_PORT=.*|&\nDB_SOCKET=/var/lib/mysql/mysql.sock|" .env
    echo "DB_SOCKET added"
fi
grep -E '^DB_(HOST|PORT|SOCKET|DATABASE)=' .env

php artisan config:clear >/dev/null 2>&1
php artisan optimize:clear >/dev/null 2>&1
php artisan config:cache >/dev/null 2>&1
echo "caches rebuilt"

echo "--- effective mode ---"
php -r '$e=[];foreach(file(".env") as $l){if(preg_match("/^([A-Z_]+)=(.*)$/",trim($l),$m))$e[$m[1]]=trim($m[2],"\"'\''");}
echo "socket=[".($e["DB_SOCKET"]??"")."] -> DSN uses ".(($e["DB_SOCKET"]??"")!==""?"unix_socket (TCP bypassed)":"host:port TCP").PHP_EOL;'

echo "--- smoke through the app ---"
for p in / /topics /what-is-carding /people; do
    c=$(curl -s -o /dev/null -w '%{http_code}' -H 'Host: darkquora.com' -H 'X-Forwarded-Proto: https' --max-time 30 "http://127.0.0.1$p")
    echo "$c $p"
done
php artisan tinker --execute 'echo "db_ok=".(DB::selectOne("SELECT 1 x")->x === 1 ? "yes" : "no").PHP_EOL;' 2>&1 | tail -2
