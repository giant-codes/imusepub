#!/usr/bin/env bash
set -uo pipefail
LIVE="$HOME/domains/darkquora.com/public_html"
cp -a "$LIVE/.htaccess" "$LIVE/.htaccess.bak-broken-apibase" || exit 1
echo "backed up broken -> .htaccess.bak-broken-apibase"
cp -a /tmp/new_htaccess "$LIVE/.htaccess" || exit 1
echo "written $(wc -l < "$LIVE/.htaccess") lines"
echo "===== sanity greps ====="
grep -n 'RewriteBase' "$LIVE/.htaccess" || echo "no RewriteBase (good)"
grep -c 'darkquora/public' "$LIVE/.htaccess"
echo "===== origin smoke (Host header, https proto) ====="
for p in / /about /sitemap.xml /what-is-carding /assets/js/feed-infinite.js /robots.txt; do
  code=$(curl -s -o /dev/null -w '%{http_code}' -H 'Host: darkquora.com' -H 'X-Forwarded-Proto: https' --max-time 20 "http://127.0.0.1$p")
  echo "$code $p"
done
echo "===== legacy redirect check ====="
curl -s -o /dev/null -w 'index.php -> %{http_code} %{redirect_url}\n' -H 'Host: darkquora.com' -H 'X-Forwarded-Proto: https' --max-time 20 http://127.0.0.1/index.php
