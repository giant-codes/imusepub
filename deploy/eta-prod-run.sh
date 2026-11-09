#!/usr/bin/env bash
# Post-deploy repair for empty threads (tools/ensure-thread-answers.php). Runs from the live root.
set -uo pipefail
cd /home/u709919885/domains/darkquora.com/public_html || exit 2

echo "== ensure answers =="
php tools/ensure-thread-answers.php --execute

echo "== likes =="
php tools/backfill-zero-question-likes.php
php tools/backfill-zero-comment-likes.php

echo "== seo =="
php artisan seo:rank-backfill
php artisan seo:sanitize-replies
php artisan seo:sitemaps

echo "== materialise =="
php tools/materialise-imported-users.php

echo "== cache =="
php artisan cache:forget pages.footer.stats
php artisan cache:forget feed.hero.stats
php artisan cache:forget pages.about.counts

echo "ALL_DONE"
