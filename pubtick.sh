#!/bin/bash
cd /home/u709919885/domains/imusepub.com/current || exit 1
printf 'TICK %s\n' "$(date -u +%FT%TZ)" >> /home/u709919885/logs/schedule.log
/usr/bin/php artisan schedule:run >> /home/u709919885/logs/schedule.log 2>&1
