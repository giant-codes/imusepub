#!/usr/bin/env bash
set -uo pipefail
LIVE="$HOME/domains/darkquora.com/public_html"
cd "$LIVE"
echo "DB_PERSISTENT=$(grep '^DB_PERSISTENT=' .env || echo '(unset)')"
echo "DB_SOCKET=$(grep '^DB_SOCKET=' .env || echo '(unset)')"

echo "--- higher concurrency with persistence ON ---"
W=/tmp/p8; rm -rf "$W"; mkdir -p "$W"; cd "$W"
grep -ho 'https://darkquora\.com[^<]*' "$LIVE"/public/sitemap-*.xml | sort -u | head -200 > urls.txt
hit() {
    p="${1#https://darkquora.com}"
    c=$(curl -s -o /dev/null -w '%{http_code}' -H 'Host: darkquora.com' -H 'X-Forwarded-Proto: https' --max-time 30 "http://127.0.0.1$p")
    [ "$c" != "200" ] && echo "$c $p"
    true
}
export -f hit
xargs -a urls.txt -P 8 -d '\n' -I{} bash -c 'hit "$@"' _ {} > bad.txt 2>&1
echo "P=8 non200=$(wc -l < bad.txt) / 200"

echo "--- smoke ---"
for p in / /topics /people /what-is-carding /guides /about /user/ronaldtorres; do
    printf '%s %s\n' "$(curl -s -o /dev/null -w '%{http_code}' -H 'Host: darkquora.com' -H 'X-Forwarded-Proto: https' --max-time 30 "http://127.0.0.1$p")" "$p"
done

echo "--- error signatures in the log tail ---"
tail -300 "$LIVE/storage/logs/laravel.log" | grep -ao 'production.ERROR: SQLSTATE\[[^]]*\] \[[0-9]*\][^,]*' | sort | uniq -c
tail -300 "$LIVE/storage/logs/laravel.log" | grep -c 'gone away' || true
