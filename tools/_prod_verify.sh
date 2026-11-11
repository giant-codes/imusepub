#!/usr/bin/env bash
# Post-run verification for the carding3 deploy on live.
set -uo pipefail
cd /home/u709919885/domains/darkquora.com/public_html || exit 2

echo "== tail of run log =="
tail -20 cdx3-prod.log
echo
echo "== ALL_DONE present? =="
grep -c 'ALL_DONE' cdx3-prod.log || true
echo
echo "== explicit verify =="
php tools/_cdx3_verify.php 2>&1
echo
echo "== parity probe =="
php tools/_parity_probe.php 2>&1
echo
echo "== live sample url =="
SLUG=$(php -r 'require "vendor/autoload.php"; putenv("APP_CONFIG_CACHE=".__DIR__."/bootstrap/cache/config.php"); $a=require __DIR__."/bootstrap/app.php"; $a->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); $s=Illuminate\Support\Facades\DB::table("questions")->whereNotNull("slug")->orderByDesc("id")->value("slug"); echo $s;' 2>/dev/null)
echo "slug=$SLUG"
curl -sS -o /dev/null -w 'http=%{http_code}\n' --max-time 25 "https://darkquora.com/$SLUG" || true
echo
echo "== units on live =="
ls -1 docs/darknet-discussions/unit-cdx3-*.txt 2>/dev/null | wc -l
echo
echo "VERIFY_DONE"
