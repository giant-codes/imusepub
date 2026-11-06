#!/usr/bin/env bash
set -uo pipefail
cd "$HOME/domains/darkquora.com/public_html"
for p in /answers/112554/comments /answers/11269/comments /answers/10955/comments /answers/113246/comments; do
    c=$(curl -s -o /dev/null -w '%{http_code}' -H 'Host: darkquora.com' -H 'X-Forwarded-Proto: https' --max-time 30 "http://127.0.0.1$p")
    echo "$c $p"
done
echo "--- last 4 error headlines ---"
grep -ao 'production.ERROR: .\{0,200\}' storage/logs/laravel.log | tail -4
echo "--- error types in the last 400 log lines ---"
tail -400 storage/logs/laravel.log | grep -o 'production.ERROR: [A-Za-z\\]*' | sort | uniq -c
