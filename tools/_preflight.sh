#!/usr/bin/env bash
set -uo pipefail
ROOT="$HOME/domains/darkquora.com"
LIVE="$ROOT/public_html"
echo "=== PART 0 preflight ==="
echo "--- live path exists: $([ -d "$LIVE" ] && echo yes || echo NO)"
echo "--- .env present: $([ -f "$LIVE/.env" ] && echo yes || echo NO)"
if [ -f "$LIVE/.env" ]; then
  echo "--- key env values (values shown, secrets trimmed) ---"
  grep -E '^(APP_ENV|APP_DEBUG|APP_URL|DB_CONNECTION|DB_HOST|DB_PORT|DB_DATABASE|DB_USERNAME|SESSION_DRIVER|CACHE_STORE|QUEUE_CONNECTION)=' "$LIVE/.env"
  echo -n "APP_KEY looks valid: "
  grep -qE '^APP_KEY=base64:[A-Za-z0-9+/=]{40,}' "$LIVE/.env" && echo yes || echo NO
  echo -n "APP_KEY in .env: "
  grep -c '^APP_KEY=' "$LIVE/.env"
fi
echo "--- deployed marker: $(cat "$ROOT/.darkquora-deployed-commit" 2>/dev/null || echo none)"
echo "--- staging HEAD: $(git -C "$ROOT/darkquora-staging" rev-parse HEAD 2>/dev/null || echo none)"
echo "--- staging dirty: $(git -C "$ROOT/darkquora-staging" status --porcelain 2>/dev/null | wc -l) file(s)"
echo "--- live git-ish version file: $([ -f "$LIVE/artisan" ] && echo artisan-ok || echo NO-artisan)"
echo "--- db-backups dir: $(ls -1 "$ROOT/db-backups" 2>/dev/null | wc -l) file(s)"
echo "--- mysqldump: $(command -v mysqldump || echo NOT-FOUND)"
echo "--- disk free: $(df -h "$ROOT" | tail -1 | awk '{print $4}')"
