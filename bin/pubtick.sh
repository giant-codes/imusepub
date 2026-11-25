#!/bin/bash
# Cron entry point for imusepub. One line:  * * * * * /home/u709919885/bin/pubtick.sh
# `schedule:run` spawns each event as a detached child; on this host those children exit
# silently (no output, no publish), so the publisher is invoked DIRECTLY under flock and
# `schedule:run` still handles every other job. publish() is idempotent, so a double call
# in the same minute is harmless.
cd /home/u709919885/domains/imusepub.com/current || exit 1
printf "TICK %s\n" "$(date -u +%FT%TZ)" >> $HOME/logs/schedule.log
flock -n /tmp/imusepub-publish.lock /opt/alt/php83/usr/bin/php artisan discussions:publish-scheduled >> $HOME/logs/publish-scheduled.log 2>&1
/usr/bin/php artisan schedule:run >> $HOME/logs/schedule.log 2>&1