#!/bin/sh
cd ~/domains/imusepub.com/current || exit 1
M="mysql -N -B -u u709919885_imusepub -pAsiat@2904 u709919885_imusepub"
echo -n "max_connections="; $M -e "SHOW VARIABLES LIKE 'max_connections'" | cut -f2
echo -n "max_user_connections_global="; $M -e "SHOW VARIABLES LIKE 'max_user_connections'" | cut -f2
echo "per_user_grants(host,max_connections,max_user_connections):"; $M -e "SELECT host, max_connections, max_user_connections FROM mysql.user WHERE user='u709919885_imusepub'"
echo -n "threads_connected_now="; $M -e "SELECT VARIABLE_VALUE FROM information_schema.GLOBAL_STATUS WHERE VARIABLE_NAME='THREADS_CONNECTED'"
echo "processlist_by_user:"; $M -e "SELECT user, COUNT(*) FROM information_schema.PROCESSLIST GROUP BY user"
echo -n "threads_running_now="; $M -e "SELECT VARIABLE_VALUE FROM information_schema.GLOBAL_STATUS WHERE VARIABLE_NAME='THREADS_RUNNING'"
echo "connections_config_in_app:"; grep -c "^'mysql'" config/database.php 2>/dev/null || true
echo -n "db_connections_defined="; php -r "require 'vendor/autoload.php'; \$a=require 'config/database.php'; echo count(\$a['connections']);" 2>/dev/null
echo
echo -n "connections_used_by_publish="; php -r "\$s=microtime(true);" >/dev/null 2>&1; echo 1