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

# Daily post-publish F/G at minute 07, so a divergence is found the day it happens rather than
# on day 90. Sitemaps first (a publish may have added URLs), then the day-scoped verdict line.
# FORCE_FG=1 (and FORCE_FG_DATE=YYYY-MM-DD) make it hand-testable without waiting for the minute.
if [ "$(date +%M)" = "07" ] || [ -n "$FORCE_FG" ]; then
  DAY="${FORCE_FG_DATE:-$(date -d yesterday +%Y-%m-%d)}"
  printf 'FG-RUN %s day=%s\n' "$(date -u +%FT%TZ)" "$DAY" >> $HOME/logs/fg.log
  /usr/bin/php artisan sitemap:generate >> $HOME/logs/fg.log 2>&1
  FG_DAY="$DAY" /opt/alt/php83/usr/bin/php artisan tinker bin/day-fg.php >> $HOME/logs/fg.log 2>&1
fi
