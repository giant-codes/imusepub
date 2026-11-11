#!/usr/bin/env bash
# Confirm answers + reply trees render on live carding3 threads.
set -uo pipefail
cd /home/u709919885/domains/darkquora.com/public_html || exit 2

php -r 'require "vendor/autoload.php"; putenv("APP_CONFIG_CACHE=".__DIR__."/bootstrap/cache/config.php"); $a=require __DIR__."/bootstrap/app.php"; $a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); foreach(Illuminate\Support\Facades\DB::table("questions")->where("hub_priority",5)->whereNotNull("slug")->orderByDesc("id")->limit(3)->get(["slug","id"]) as $q) echo $q->slug, "|", $q->id, PHP_EOL;' 2>/dev/null > /tmp/s4.txt

while IFS='|' read -r s qid; do
  [ -n "$s" ] || continue
  case "$s" in *" "*) continue ;; esac
  curl -sS --max-time 25 "https://darkquora.com/$s" -o /tmp/p.html
  echo "--- $s (qid=$qid)"
  echo "  answer_cards=$(grep -o 'q-answer-card' /tmp/p.html | wc -l)"
  echo "  answer_anchors=$(grep -o 'answer-[0-9][0-9]*' /tmp/p.html | wc -l)"
  echo "  reply_tokens=$(grep -o 'q-comment' /tmp/p.html | wc -l)"
  echo "  msg_author=$(grep -o 'q-author' /tmp/p.html | wc -l)"
  echo "  title=$(grep -o '<title>[^<]*' /tmp/p.html | head -1)"
done < /tmp/s4.txt

echo RENDER2_DONE
