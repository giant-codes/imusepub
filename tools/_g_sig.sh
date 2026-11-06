#!/usr/bin/env bash
set -uo pipefail
cd "$HOME/domains/darkquora.com/public_html"
W=/tmp/sig; rm -rf "$W"; mkdir -p "$W"; cd "$W"

php -r '$e=[];foreach(file("/home/u709919885/domains/darkquora.com/public_html/.env") as $l){if(preg_match("/^([A-Z_]+)=(.*)$/",trim($l),$m))$e[$m[1]]=trim($m[2],"\"'\''");}
file_put_contents("/tmp/sig/dbu",$e["DB_USERNAME"]);file_put_contents("/tmp/sig/dbp",$e["DB_PASSWORD"]);'
DBU=$(cat dbu); DBP=$(cat dbp)
Q() { mysql -u "$DBU" -p"$DBP" -N -B -e "$1" 2>/dev/null; }

echo "=== configured DB connections in the app ==="
grep -nE "^        '[a-z0-9_]+' => \[" config/database.php | head -12

echo
echo "=== server-side connect counters BEFORE a burst ==="
Q "SHOW GLOBAL STATUS LIKE 'Aborted_connects'"
Q "SHOW GLOBAL STATUS LIKE 'Connections'"
echo "threads_connected_global=$(Q "SHOW STATUS LIKE 'Threads_connected'" | awk '{print $2}')"
echo "max_used_connections=$(Q "SHOW STATUS LIKE 'Max_used_connections'" | awk '{print $2}')"
echo "max_connections=$(Q "SHOW VARIABLES LIKE 'max_connections'" | awk '{print $2}')"
echo "max_user_connections=$(Q "SHOW VARIABLES LIKE 'max_user_connections'" | awk '{print $2}')"

grep -ho 'https://darkquora\.com[^<]*' "$HOME"/domains/darkquora.com/public_html/public/sitemap-*.xml | sort -u | grep '/answers/' | head -60 > urls.txt
hit() {
    p="${1#https://darkquora.com}"
    c=$(curl -s -o /dev/null -w '%{http_code}' -H 'Host: darkquora.com' -H 'X-Forwarded-Proto: https' --max-time 30 "http://127.0.0.1$p")
    [ "$c" != "200" ] && echo "$c $p"
    true
}
export -f hit
xargs -a urls.txt -P 5 -d '\n' -I{} bash -c 'hit "$@"' _ {} > bad.txt 2>&1
echo
echo "=== burst at P=5: non200=$(wc -l < bad.txt) ==="
echo "=== counters AFTER ==="
Q "SHOW GLOBAL STATUS LIKE 'Aborted_connects'"
Q "SHOW GLOBAL STATUS LIKE 'Connections'"
echo "max_used_connections=$(Q "SHOW STATUS LIKE 'Max_used_connections'" | awk '{print $2}')"
echo
echo "=== lve / limits ==="
ls /proc/lve/list 2>/dev/null && head -3 /proc/lve/list || echo "no /proc/lve/list"
command -v lveinfo >/dev/null && lveinfo -v 2>/dev/null | head -12 || echo "no lveinfo"
echo "open file limit (soft/hard): $(ulimit -Sn)/$(ulimit -Hn)"
