#!/usr/bin/env bash
# Intersection + surface probe against the ORIGIN (bypasses the edge cache).
set -uo pipefail
for p in reports reports/ storage storage/ sitemap.xml sitemap-main.xml public public/ app app/ docs docs/ vendor vendor/autoload.php topics topics/method about; do
    code=$(curl -s -o /dev/null -w '%{http_code}' -H 'Host: darkquora.com' -H 'X-Forwarded-Proto: https' --max-time 25 "http://127.0.0.1/$p")
    loc=$(curl -s -D - -o /dev/null -H 'Host: darkquora.com' -H 'X-Forwarded-Proto: https' --max-time 25 "http://127.0.0.1/$p" | tr -d '\r' | grep -i '^location:' | cut -c1-70)
    printf '%s /%s %s\n' "$code" "$p" "$loc"
done
