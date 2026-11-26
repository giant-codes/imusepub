#!/bin/sh
echo "due=$(/opt/alt/php83/usr/bin/php $HOME/domains/imusepub.com/current/artisan realism:due)"
if [ 0 -gt -1 ]; then echo cmp_gt_ok; else echo cmp_gt_failed; fi
echo before=$(grep -c STALE $HOME/logs/schedule.log)
PUBTICK_STALE=-1 $HOME/bin/pubtick.sh
echo exit=$?
echo after=$(grep -c STALE $HOME/logs/schedule.log)
grep -a STALE $HOME/logs/schedule.log | tail -2
echo --- tail of log ---
tail -5 $HOME/logs/schedule.log