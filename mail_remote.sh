#!/bin/sh
cd ~/domains/imusepub.com/current || exit 1

if ! grep -q '^TRANSACTIONAL_MAIL_HOST' .env; then
  {
    echo ''
    echo 'TRANSACTIONAL_MAIL_HOST=smtp.hostinger.com'
    echo 'TRANSACTIONAL_MAIL_PORT=465'
    echo 'TRANSACTIONAL_MAIL_SCHEME=smtps'
    echo 'TRANSACTIONAL_MAIL_USERNAME=info@darkquora.com'
    echo 'TRANSACTIONAL_MAIL_PASSWORD="Asiat@2904"'
    echo 'TRANSACTIONAL_MAIL_FROM_ADDRESS=info@darkquora.com'
    echo 'TRANSACTIONAL_MAIL_FROM_NAME=iMusePub'
  } >> .env
fi

sed -i 's|^MAIL_MAILER=.*|MAIL_MAILER=transactional|' .env
grep -c '^TRANSACTIONAL_MAIL' .env
grep '^MAIL_MAILER=' .env

php artisan config:clear >/dev/null 2>&1
php artisan realism:mail-check --strict
echo "STRICT_RC=$?"
