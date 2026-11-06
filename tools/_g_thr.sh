#!/usr/bin/env bash
set -uo pipefail
W=/tmp/thr; rm -rf "$W"; mkdir -p "$W"; cd "$W"
grep -ho 'https://darkquora\.com[^<]*' "$HOME"/domains/darkquora.com/public_html/public/sitemap-*.xml | sort -u | grep '/answers/' | head -40 > urls.txt
hit() {
    p="${1#https://darkquora.com}"
    c=$(curl -s -o /dev/null -w '%{http_code}' -H 'Host: darkquora.com' -H 'X-Forwarded-Proto: https' --max-time 30 "http://127.0.0.1$p")
    [ "$c" != "200" ] && echo "$c $p"
    true
}
export -f hit
for p in 1 2 3 4 6 8 12; do
    xargs -a urls.txt -P "$p" -d '\n' -I{} bash -c 'hit "$@"' _ {} > "bad.$p.txt" 2>&1
    n=$(wc -l < "bad.$p.txt")
    pct=$(( n * 100 / 40 ))
    echo "P=$p urls=40 non200=$n (${pct}%)"
done
echo "--- error signature at the highest concurrency ---"
grep -ao 'production.ERROR: .\{0,90\}' "$HOME"/domains/darkquora.com/public_html/storage/logs/laravel.log | tail -2
