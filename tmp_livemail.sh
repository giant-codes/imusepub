#!/bin/sh
cd ~/domains/imusepub.com/current || exit 1
echo ---before---
grep -E "^MAIL_MAILER|^QUEUE_CONNECTION|^MAIL_HOST" .env
grep -q "^MAIL_MAILER=\"log\"" .env || sed -i "s/^MAIL_MAILER=.*/MAIL_MAILER=\"log\"/" .env
echo ---after---
grep -E "^MAIL_MAILER|^QUEUE_CONNECTION" .env
php artisan config:clear >/dev/null 2>&1 && echo config_cleared
echo -n "jobs_queued="; mysql -N -B -u u709919885_imusepub -pAsiat@2904 u709919885_imusepub -e "SELECT COUNT(*) FROM jobs"
echo -n "failed_jobs="; mysql -N -B -u u709919885_imusepub -pAsiat@2904 u709919885_imusepub -e "SELECT COUNT(*) FROM failed_jobs"
echo -n "worker="; pgrep -c -f queue:work || echo 0
echo -n "schedulework="; pgrep -c -f schedule:work || echo 0
echo ---mailcheck---
php artisan realism:mail-check; echo rc=$?