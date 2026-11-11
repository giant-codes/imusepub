#!/usr/bin/env bash
# Post-deploy run for the carding3 batch (Series 14, fullz + binz). Runs from the live document root.
set -uo pipefail
cd /home/u709919885/domains/darkquora.com/public_html || exit 2

mkdir -p docs/darknet-discussions

echo "== build specs =="
php tools/build-carding3-specs.php
echo "== generate units =="
php tools/generate-carding3-discussions.php
echo "== import =="
php tools/import-darknet-discussions.php 'unit-cdx3-*.txt'

echo "== slugs =="
php tools/backfill-question-slugs.php

echo "== question likes =="
php tools/backfill-zero-question-likes.php

echo "== reply likes =="
php tools/backfill-zero-comment-likes.php

echo "== hub priority then promote =="
php tools/seed-hub-priority.php
php tools/promote-activity-batch.php

echo "== verify scores =="
php tools/seed-verify-scores.php

echo "== seo =="
php artisan seo:rank-backfill
php artisan seo:sanitize-replies
php artisan seo:sitemaps

echo "== materialise users =="
php tools/materialise-imported-users.php

echo "== cache =="
php artisan cache:forget pages.footer.stats
php artisan cache:forget feed.hero.stats
php artisan cache:forget pages.about.counts

echo "== state =="
php tools/_cdx3_verify.php

echo "ALL_DONE"
