#!/bin/sh
cd ~/domains/imusepub.com/current || exit 1
/opt/alt/php83/usr/bin/php -d memory_limit=1G artisan realism:archive:dedupe --apply --tables=answers,comments --scope=visible --prod > /tmp/dd4.log 2>&1
echo rc=$? >> /tmp/dd4.log
echo DONE > /tmp/dd4_done