#!/usr/bin/env bash
# Crawl every URL in every sitemap. Assert 200 + self-canonical apex + no robots block.
set -uo pipefail
LIVE="$HOME/domains/darkquora.com/public_html"
cd "$LIVE"
W=/tmp/crawl
rm -rf "$W"; mkdir -p "$W"; cd "$W"

for f in "$LIVE"/public/sitemap-*.xml; do
    grep -ho 'https://darkquora\.com[^<]*' "$f" || true
done | sort -u > urls.txt
echo "urls=$(wc -l < urls.txt)"

check() {
    u="$1"
    path="${u#https://darkquora.com}"
    h="$W/h.$$.tmp"; b="$W/b.$$.tmp"
    code=$(curl -s -D "$h" -o "$b" -w '%{http_code}' -H 'Host: darkquora.com' -H 'X-Forwarded-Proto: https' --max-time 30 "http://127.0.0.1$path" 2>>"$W/curl.err")
    can=$(grep -o '<link rel="canonical" href="[^"]*"' "$b" | head -1 | sed 's/.*href="//; s/"$//')
    rob=$(grep -o '<meta name="robots" content="[^"]*"' "$b" | head -1)
    xr=$(grep -i '^x-robots-tag' "$h" | tr -d '\r' || true)
    prob=""
    [ "$code" = "200" ] || prob="status=$code"
    [ "$can" = "$u" ] || prob="$prob canonical=[$can]"
    case "$rob" in *noindex*) prob="$prob meta-noindex";; esac
    case "$xr" in *noindex*) prob="$prob x-robots-noindex";; esac
    [ -n "$prob" ] && echo "$u =>$prob"
    rm -f "$h" "$b"
}
export -f check
export W

xargs -a urls.txt -P "${P:-16}" -d '\n' -I{} bash -c 'check "$@"' _ {} > failures.txt 2>&1
echo "failures=$(wc -l < failures.txt)"
echo "--- first 30 failures ---"
head -30 failures.txt
echo "--- done ---"
