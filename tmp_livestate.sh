#!/bin/sh
cd ~/domains/imusepub.com/current || exit 1
rm -f storage/logs/pubtick.log
sh -c "'/opt/alt/php83/usr/bin/php' 'artisan' 'discussions:publish-scheduled' >> 'storage/logs/pubtick.log' 2>&1"
echo rc=$?
ls -l storage/logs/pubtick.log 2>/dev/null || echo nofile
echo ---content---
cat storage/logs/pubtick.log 2>/dev/null
echo ---probe---
php artisan tinker tmp_probe2stat.php 2>/dev/null | tail -2