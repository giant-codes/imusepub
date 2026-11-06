#!/usr/bin/env bash
set -uo pipefail
cd "$HOME/domains/darkquora.com/public_html" || exit 1
set -a; . ./.env; set +a
DSN=(-h 127.0.0.1 -u "$DB_USERNAME" -p"$DB_PASSWORD" "$DB_DATABASE")
for t in users user_profile_details user_sessions quesvi_admin_settings; do
  case "$t" in
    users) sel='COALESCE(`id`,'"'"'-'"'"')' ; col='id' ;;
    user_profile_details) sel='COALESCE(`user_id`,'"'"'-'"'"')' ; col='user_id' ;;
    user_sessions) sel='COALESCE(`id`,'"'"'-'"'"')' ; col='id' ;;
    quesvi_admin_settings) sel='COALESCE(`key`,'"'"'-'"'"')' ; col='key' ;;
  esac
  mysql "${DSN[@]}" -N -B -e "SELECT $sel FROM \`$t\` ORDER BY \`$col\`" > "/tmp/subset/$t.txt" 2>/tmp/pke.err
  printf '%-24s %8d keys  err=%s\n' "$t" "$(wc -l < "/tmp/subset/$t.txt")" "$(wc -c < /tmp/pke.err)"
done
tar czf /tmp/subset.tgz -C /tmp subset
echo "tgz bytes=$(wc -c < /tmp/subset.tgz)"
