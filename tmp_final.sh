#!/bin/sh
cd ~/domains/imusepub.com/current || exit 1
rm -f storage/logs/publish-scheduled.log
php artisan tinker tmp_probeu.php
echo ---tick---
~/bin/pubtick.sh
echo ---wait---
sleep 15
echo ---publish-log---
cat storage/logs/publish-scheduled.log 2>/dev/null || echo NOLOG
echo ---probe-states---
php artisan tinker tmp_probe2stat.php 2>/dev/null | tail -3