# iMusePub local application

Native Laravel 12 application for the existing XAMPP installation. PHP 8.2+, MariaDB/MySQL, and Apache mod_rewrite are required. The installed framework version is pinned in composer.lock.

## Local use

Start Apache and MySQL in XAMPP, then open http://localhost/imusepub/login. No artisan server, npm process, or Apache document-root change is required. Root index.php bootstraps Laravel's public/index.php; the root .htaccess serves public assets and routes dynamic requests into Laravel while blocking private application directories.

The local .env contains the existing database connection and application key. Keep it private. Existing member accounts, password hashes, questions, answers, Telegram posts, and media have been retained. php artisan migrate adopts existing tables and adds the nullable remember_token field; it never replaces or truncates imported data. Do not use migrate:fresh or migrate:refresh against the member database.

## Install on another local checkout

Run composer install using PHP 8.2 or newer. Copy .env.example to .env, enter the database credentials and APP_URL, run php artisan key:generate, then php artisan migrate. The migration creates missing dashboard tables from database/schema/quesvi.sql without importing member data. database/quesvi.sql is the dashboard-only data export from the original import; it contains no WordPress tables.

## Mail and Telegram

Local email uses Laravel's log mailer. Reset and verification messages are written to storage/logs/laravel.log. Signed-in users can open their own local verification link from the verification page. To send real email, configure MAIL_MAILER=smtp and working SMTP credentials in .env. Existing SMTP values are retained privately in the local environment file.

Telegram dashboard pages read cached local posts without waiting for external APIs. Connecting a channel and explicitly loading history use the configured Telegram credentials. Telegram must reach a public HTTPS webhook to deliver new live updates; a private localhost address cannot receive Telegram callbacks. The local webhook route is POST /webhooks/telegram and requires X-Telegram-Bot-Api-Secret-Token. Public cached media lives in public/assets/uploads/telegram; documents use storage/app/private/telegram and authenticated downloads.

## Verification

- php artisan test: focused Laravel route and authentication-entry tests.
- php tools/check_local_dashboard.php: real HTTP integration against http://localhost/imusepub, with disposable accounts/uploads cleaned up afterward.
- php artisan view:cache: compile Blade templates.
- composer audit: check installed dependency advisories.

Application code is in app/Http/Controllers, app/Services, app/Models, routes, and resources/views. Responsive styling is public/assets/css/responsive.css. The previous standalone PHP source is preserved in a recovery folder outside the Apache web root.
After changing .env (including mail or Telegram settings), run php artisan config:clear or php artisan config:cache before testing the new settings. Configuration is cached for the current XAMPP installation.

## Notes on mail, queue and scheduled publishing

Publishing never blocks on SMTP: `discussions:publish-scheduled` flips the item and hands the
side effects (follower emails + IndexNow) to `App\Jobs\SendScheduledDiscussionNotifications`,
dispatched `afterCommit()`.

- `QUEUE_CONNECTION` — `database`. Set it back to `sync` if you would rather not run a worker;
  the job then executes inline during the command.
- **Run a supervised worker.** With the database queue nothing is delivered until a worker runs:
  `php artisan queue:work --tries=1 --max-time=120` under systemd/supervisor, restarted on exit.
- **Alert on `failed_jobs`.** The job uses `tries=1` and logs a warning on failure. A growing
  `failed_jobs` count means publish notifications are silently not being delivered — watch it.
- Health probe: `php artisan realism:mail-check` sends one email, prints the wall time and exits
  non-zero on failure. Run it after any mail/provider change.
- Provider settings live in `config/mail.php` under `transactional` (env `TRANSACTIONAL_MAIL_*`).


