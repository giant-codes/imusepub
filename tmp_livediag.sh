#!/bin/sh
cd ~/domains/imusepub.com/current || exit 1
cp -f routes/console.php /tmp/console.php.bak
perl -pi -e "s/withoutOverlapping\(5\);$/withoutOverlapping(5)->appendOutputTo(storage_path('logs/pubtick.log'));/" routes/console.php
grep -n publish-scheduled routes/console.php
rm -f storage/logs/pubtick.log
php artisan tinker tmp_probe3.php
echo ---schedule-run---
php artisan schedule:run
sleep 8
echo ---child-output---
cat storage/logs/pubtick.log 2>/dev/null || echo none