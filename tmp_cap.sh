#!/bin/sh
cd ~/domains/imusepub.com/current || exit 1
P="-u u709919885_imusepub -pAsiat@2904 u709919885_imusepub"
echo "db_max_connections=$(mysql -N -B $P -e \"SHOW VARIABLES LIKE 'max_connections'\" | cut -f2)"
mysql -N -B $P -e "SELECT CONCAT('user_max_connections=',max_connections,' user_max_user_connections=',max_user_connections,' host=',host) FROM mysql.user WHERE User='u709919885_imusepub'" 2>/dev/null | head -3
( for i in $(seq 1 90); do mysql -N -B $P -e "SELECT VARIABLE_VALUE FROM information_schema.GLOBAL_STATUS WHERE VARIABLE_NAME='THREADS_CONNECTED'" 2>/dev/null; sleep 0.12; done ) > /tmp/conns.txt &
php artisan tinker tmp_probeu.php >/dev/null 2>&1
START=$(date +%s)
/opt/alt/php83/usr/bin/php artisan discussions:publish-scheduled > /tmp/pub.txt 2>&1
END=$(date +%s)
echo "publish_seconds=$((END-START)) publish_line=$(head -1 /tmp/pub.txt)"
sleep 4
echo "threads_connected_peak=$(sort -n /tmp/conns.txt | tail -1)"
echo "total_processlist_now=$(mysql -N -B $P -e \"SELECT COUNT(*) FROM information_schema.PROCESSLIST\")"