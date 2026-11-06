#!/usr/bin/env bash
set -uo pipefail
LIVE="$HOME/domains/darkquora.com/public_html"
cd "$LIVE"

echo "--- .env sanity (values only) ---"
grep -E '^(APP_ENV|APP_DEBUG|APP_URL|APP_KEY)=' .env | sed -e 's/\(APP_KEY=\).*/\1<set>/'

echo "--- migrate --force ---"
php artisan migrate --force 2>&1 | tail -20

echo "--- pending migrations after ---"
php artisan migrate:status 2>&1 | grep -c Pending || true

echo "--- sitemaps ---"
php artisan seo:sitemaps 2>&1 | tail -5

echo "--- caches ---"
php artisan optimize:clear 2>&1 | tail -3
php artisan config:cache 2>&1 | tail -2
php artisan route:cache 2>&1 | tail -2
php artisan view:cache 2>&1 | tail -2

echo "--- up ---"
php artisan up 2>&1 | tail -2
ls -l storage/framework/down 2>/dev/null || echo "no down file (good)"

echo "--- origin smoke ---"
for p in / /about /sitemap.xml /what-is-carding /topics /robots.txt /login /signup; do
  code=$(curl -s -o /dev/null -w '%{http_code}' -H 'Host: darkquora.com' -H 'X-Forwarded-Proto: https' --max-time 25 "http://127.0.0.1$p")
  echo "$code $p"
done
