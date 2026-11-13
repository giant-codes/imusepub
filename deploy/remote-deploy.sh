#!/usr/bin/env bash
set -Eeuo pipefail
REPOSITORY='/home/u709919885/domains/darkquora.com/darkquora-deploy.git'
STAGING='/home/u709919885/domains/darkquora.com/darkquora-staging'
LIVE='/home/u709919885/domains/darkquora.com/public_html'
BACKUPS='/home/u709919885/domains/darkquora.com/deployment-backups'
ROOT='/home/u709919885/domains/darkquora.com'
BASELINE='a4ef2b98be43130eee3794dd1361b8c7589421e5'
MARKER="$ROOT/.darkquora-deployed-commit"
MODE="${1:?missing mode}"
EXPECTED="${2:-}"
APPROVE_DELETIONS="${3:-no}"
APPROVE_MIGRATIONS="${4:-no}"
CHANGED_FILE="$STAGING/.deploy-files-$$"
DELETED_FILE="$STAGING/.deploy-deleted-$$"
CHANGED_NUL="$STAGING/.deploy-files-nul-$$"
STATUS_FILE="$STAGING/.deploy-status-$$"
DEPLOYED_MARKER_COMMIT=''
mkdir -p "$ROOT/deployment-logs"
LOG="$ROOT/deployment-logs/deploy-$(date -u +%Y%m%d-%H%M%S)-$$.log"
exec 3>&1 4>&2
exec >>"$LOG" 2>&1
cleanup() {
    status=$?
    trap - EXIT
    rm -f -- "$CHANGED_FILE" "$DELETED_FILE" "$CHANGED_NUL" "$STATUS_FILE" || true
    if [ "$status" -eq 0 ]; then
        if [ -n "$DEPLOYED_MARKER_COMMIT" ]; then echo "Deployed marker updated to $DEPLOYED_MARKER_COMMIT"; fi
        echo 'RESULT: SUCCESS'
    else
        echo "RESULT: FAILURE (exit $status; log: $LOG)"
    fi
    exec 1>&3 2>&4
    cat "$LOG" || true
    exit "$status"
}
trap cleanup EXIT
fail() { echo "ERROR: $*" >&2; exit 1; }
for command in git rsync php curl; do command -v "$command" >/dev/null 2>&1 || fail "Required command is unavailable: $command"; done
[ -d "$REPOSITORY" ] || fail "Bare repository not found: $REPOSITORY"
[ -d "$LIVE" ] || fail "Live directory not found: $LIVE"
if [ ! -d "$STAGING/.git" ]; then
    [ ! -e "$STAGING" ] || fail "Staging path exists but is not a Git checkout: $STAGING"
    git clone --branch main --single-branch "$REPOSITORY" "$STAGING" || fail 'Could not create staging checkout.'
fi
[ "$(git -C "$STAGING" rev-parse --show-toplevel)" = "$STAGING" ] || fail 'Unexpected staging checkout path.'
[ -z "$(git -C "$STAGING" status --porcelain)" ] || fail 'Staging has local changes; refusing to overwrite them.'
git -C "$STAGING" fetch origin main || fail 'Could not fetch main from the bare repository.'
git -C "$STAGING" checkout main >/dev/null 2>&1 || fail 'Could not select main in staging.'
git -C "$STAGING" merge --ff-only origin/main || fail 'Staging cannot fast-forward to origin/main.'
HEAD_COMMIT="$(git -C "$STAGING" rev-parse HEAD)"
git -C "$STAGING" merge-base --is-ancestor "$BASELINE" "$HEAD_COMMIT" || fail 'Configured baseline is not an ancestor of staging commit.'
DEPLOYED="$BASELINE"
if [ -f "$MARKER" ]; then
    DEPLOYED="$(tr -d '\r\n' < "$MARKER")"
    git -C "$STAGING" cat-file -e "$DEPLOYED^{commit}" 2>/dev/null || fail "Marker commit is not in this repository: $DEPLOYED"
fi
git -C "$STAGING" merge-base --is-ancestor "$DEPLOYED" "$HEAD_COMMIT" || fail 'main is behind deployed marker; refusing rollback.'
echo 'Deployment preview'
echo "From commit: $DEPLOYED"
echo "To commit:   $HEAD_COMMIT"
echo "Live path:   $LIVE"
echo 'Changes since last successful deployment:'
git -C "$STAGING" diff --no-ext-diff --no-renames --name-status "$DEPLOYED" "$HEAD_COMMIT" || fail 'Could not calculate deployment diff.'
is_protected() {
    case "$1" in
        .env|.env.*|*/.env|*/.env.*|.htaccess|*/.htaccess|vendor|vendor/*|*/vendor|*/vendor/*|storage|storage/*|*/storage|*/storage/*|public/storage|public/storage/*|uploads|uploads/*|*/uploads|*/uploads/*|*.sql|*.sql.gz|*.dump|*.sqlite|*.sqlite3|*.bak|*.backup|backups|backups/*|*/backups|*/backups/*|backup|backup/*|*/backup|*/backup/*|database/backups|database/backups/*|deploy|deploy/*|*/deploy|*/deploy/*|.git|.git/*|auth.json|auth/*|state.json|*.pem|*.p12|*.pfx|*.key) return 0 ;;
    esac
    return 1
}
: > "$CHANGED_FILE"
: > "$DELETED_FILE"
git -C "$STAGING" diff --no-ext-diff --no-renames --name-status "$DEPLOYED" "$HEAD_COMMIT" > "$STATUS_FILE" || fail 'Could not build deployment file list.'
while IFS="$(printf '\t')" read -r status path; do
    [ -n "$path" ] || continue
    case "$path" in *$'\n'*|*$'\r'*) fail 'Changed path contains a line break.' ;; esac
    if is_protected "$path"; then echo "PROTECTED (skipped): $path"; continue; fi
    case "$status" in D) printf '%s\n' "$path" >> "$DELETED_FILE" ;; *) printf '%s\n' "$path" >> "$CHANGED_FILE" ;; esac
done < "$STATUS_FILE"
echo 'Files to copy (no deletion):'
if [ -s "$CHANGED_FILE" ]; then sed 's/^/  /' "$CHANGED_FILE"; else echo '  (none)'; fi
echo 'Tracked deletions requiring separate approval:'
if [ -s "$DELETED_FILE" ]; then sed 's/^/  /' "$DELETED_FILE"; else echo '  (none)'; fi
MIGRATION_FILES="$(git -C "$STAGING" diff --name-only "$DEPLOYED" "$HEAD_COMMIT" -- database/migrations/)" || fail 'Could not list release migrations.'
MIGRATION_COUNT="$(printf '%s\n' "$MIGRATION_FILES" | sed '/^$/d' | wc -l | tr -d ' ')"
echo 'Migrations in this release (applied only after explicit approval):'
if [ -n "$MIGRATION_FILES" ]; then printf '%s\n' "$MIGRATION_FILES"; else echo '  (none)'; fi
echo 'Production database migration status (read-only):'
MIGRATION_STATUS="$(cd "$LIVE" && php artisan migrate:status --no-ansi 2>&1)" || { printf '%s\n' "$MIGRATION_STATUS"; fail 'Could not read production migration status; refusing to continue without a reliable migration preview.'; }
printf '%s\n' "$MIGRATION_STATUS"
if printf '%s\n' "$MIGRATION_STATUS" | grep -q 'Pending'; then
    echo 'MIGRATION_STATUS_PENDING=true'
else
    echo 'MIGRATION_STATUS_PENDING=false'
fi
PREVIEW_CHANGED_COUNT="$(wc -l < "$CHANGED_FILE" | tr -d ' ')"
PREVIEW_DEPLOYABLE_COUNT=$((PREVIEW_CHANGED_COUNT + $(wc -l < "$DELETED_FILE" | tr -d ' ')))
PREVIEW_MARKER_MATCHES_HEAD=false
if [ -f "$MARKER" ] && [ "$(tr -d '\r\n' < "$MARKER")" = "$HEAD_COMMIT" ]; then PREVIEW_MARKER_MATCHES_HEAD=true; fi
if [ "$PREVIEW_MARKER_MATCHES_HEAD" = true ] && [ "$PREVIEW_DEPLOYABLE_COUNT" -eq 0 ] && ! printf '%s\n' "$MIGRATION_STATUS" | grep -q 'Pending'; then
    echo 'PREVIEW_UP_TO_DATE=true'
else
    echo 'PREVIEW_UP_TO_DATE=false'
fi
echo "PREVIEW_COMMIT=$HEAD_COMMIT"
echo "PREVIEW_DELETED_COUNT=$(wc -l < "$DELETED_FILE" | tr -d ' ')"
echo "PREVIEW_CHANGED_COUNT=$PREVIEW_CHANGED_COUNT"
echo "PREVIEW_DEPLOYABLE_COUNT=$PREVIEW_DEPLOYABLE_COUNT"
echo "PREVIEW_MARKER_MATCHES_HEAD=$PREVIEW_MARKER_MATCHES_HEAD"
if [ "$MODE" = preview ]; then exit 0; fi
[ "$MODE" = deploy ] || fail "Unknown mode: $MODE"
[ "$EXPECTED" = "$HEAD_COMMIT" ] || fail 'main changed after preview; preview again.'
if [ "$MIGRATION_COUNT" -eq 0 ] && printf '%s\n' "$MIGRATION_STATUS" | grep -q 'Pending'; then
    fail 'Production has pending migrations outside this release; refusing to run unreviewed migrations.'
fi
if [ "$MIGRATION_COUNT" -gt 0 ] && [ "$APPROVE_MIGRATIONS" != yes ]; then
    fail 'This release includes migrations and they were not approved.'
fi
if [ -s "$DELETED_FILE" ] && [ "$APPROVE_DELETIONS" != yes ]; then fail 'Deleted files are unapproved; nothing was removed.'; fi
if [ ! -s "$CHANGED_FILE" ] && [ ! -s "$DELETED_FILE" ]; then
    if [ "$PREVIEW_MARKER_MATCHES_HEAD" = true ]; then
        echo "Nothing to deploy: the deployed marker already matches $HEAD_COMMIT."
        echo 'MARKER_UPDATED=false'
        exit 0
    fi
    echo "No deployable files were found between $DEPLOYED and $HEAD_COMMIT; only protected or excluded paths changed."
    echo "Advancing the deployed marker to $HEAD_COMMIT after this reviewed run."
    printf '%s\n' "$HEAD_COMMIT" > "$MARKER.tmp.$$" || fail 'Could not write deployed marker.'
    mv -f -- "$MARKER.tmp.$$" "$MARKER" || fail 'Could not update deployed marker.'
    DEPLOYED_MARKER_COMMIT="$HEAD_COMMIT"
    echo 'MARKER_UPDATED=true'
    exit 0
fi
mkdir -p "$LIVE" "$BACKUPS"
if [ -s "$CHANGED_FILE" ]; then
    tr '\n' '\0' < "$CHANGED_FILE" > "$CHANGED_NUL"
    rsync -a --protect-args --from0 --files-from="$CHANGED_NUL" "$STAGING/" "$LIVE/" || fail 'rsync failed while copying changed files.'
fi
if [ -s "$DELETED_FILE" ]; then
    DELETION_BACKUP="$BACKUPS/approved-deletions-$(date -u +%Y%m%d-%H%M%S)-$$"
    mkdir -p "$DELETION_BACKUP"
    while IFS= read -r path; do
        [ -n "$path" ] || continue
        target="$LIVE/$path"
        if [ -e "$target" ] || [ -L "$target" ]; then
            mkdir -p "$DELETION_BACKUP/$(dirname "$path")"
            cp -a -- "$target" "$DELETION_BACKUP/$path" || fail "Could not back up approved deletion: $path"
            rm -rf -- "$target" || fail "Could not remove approved deletion: $path"
        fi
    done < "$DELETED_FILE"
    echo "Approved deletion backups: $DELETION_BACKUP"
fi
# Protected paths that must still ship with every deploy.
#
# `is_protected` excludes .htaccess and storage/** from the diff-based copy above, so they
# are refreshed explicitly here. The marketplace ad media is git-ignored (its directory
# holds a `*` .gitignore) yet the app serves it from the private disk, so a deploy without
# it would leave every ad broken. Both are additive; nothing is removed.
for protected_file in .htaccess public/.htaccess; do
    if [ -f "$STAGING/$protected_file" ]; then
        cp -a "$STAGING/$protected_file" "$LIVE/$protected_file" || fail "Could not refresh $protected_file."
        echo "Refreshed protected file: $protected_file"
    fi
done
MEDIA_REL='storage/app/private/marketplace-ads'
if [ -d "$STAGING/$MEDIA_REL" ]; then
    mkdir -p "$LIVE/$MEDIA_REL"
    rsync -a "$STAGING/$MEDIA_REL/" "$LIVE/$MEDIA_REL/" || fail 'rsync failed while copying git-ignored marketplace ad media.'
    echo "Synced git-ignored marketplace media: $(find "$LIVE/$MEDIA_REL" -type f | wc -l | tr -d ' ') file(s)"
fi


cd "$LIVE"
if [ "$MIGRATION_COUNT" -gt 0 ]; then
    php artisan migrate --force || fail 'Laravel migrations failed.'
fi
php artisan optimize:clear || fail 'Laravel optimize:clear failed.'
php artisan config:cache || fail 'Laravel config:cache failed.'
php artisan route:cache || fail 'Laravel route:cache failed.'
php artisan view:cache || fail 'Laravel view:cache failed.'
# Rebuild the static sitemaps with THIS server's APP_URL, so the host in every
# <loc> is darkquora.com instead of whatever machine generated the files.
# --strict fails the deploy when the written reply count is short of the eligible
# rows, so a silently truncated tail cannot ship.
php artisan sitemap:generate --strict --timeout=120 || fail 'Laravel sitemap:generate failed.'
HTTP_CODE="$(curl --silent --show-error --output /dev/null --write-out '%{http_code}' --max-time 30 https://darkquora.com/)" || fail 'HTTPS request failed.'
case "$HTTP_CODE" in 2??|3??) echo "Live HTTP verification passed: $HTTP_CODE" ;; *) fail "Website returned HTTP $HTTP_CODE." ;; esac
printf '%s\n' "$HEAD_COMMIT" > "$MARKER.tmp.$$" || fail 'Could not write deployed marker.'
mv -f -- "$MARKER.tmp.$$" "$MARKER" || fail 'Could not update deployed marker.'
DEPLOYED_MARKER_COMMIT="$HEAD_COMMIT"
echo 'MARKER_UPDATED=true'
exit 0
