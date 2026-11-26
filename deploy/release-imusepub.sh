#!/usr/bin/env bash
set -Eeuo pipefail

root=/home/u709919885/domains/imusepub.com
web="$root/public_html"
shared="$root/shared"
releases="$root/releases"
release_id="${1:-}"
action="${2:-}"
migrate="${3:-no}"

fail() {
    printf 'Deployment stopped: %s\n' "$*" >&2
    exit 1
}

[[ "$release_id" =~ ^[0-9]{14}-[0-9a-f]{12}$ ]] || fail 'Invalid release ID.'
[[ "$action" == stage || "$action" == activate || "$action" == deploy ]] || fail 'Invalid release action.'
[[ "$migrate" == yes || "$migrate" == no ]] || fail 'Invalid migration option.'
for tool in realpath tar php composer rsync flock; do
    command -v "$tool" >/dev/null || fail "Required command not found: $tool"
done
for path in "$root" "$web" "$shared" "$root/incoming/$release_id"; do
    [[ -d "$path" && "$(realpath "$path")" == "$path" ]] || fail "Unexpected path: $path"
done
[[ -r "$shared/.env" && ! -L "$shared/.env" ]] || fail 'Set up shared/.env first.'
[[ ! -e "$root/current" || -L "$root/current" ]] || fail 'The current path is not a release link.'
if [[ -f "$web/index.php" ]] && ! grep -Fq 'iMusePub release front controller' "$web/index.php"; then
    fail 'public_html already contains an unmanaged front controller.'
fi

umask 022
mkdir -p "$releases"
[[ "$(realpath "$releases")" == "$releases" ]] || fail 'Unexpected releases path.'
exec 9>"$root/.release-lock"
flock -n 9 || fail 'Another iMusePub deployment is running.'

incoming="$root/incoming/$release_id"
release="$releases/$release_id"

prepare_release() {
if [[ "$action" == stage && "$migrate" == yes && -L "$root/current" ]]; then
    fail 'Staging migrations would change the database of the active release. Schedule a reviewed deployment with -Deploy -Migrate instead.'
fi
[[ -f "$incoming/release.tar.gz" && ! -L "$incoming/release.tar.gz" ]] || fail 'Release archive missing.'
mkdir "$release"
tar -xzf "$incoming/release.tar.gz" --no-same-owner --no-same-permissions -C "$release"
[[ -f "$release/public/index.php" && -f "$release/public/.htaccess" && -f "$release/artisan" ]] || fail 'Incomplete release archive.'
[[ -z "$(find "$release" -type l -print -quit)" ]] || fail 'Release files must not contain symbolic links.'

mkdir -p "$shared/storage/app/private" "$shared/storage/app/public" \
    "$shared/storage/framework/cache/data" "$shared/storage/framework/sessions" \
    "$shared/storage/framework/views" "$shared/storage/logs" "$release/bootstrap/cache"
[[ "$(realpath "$shared/storage")" == "$shared/storage" ]] || fail 'Unexpected shared storage path.'
ln -s "$shared/.env" "$release/.env"
ln -s "$shared/storage" "$release/storage"
ln -s "$web/assets/uploads" "$release/public/assets/uploads"
ln -s "$shared/storage/app/public" "$release/public/storage"

cd "$release"
printf 'Installing production dependencies for %s\n' "$release_id"
# Hostinger disables proc_open in CLI PHP, so invoke Artisan directly instead
# of letting Composer launch it as a child process during post-autoload-dump.
composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader --no-scripts
php artisan package:discover --no-interaction

php <<'PHP'
<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$expectedDatabase = 'u709919885_imusepub';
if (config('app.env') !== 'production' || config('app.debug') ||
    rtrim((string) config('app.url'), '/') !== 'https://imusepub.com' ||
    trim((string) config('app.key')) === '' || config('database.default') !== 'mysql') {
    fwrite(STDERR, "Check APP_ENV, APP_DEBUG, APP_URL, APP_KEY and DB_CONNECTION in shared/.env.\n");
    exit(1);
}
$connection = $app->make('db')->connection();
if ($connection->getDatabaseName() !== $expectedDatabase || $connection->getConfig('username') !== $expectedDatabase) {
    fwrite(STDERR, "The configured database or username is outside this deployment target.\n");
    exit(1);
}
try {
    $selected = $connection->selectOne('SELECT DATABASE() AS db');
} catch (Throwable) {
    fwrite(STDERR, "Unable to connect to the iMusePub database. Check shared/.env and the database account.\n");
    exit(1);
}
if ($selected->db !== $expectedDatabase) {
    fwrite(STDERR, "The database server selected an unexpected database.\n");
    exit(1);
}
echo "Connected to the intended production database.\n";
PHP

if [[ "$migrate" == yes ]]; then
    php artisan migrate --force --no-interaction
else
    migration_status="$(php artisan migrate:status --no-ansi --no-interaction)" || fail 'Could not read migration status. Set up the production schema, then rerun.'
    if grep -q 'Pending' <<<"$migration_status"; then
        printf '%s\n' "$migration_status"
        fail 'Pending migrations found. Review them and back up the database before deploying with -Migrate.'
    fi
fi

php artisan config:cache --no-interaction
php artisan route:cache --no-interaction
php artisan sitemap:generate --strict --no-interaction
if [[ -f public/sitemap.xml ]] && ! grep -Fq '<loc>https://imusepub.com/' public/sitemap.xml; then
    fail 'Generated sitemap uses an unexpected domain. Check the canonical domain in iMusePub admin settings.'
fi

# Rewrite the local-only sitemap line and keep all other crawl directives from the project.
sed -E 's|^[Ss]itemap:[[:space:]]*.*$|Sitemap: https://imusepub.com/sitemap.xml|' public/robots.txt > "$release/robots.production.txt"
if ! grep -q '^Sitemap:' "$release/robots.production.txt"; then
    printf '\nSitemap: https://imusepub.com/sitemap.xml\n' >> "$release/robots.production.txt"
fi

cat > "$release/hostinger.htaccess" <<'APACHE'
DirectoryIndex index.php
<IfModule mod_rewrite.c>
    RewriteEngine On
    RewriteRule (^|/)\.(?!well-known(?:/|$)) - [F,L]
    RewriteRule ^(?:assets/uploads|storage)/.*\.(?:php[0-9]*|phtml|phar|cgi|pl|shtml)(?:[./]|$) - [F,L,NC]
</IfModule>
APACHE
cat public/.htaccess >> "$release/hostinger.htaccess"

cat > "$release/hostinger-index.php" <<'PHP'
<?php
// iMusePub release front controller.
$frontController = realpath(__DIR__.'/../current/public/index.php');
if ($frontController === false) {
    http_response_code(503);
    exit('iMusePub is temporarily unavailable.');
}
require $frontController;
PHP

printf '%s\n' "$release_id" > "$release/.prepared"
}

if [[ "$action" != activate ]]; then
    prepare_release
fi
if [[ "$action" == stage ]]; then
    printf 'iMusePub release %s staged in %s.\n' "$release_id" "$release"
    exit 0
fi
[[ -d "$release" && "$(realpath "$release")" == "$release" && -f "$release/.prepared" ]] || fail 'The release is not staged.'
[[ "$(cat "$release/.prepared")" == "$release_id" ]] || fail 'Invalid staged release marker.'

static_directories=(assets/avatars assets/css assets/img assets/js assets/vendor images)
static_files=(dashboard.css favicon.ico media.js robots.txt sw.js telegram-posts.js)
for dir in "${static_directories[@]}" assets/uploads; do
    mkdir -p "$web/$dir"
    [[ "$(realpath "$web/$dir")" == "$web/$dir" ]] || fail "Unexpected web directory: $dir"
done
for file in "${static_files[@]}" .htaccess index.php; do
    [[ ! -L "$web/$file" ]] || fail "Unexpected link in public_html: $file"
done
if [[ -e "$web/storage" || -L "$web/storage" ]]; then
    [[ -L "$web/storage" && "$(readlink "$web/storage")" == "$shared/storage/app/public" ]] || fail 'Unexpected public storage path.'
else
    ln -s "$shared/storage/app/public" "$web/storage"
fi

prior="$(readlink "$root/current" || true)"
if [[ -n "$prior" ]]; then
    [[ "$prior" =~ ^releases/([0-9]{14}-[0-9a-f]{12}|[0-9]{12})$ && -d "$root/$prior/public" ]] || fail 'Unexpected current release link.'
    if [[ "$action" == activate && "$prior" > "releases/$release_id" ]]; then
        fail 'A newer release is already active. Stage a fresh release.'
    fi
fi

publish_static() {
    local source="$1" directory file
    for directory in "${static_directories[@]}"; do
        rsync -rt --delay-updates --delete-delay "$source/public/$directory/" "$web/$directory/" || return
    done
    for file in "${static_files[@]}"; do
        [[ "$file" == robots.txt ]] && continue
        rsync -t "$source/public/$file" "$web/$file" || return
    done
    rsync -t "$source/robots.production.txt" "$web/robots.txt" || return
    rsync -t "$source/hostinger.htaccess" "$web/.htaccess" || return
    rsync -t "$source/hostinger-index.php" "$web/index.php"
}

if ! publish_static "$release"; then
    if [[ -n "$prior" ]]; then
        publish_static "$root/$prior" || printf 'Could not fully restore previous public files.\n' >&2
    fi
    fail 'Could not publish public files.'
fi

next="$root/.current-$release_id"
if ! { ln -s "releases/$release_id" "$next" && mv -Tf "$next" "$root/current"; }; then
    if [[ -n "$prior" ]]; then
        publish_static "$root/$prior" || printf 'Could not fully restore previous public files.\n' >&2
    fi
    fail 'Could not switch the active release.'
fi

if [[ -z "$prior" && -f "$web/default.php" && ! -L "$web/default.php" ]]; then
    mv -n "$web/default.php" "$shared/provider-default.php" || printf 'Could not archive the Hostinger placeholder.\n' >&2
fi
rm -f -- "$incoming/release.tar.gz" "$incoming/release-imusepub.sh"
rmdir -- "$incoming" || true
printf 'iMusePub release %s activated.\n' "$release_id"
