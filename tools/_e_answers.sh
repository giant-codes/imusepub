#!/usr/bin/env bash
set -uo pipefail
cd "$HOME/domains/darkquora.com/public_html"
echo "--- all /answers/*/comments, single-threaded ---"
n=0; bad=0; codes=""
grep '/answers/' /tmp/crawl/recheck.txt > /tmp/crawl/ans.txt
while read -r u; do
    p="${u#https://darkquora.com}"
    c=$(curl -s -o /dev/null -w '%{http_code}' -H 'Host: darkquora.com' -H 'X-Forwarded-Proto: https' --max-time 30 "http://127.0.0.1$p")
    n=$((n+1))
    if [ "$c" != "200" ]; then bad=$((bad+1)); codes="$codes $c"; echo "BAD $c $p"; fi
done < /tmp/crawl/ans.txt
echo "answers_rechecked=$n not200=$bad codes:$codes"
