#!/usr/bin/env bash
# Re-check only the URLs that failed, allowing one retry, so we separate
# transient DB connect failures from real breakage.
set -uo pipefail
cd "$HOME/domains/darkquora.com/public_html"
W=/tmp/crawl
grep 'status=500' "$W/failures.txt" | sed 's/ =>.*//' | sort -u > "$W/f500.txt"
echo "to_recheck=$(wc -l < "$W/f500.txt")"

check2() {
    u="$1"; p="${u#https://darkquora.com}"; h="$W/h2.$$"; b="$W/b2.$$"
    for attempt in 1 2 3; do
        code=$(curl -s -D "$h" -o "$b" -w '%{http_code}' -H 'Host: darkquora.com' -H 'X-Forwarded-Proto: https' --max-time 30 "http://127.0.0.1$p")
        [ "$code" = "200" ] && break
        sleep 1
    done
    can=$(grep -o '<link rel="canonical" href="[^"]*"' "$b" | head -1 | sed 's/.*href="//; s/"$//')
    rob=$(grep -o '<meta name="robots" content="[^"]*"' "$b" | head -1)
    prob=""
    [ "$code" = "200" ] || prob="status=$code"
    [ "$can" = "$u" ] || prob="$prob canonical=[$can]"
    case "$rob" in *noindex*) prob="$prob meta-noindex";; esac
    [ -n "$prob" ] && echo "$u =>$prob (after retries)"
    rm -f "$h" "$b"
}
export -f check2
export W
xargs -a "$W/f500.txt" -P "${P:-5}" -d '\n' -I{} bash -c 'check2 "$@"' _ {} > "$W/failures2.txt" 2>&1
echo "residual_failures=$(wc -l < "$W/failures2.txt")"
head -20 "$W/failures2.txt"
echo "--- done ---"
