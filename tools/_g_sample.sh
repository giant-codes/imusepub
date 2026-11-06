#!/usr/bin/env bash
# Fixed-size parallel sample of live sitemap URLs, counting non-200 responses.
set -uo pipefail
W=/tmp/tsample
rm -rf "$W"; mkdir -p "$W"; cd "$W"
grep -ho 'https://darkquora\.com[^<]*' "$HOME"/domains/darkquora.com/public_html/public/sitemap-*.xml | sort -u | head -600 > urls.txt
echo "sample=$(wc -l < urls.txt)"

hit() {
    p="${1#https://darkquora.com}"
    c=$(curl -s -o /dev/null -w '%{http_code}' -H 'Host: darkquora.com' -H 'X-Forwarded-Proto: https' --max-time 30 "http://127.0.0.1$p")
    [ "$c" != "200" ] && echo "$c $p"
    true
}
export -f hit

xargs -a urls.txt -P 5 -d '\n' -I{} bash -c 'hit "$@"' _ {} > bad.txt 2>&1
echo "non200_in_sample=$(wc -l < bad.txt)"
echo "--- breakdown ---"
grep -o '^[0-9]*' bad.txt | sort | uniq -c
head -5 bad.txt
