#!/usr/bin/env bash
# Live smoke test for the freshly deployed carding3 batch.
set -uo pipefail
cd /home/u709919885/domains/darkquora.com/public_html || exit 2

echo "== sitemap coverage =="
ls -l public/sitemap-main.xml | awk '{print $5, $9}'
grep -c '<loc>' public/sitemap-main.xml
grep -c 'fullz' public/sitemap-main.xml || true

echo
echo "== newest 8 slugs =="
php -r 'require "vendor/autoload.php"; putenv("APP_CONFIG_CACHE=".__DIR__."/bootstrap/cache/config.php"); $a=require __DIR__."/bootstrap/app.php"; $a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); foreach(Illuminate\Support\Facades\DB::table("questions")->where("hub_priority",5)->whereNotNull("slug")->orderByDesc("id")->limit(8)->pluck("slug") as $s) echo $s, PHP_EOL;' 2>/dev/null

echo
echo "== live http per slug =="
php -r 'require "vendor/autoload.php"; putenv("APP_CONFIG_CACHE=".__DIR__."/bootstrap/cache/config.php"); $a=require __DIR__."/bootstrap/app.php"; $a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); foreach(Illuminate\Support\Facades\DB::table("questions")->where("hub_priority",5)->whereNotNull("slug")->orderByDesc("id")->limit(5)->pluck("slug") as $s) echo $s, PHP_EOL;' 2>/dev/null > /tmp/slugs.txt
while read -r s; do
  code=$(curl -sS -o /tmp/page.html -w '%{http_code}' --max-time 25 "https://darkquora.com/$s")
  ans=$(grep -o 'data-answer-count="[0-9]*"' /tmp/page.html | head -1)
  printf '%s http=%s %s bytes=%s\n' "$s" "$code" "$ans" "$(wc -c < /tmp/page.html)"
done < /tmp/slugs.txt

echo
echo "== feed leading batch =="
curl -sS --max-time 25 https://darkquora.com/ -o /tmp/home.html
grep -o 'href="/[a-z0-9-]\{20,\}"' /tmp/home.html | head -8

echo
echo "SMOKE_DONE"
