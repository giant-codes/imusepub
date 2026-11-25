#!/bin/sh
cd ~/domains/imusepub.com/current || exit 1
M="mysql -N -B -u u709919885_imusepub -pAsiat@2904 u709919885_imusepub"
Q="SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE USER=\u0027u709919885_imusepub\u0027"
echo "per_user_now=$($M -e \"SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE USER LIKE \u0027u709919885%\u0027\")"
for i in 1 2 3 4 5 6 7 8 9 10; do php artisan tinker tmp_probeu.php >/dev/null 2>&1; done
echo "due_inserted"
( i=0; while [ $i -lt 60 ]; do $M -e "SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE USER LIKE \u0027u709919885%\u0027" 2>/dev/null; i=$((i+1)); sleep 0.2; done ) > /tmp/pk.txt &
/opt/alt/php83/usr/bin/php artisan discussions:publish-scheduled > /tmp/pub2.txt 2>&1
head -1 /tmp/pub2.txt
sleep 14
echo "per_user_peak_during_publish=$(sort -n /tmp/pk.txt | tail -1) (includes the sampler\u0027s own client)"
echo "publishes_done"