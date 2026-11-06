#!/usr/bin/env bash
set -uo pipefail
cd "$HOME/domains/darkquora.com/public_html" || exit 1
set -a; . ./.env; set +a
DSN=(-h "$DB_HOST" -u "$DB_USERNAME" -p"$DB_PASSWORD" "$DB_DATABASE")
OUT=/tmp/prod_extra.sql
: > "$OUT"
for t in social_accounts mail_delivery_logs user_followers question_verifications question_likes answer_likes question_shares question_followers user_profile_details; do
  echo "-- TABLE $t" >> "$OUT"
  mysqldump "${DSN[@]}" "$t" --no-create-info --complete-insert --skip-extended-insert --skip-comments --skip-lock-tables 2>>/tmp/prod_extra.err >> "$OUT"
done
echo "bytes=$(wc -c < "$OUT")"
for t in social_accounts mail_delivery_logs user_followers question_verifications question_likes answer_likes question_shares question_followers user_profile_details; do
  printf '%-28s %s\n' "$t" "$(grep -c "INSERT INTO \`$t\`" "$OUT")"
done
echo "--- stderr ---"; cat /tmp/prod_extra.err
echo "--- social_accounts rows ---"
mysql "${DSN[@]}" -N -B -e "SELECT user_id, provider FROM social_accounts"
echo "--- users with a profile row on prod: ---"
mysql "${DSN[@]}" -N -B -e "SELECT COUNT(*) FROM user_profile_details"
