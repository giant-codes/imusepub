#!/usr/bin/env bash
# Sitemap + feed assertions for the carding3 batch.
set -uo pipefail
cd /home/u709919885/domains/darkquora.com/public_html || exit 2

echo "== sitemap stats =="
echo "bytes=$(wc -c < public/sitemap-main.xml)"
echo "locs=$(grep -o '<loc>' public/sitemap-main.xml | wc -l)"
echo "fullz_locs=$(grep -o 'fullz[^<]*<' public/sitemap-main.xml | wc -l)"
echo "nonvbv_locs=$(grep -o 'non-vbv[^<]*<' public/sitemap-main.xml | wc -l)"

echo
echo "== 5 sample cdx3 slugs present in sitemap? =="
php -r 'require "vendor/autoload.php"; putenv("APP_CONFIG_CACHE=".__DIR__."/bootstrap/cache/config.php"); $a=require __DIR__."/bootstrap/app.php"; $a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); foreach(Illuminate\Support\Facades\DB::table("questions")->where("hub_priority",5)->whereNotNull("slug")->orderByDesc("id")->limit(5)->pluck("slug") as $s) echo $s, PHP_EOL;' 2>/dev/null > /tmp/s.txt
while read -r s; do
  if grep -q "/$s<" public/sitemap-main.xml; then echo "IN   $s"; else echo "OUT  $s"; fi
done < /tmp/s.txt

echo
echo "== homepage mentions of today's batch =="
curl -sS --max-time 25 https://darkquora.com/ -o /tmp/home.html
echo "bytes=$(wc -c < /tmp/home.html)"
n=0
while read -r s; do
  if grep -q "/$s" /tmp/home.html; then echo "HOME-HIT $s"; n=$((n+1)); fi
done < /tmp/s.txt
echo "hits=$n"

echo
echo "== robots / sitemap index =="
curl -sS -o /dev/null -w 'sitemap.xml http=%{http_code}\n' --max-time 20 https://darkquora.com/sitemap.xml

echo
echo "SMOKE2_DONE"
