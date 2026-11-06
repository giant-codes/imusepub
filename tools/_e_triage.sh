#!/usr/bin/env bash
set -uo pipefail
cd "$HOME/domains/darkquora.com/public_html"
grep 'status=500' /tmp/crawl/failures.txt | sed 's/ =>.*//' | sort -u > /tmp/crawl/f500.txt
n=0; bad=0
while read -r u; do
    p="${u#https://darkquora.com}"
    c=$(curl -s -o /tmp/crawl/one.html -w '%{http_code}' -H 'Host: darkquora.com' -H 'X-Forwarded-Proto: https' --max-time 30 "http://127.0.0.1$p")
    n=$((n+1))
    if [ "$c" != "200" ]; then bad=$((bad+1)); echo "STILLBAD $c $p"; fi
    [ "$n" -ge 25 ] && break
done < /tmp/crawl/f500.txt
echo "checked=$n stillbad=$bad"
echo "--- last 5 error headlines ---"
grep -ao 'production.ERROR: .\{0,140\}' storage/logs/laravel.log | tail -5
