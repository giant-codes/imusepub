#!/bin/sh
cp -f $HOME/logs/schedule.log /tmp/sched.before
cd $HOME || exit 1
PUBTICK_ARTISAN=/nonexistent/php PUBTICK_PHP=/nonexistent/php $HOME/bin/pubtick.sh
echo exit=$?
echo ---added---
diff /tmp/sched.before $HOME/logs/schedule.log | grep -a "^>" | head -8