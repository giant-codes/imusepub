#!/usr/bin/env bash
# Final end-to-end parity + health check.
set -uo pipefail
ROOT=/home/u709919885/domains/darkquora.com
cd "$ROOT/public_html" || exit 2

echo "== deployed marker =="
cat "$ROOT/.darkquora-deployed-commit" 2>/dev/null
echo
echo "== staging head =="
git -C "$ROOT/darkquora-staging" rev-parse HEAD
echo
echo "== live tree dirty? =="
git -C "$ROOT/darkquora-staging" status --porcelain | wc -l
echo
echo "== parity subset proof (local max ids) =="
php -d memory_limit=1G tools/_parity_subset.php 16414 290538 7079651 10394 2>&1
echo
echo "== sitemap =="
echo "locs=$(grep -o '<loc>' public/sitemap-main.xml | wc -l)"
echo "carding3_slugs_in_sitemap(approx)=$(grep -o '/[a-z0-9-]*fullz[a-z0-9-]*<' public/sitemap-main.xml | wc -l)"
echo
echo "== http health =="
for u in '' 'what-is-the-difference-between-a-uk-fullz-and-a-uk-log' 'topics/fullz' 'topics/bins' 'sitemap-main.xml'; do
  printf '  /%s -> %s\n' "$u" "$(curl -sS -o /dev/null -w '%{http_code}' --max-time 20 "https://darkquora.com/$u")"
done
echo
echo "== newest 3 slugs from the batch =="
php -r 'require "vendor/autoload.php"; putenv("APP_CONFIG_CACHE=".__DIR__."/bootstrap/cache/config.php"); $a=require __DIR__."/bootstrap/app.php"; $a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); foreach(Illuminate\Support\Facades\DB::table("questions")->where("hub_priority",5)->whereNotNull("slug")->orderByDesc("id")->limit(3)->pluck("slug") as $s) echo "  https://darkquora.com/$s", PHP_EOL;' 2>/dev/null
echo FINAL_DONE
