#!/usr/bin/env bash
set -uo pipefail
LIVE="$HOME/domains/darkquora.com/public_html"
ROOT="$HOME/domains/darkquora.com"
echo "--- APP_KEY diagnostics ---"
awk -F= '/^APP_KEY=/{v=$2; gsub(/"/,"",v); print "prefix=" substr(v,1,7); print "total_length=" length(v); print "base64_prefix=" (v ~ /^base64:/ ? "yes" : "NO")}' "$LIVE/.env"
echo "--- laravel resolves the key? ---"
cd "$LIVE" && php -r 'require "vendor/autoload.php"; $a=require "bootstrap/app.php"; $c=$a->make("config"); echo "app.key set: ".(empty($c->get("app.key"))?"NO":"yes")."\n"; echo "key length: ".strlen((string)$c->get("app.key"))."\n"; echo "app.url: ".$c->get("app.url")."\n";' 2>&1
echo "--- pending migrations count ---"
cd "$LIVE" && php artisan migrate:status 2>&1 | grep -c 'Pending' || true
echo "--- deployed marker short: $(cut -c1-12 "$ROOT/.darkquora-deployed-commit" 2>/dev/null)"
echo "--- db-backups ---"
ls -lh "$ROOT/db-backups" 2>/dev/null | tail -5
