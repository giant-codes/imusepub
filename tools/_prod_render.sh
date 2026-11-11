#!/usr/bin/env bash
# Confirm engagement renders on live carding3 threads.
set -uo pipefail
cd /home/u709919885/domains/darkquora.com/public_html || exit 2

php -r 'require "vendor/autoload.php"; putenv("APP_CONFIG_CACHE=".__DIR__."/bootstrap/cache/config.php"); $a=require __DIR__."/bootstrap/app.php"; $a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); foreach(Illuminate\Support\Facades\DB::table("questions")->where("hub_priority",5)->whereNotNull("slug")->orderByDesc("id")->limit(3)->pluck("slug") as $s) echo $s, PHP_EOL;' 2>/dev/null > /tmp/s3.txt

while read -r s; do
  curl -sS --max-time 25 "https://darkquora.com/$s" -o /tmp/p.html
  echo "--- $s"
  echo "  bytes=$(wc -c < /tmp/p.html)"
  echo "  answers_shown=$(grep -o 'class="answer-card' /tmp/p.html | wc -l)"
  echo "  like_labels=$(grep -o 'aria-label="[^"]*ike[^"]*"' /tmp/p.html | wc -l)"
  echo "  like_numbers=$(grep -oE '>[0-9]{2,4}</' /tmp/p.html | wc -l)"
  echo "  reply_blocks=$(grep -o 'class="comment' /tmp/p.html | wc -l)"
  echo "  title=$(grep -o '<title>[^<]*' /tmp/p.html | head -1 | cut -c8-90)"
done < /tmp/s3.txt

echo RENDER_DONE
