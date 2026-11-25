#!/bin/sh
cd ~/domains/imusepub.com/current || exit 1
php artisan tinker --execute="echo \"stale_jobs=\".DB::table(\"jobs\")->count().PHP_EOL;" >/dev/null 2>&1
php artisan tinker --execute="echo \"cleared=\".DB::table(\"jobs\")->delete().\" left=\".DB::table(\"jobs\")->count().PHP_EOL;"