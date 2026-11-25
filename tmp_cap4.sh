#!/bin/sh
cd ~/domains/imusepub.com/current || exit 1
M="mysql -N -B -u u709919885_imusepub -pAsiat@2904 u709919885_imusepub"
C="SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE USER LIKE \"u709919885%\""
echo "per_user_now=$($M -e "$C")"
echo "probe_rows_remaining=$($M -e "SELECT COUNT(*) FROM scheduled_discussions WHERE status=\"scheduled\"")"
( i=0; while [ $i -lt 50 ]; do $M -e "$C" 2>/dev/null; i=$((i+1)); sleep 0.2; done ) > /tmp/pk.txt &
php artisan tinker tmp_probeu.php >/dev/null 2>&1
/opt/alt/php83/usr/bin/php artisan discussions:publish-scheduled > /tmp/pub2.txt 2>&1
head -1 /tmp/pub2.txt
sleep 12
echo "per_user_peak_during_single_item_publish=$(sort -n /tmp/pk.txt | tail -1)"
echo "sampler_uses_1_connection_so_app_peak_is_that_minus_1"