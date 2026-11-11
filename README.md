# Quesvi member dashboard

Native Laravel 12 application for the existing XAMPP installation. PHP 8.2+, MariaDB/MySQL, and Apache mod_rewrite are required. The installed framework version is pinned in composer.lock.

## Local use

Start Apache and MySQL in XAMPP, then open http://localhost/darkquora/login. No artisan server, npm process, or Apache document-root change is required. Root index.php bootstraps Laravel's public/index.php; the root .htaccess serves public assets and routes dynamic requests into Laravel while blocking private application directories.

The local .env contains the existing database connection and application key. Keep it private. Existing member accounts, password hashes, questions, answers, Telegram posts, and media have been retained. php artisan migrate adopts existing tables and adds the nullable remember_token field; it never replaces or truncates imported data. Do not use migrate:fresh or migrate:refresh against the member database.

## Install on another local checkout

Run composer install using PHP 8.2 or newer. Copy .env.example to .env, enter the database credentials and APP_URL, run php artisan key:generate, then php artisan migrate. The migration creates missing dashboard tables from database/schema/quesvi.sql without importing member data. database/quesvi.sql is the dashboard-only data export from the original import; it contains no WordPress tables.

## Mail and Telegram

Local email uses Laravel's log mailer. Reset and verification messages are written to storage/logs/laravel.log. Signed-in users can open their own local verification link from the verification page. To send real email, configure MAIL_MAILER=smtp and working SMTP credentials in .env. Existing SMTP values are retained privately in the local environment file.

Telegram dashboard pages read cached local posts without waiting for external APIs. Connecting a channel and explicitly loading history use the configured Telegram credentials. Telegram must reach a public HTTPS webhook to deliver new live updates; a private localhost address cannot receive Telegram callbacks. The local webhook route is POST /webhooks/telegram and requires X-Telegram-Bot-Api-Secret-Token. Public cached media lives in public/assets/uploads/telegram; documents use storage/app/private/telegram and authenticated downloads.

## Verification

- php artisan test: focused Laravel route and authentication-entry tests.
- php tools/check_local_dashboard.php: real HTTP integration against http://localhost/darkquora, with disposable accounts/uploads cleaned up afterward.
- php artisan view:cache: compile Blade templates.
- composer audit: check installed dependency advisories.

Application code is in app/Http/Controllers, app/Services, app/Models, routes, and resources/views. Responsive styling is public/assets/css/responsive.css. The previous standalone PHP source is preserved in a recovery folder outside the Apache web root.
After changing .env (including mail or Telegram settings), run php artisan config:clear or php artisan config:cache before testing the new settings. Configuration is cached for the current XAMPP installation.

## Hostinger deployment

From PowerShell in this checkout, run `.\deploy\Deploy-DarkQuora.ps1`. The script checks that local `main` matches `hostinger/main`, fetches that branch into the server staging checkout, and displays a preview before asking for approval. Add your SSH public key to Hostinger; authentication uses OpenSSH and never stores a password or key passphrase. Use `.\deploy\Deploy-DarkQuora.ps1 -PreviewOnly` to stop after the preview.

The deployment copies only changed tracked application files. It excludes `.env`, all `.htaccess` files, Laravel `storage`, `vendor`, uploads, SQL/database backups, secrets, and the `deploy/` tooling. Deleted tracked files require a separate approval and are backed up before removal. Migrations included in a release are listed in the preview and run only after explicit approval. After copying, Laravel caches are rebuilt and the HTTPS home page is checked; only then is `.darkquora-deployed-commit` advanced. Local deployment logs are written under `deploy/logs/`, with server logs under the domain directory's `deployment-logs/`.

If the deployed commit already matches `hostinger/main` with no pending changes, the script prints `Already up to date — nothing to deploy.` and exits without asking for approval; the deployed marker is left unchanged. A newer commit that only touches protected or excluded paths is reported as having no deployable files, and its `.darkquora-deployed-commit` marker advances only after the reviewed approval.

<!-- Hostinger Git deployment verification: 2026-11-03 -->
