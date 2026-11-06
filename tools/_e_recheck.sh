#!/usr/bin/env bash
set -uo pipefail
cd "$HOME/domains/darkquora.com/public_html"

echo "--- last 3 error headlines ---"
grep -ao 'production.ERROR: .\{0,150\}' storage/logs/laravel.log | tail -3 || echo "(none)"
echo
echo "--- recheck the 500s, single-threaded, 40 of them ---"
n=0; still=0; ok=0
while read -r u; do
    p="${u#https://darkquora.com}"
    c=$(curl -s -o /dev/null -w '%{http_code}' -H 'Host: darkquora.com' -H 'X-Forwarded-Proto: https' --max-time 30 "http://127.0.0.1$p")
    n=$((n+1)); [ "$c" = "500" ] && still=$((still+1)); [ "$c" = "200" ] && ok=$((ok+1))
    [ "$n" -ge 40 ] && break
done < /tmp/crawl/recheck.txt
echo "rechecked=$n still500=$still not500=$ok"
