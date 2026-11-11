#!/usr/bin/env bash
# Remote state check for the carding3 (Series 14) deploy.
set -uo pipefail
ROOT=/home/u709919885/domains/darkquora.com
LIVE=$ROOT/public_html

echo "== bare repo hooks =="
ls -1 "$ROOT/darkquora-deploy.git/hooks/" 2>/dev/null | grep -v '\.sample$' || echo "(no active hooks)"

echo "== tool/data prerequisites on live =="
cd "$LIVE" || exit 2
for f in \
  tools/import-darknet-discussions.php \
  tools/build-carding3-specs.php \
  tools/generate-carding3-discussions.php \
  tools/backfill-question-slugs.php \
  tools/backfill-zero-question-likes.php \
  tools/backfill-zero-comment-likes.php \
  tools/seed-hub-priority.php \
  tools/promote-activity-batch.php \
  tools/seed-verify-scores.php \
  tools/materialise-imported-users.php \
  tools/_cdx3_verify.php \
  tools/data/carding3-questions.txt \
  tools/data/carding3-voice.php ; do
  if [ -f "$f" ]; then echo "OK   $f"; else echo "MISS $f"; fi
done

echo "== unit files present =="
ls -1 docs/darknet-discussions/unit-cdx3-*.txt 2>/dev/null | wc -l

echo "== php =="
php -v | head -1
php -r 'echo "memory_limit=", ini_get("memory_limit"), " max_execution=", ini_get("max_execution_time"), PHP_EOL;'

echo "== free space =="
df -h "$ROOT" | tail -1

echo "== live http =="
curl -sS -o /dev/null -w 'http=%{http_code}\n' --max-time 20 https://darkquora.com/ || true

echo "CHECK_DONE"
