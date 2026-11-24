#!/bin/sh
set -e
cd ~/domains/imusepub.com
R=releases/202611240217

# --- .env (keep live DB creds; only the four deploy vars change) ---
# `current/.env` is a symlink into shared/, so the new release links to the SAME file.
# Do not `cp -f` over it or cp reports "same file".
if [ ! -e "$R/.env" ]; then
  ln -s ../../shared/.env "$R/.env"
fi
ls -l "$R/.env" || true
sed -i 's|^APP_ENV=.*|APP_ENV=production|' "$R/.env"
sed -i 's|^APP_URL=.*|APP_URL=https://imusepub.com|' "$R/.env"
sed -i 's|^APP_DEBUG=.*|APP_DEBUG=false|' "$R/.env"
sed -i 's|^MAIL_MAILER=.*|MAIL_MAILER=log|' "$R/.env"
grep -E '^APP_ENV=|^APP_URL=|^APP_DEBUG=|^MAIL_MAILER=|^DB_DATABASE=|^DB_HOST=' "$R/.env"

# --- composer + permissions ---
cd "$R"
composer install --no-dev --no-scripts --quiet
mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
chmod -R 775 storage bootstrap/cache

# storage/public must point at the shared dir, as the old release did
if [ ! -e public/storage ]; then
  ln -s ~/domains/imusepub.com/shared/storage/app/public public/storage
fi
ls -ld public/storage
echo RELEASE_PREP_OK
