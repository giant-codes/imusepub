#!/usr/bin/env bash
set -uo pipefail
LIVE="$HOME/domains/darkquora.com/public_html"
W=/tmp/wide; rm -rf "$W"; mkdir -p "$W"; cd "$W"

echo "=== the one URL that failed every run ==="
cat /tmp/ab/bad.5.txt 2>/dev/null || true
u=$(awk '{print $2}' /tmp/ab/bad.5.txt 2>/dev/null | head -1)
if [ -n "${u:-}" ]; then
    echo "retry 6x:"
    for i in 1 2 3 4 5 6; do
        printf '%s ' "$(curl -s -o /dev/null -w '%{http_code}' -H 'Host: darkquora.com' -H 'X-Forwarded-Proto: https' --max-time 30 "http://127.0.0.1$u")"
    done
    echo " $u"
    echo "--- error for it, if any ---"
    grep -ao "production.ERROR: .\{0,120\}" "$LIVE/storage/logs/laravel.log" | tail -2
fi

echo
echo "=== wider sample: 240 urls at P=5 ==="
grep -ho 'https://darkquora\.com[^<]*' "$LIVE"/public/sitemap-*.xml | sort -u | head -240 > urls.txt
echo "sample=$(wc -l < urls.txt)"
hit() {
    p="${1#https://darkquora.com}"
    c=$(curl -s -o /dev/null -w '%{http_code}' -H 'Host: darkquora.com' -H 'X-Forwarded-Proto: https' --max-time 30 "http://127.0.0.1$p")
    [ "$c" != "200" ] && echo "$c $p"
    true
}
export -f hit
xargs -a urls.txt -P 5 -d '\n' -I{} bash -c 'hit "$@"' _ {} > bad.txt 2>&1
echo "non200=$(wc -l < bad.txt)"
grep -o '^[0-9]*' bad.txt | sort | uniq -c
head -8 bad.txt
