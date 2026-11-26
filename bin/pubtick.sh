#!/bin/bash
# Tick entry point for imusepub. Cron: * * * * * /home/u709919885/bin/pubtick.sh
#
# `schedule:run` spawns each event as a detached child; on this host those children exit silently
# (no output, no publish), so the publisher is invoked DIRECTLY under flock and `schedule:run`
# still handles every other job. publish() is idempotent, so a double call is harmless.
# Use --skip-schedule when hPanel already has a separate Laravel scheduler entry.
#
# PUBTICK_PHP / PUBTICK_ARTISAN are overridable so the failure paths can be simulated.
# FORCE_FG=1 (FG_DAY=YYYY-MM-DD) exercises the daily F/G block without waiting for minute 07.

LOG=$HOME/logs/schedule.log
PUBLOG=$HOME/logs/publish-scheduled.log
FGLOG=$HOME/logs/fg.log
REL=/home/u709919885/domains/imusepub.com/current
PHP="${PUBTICK_PHP:-/usr/bin/php}"
ARTISAN="${PUBTICK_ARTISAN:-/opt/alt/php83/usr/bin/php}"

# FIRST action, before anything can fail, so a broken cd still leaves a heartbeat.
printf 'TICK %s\n' "$(date -u +%FT%TZ)" >> "$LOG"

cd "$REL" || { rc=$?; printf 'FAIL cd resolution=%s rc=%s\n' "$REL" "$rc" >> "$LOG"; exit 1; }

[ -x "$PHP" ] || printf 'FAIL php missing=%s\n' "$PHP" >> "$LOG"
[ -x "$ARTISAN" ] || printf 'FAIL artisan php missing=%s\n' "$ARTISAN" >> "$LOG"
[ -f artisan ] || printf 'FAIL artisan file missing in %s\n' "$REL" >> "$LOG"

mkdir -p "$HOME/logs" 2>/dev/null

# Use a distinct flock conflict code so a publisher exit of 1 is recorded as a failure.
flock -n -E 75 /tmp/imusepub-publish.lock "$ARTISAN" artisan discussions:publish-scheduled >> "$PUBLOG" 2>&1
rc=$?
case "$rc" in
  0)
    # Shared with the read-only watchdog and preserved across releases.
    touch -- storage/logs/pubtick-heartbeat || printf 'FAIL publisher heartbeat write\n' >> "$LOG"
    ;;
  75) printf 'SKIP publish (lock held) %s\n' "$(date -u +%FT%TZ)" >> "$LOG" ;;
  *) printf 'FAIL publish rc=%s\n' "$rc" >> "$LOG" ;;
esac

if [ "${1:-}" != --skip-schedule ]; then
  "$PHP" artisan schedule:run >> "$LOG" 2>&1
  rc=$?
  [ "$rc" -ne 0 ] && printf 'FAIL schedule:run rc=%s\n' "$rc" >> "$LOG"
fi

# Staleness alarm: a backlog this deep means ticks cannot keep up — or, more often, that nothing is
# driving them. Alert-only; the drip resumes on its own once ticks come back.
DUE=$("$ARTISAN" artisan realism:due 2>/dev/null | tr -dc '0-9')
STALE_OVER="${PUBTICK_STALE:-120}"
if [ -n "$DUE" ] && [ "$DUE" -gt "$STALE_OVER" ]; then
  printf 'STALE due=%s over=%s %s\n' "$DUE" "$STALE_OVER" "$(date -u +%FT%TZ)" >> "$LOG"
fi

# Daily post-publish F/G at minute 07, so a divergence is found the day it happens.
if [ "$(date +%M)" = "07" ] || [ -n "$FORCE_FG" ]; then
  DAY="${FG_DAY:-${FORCE_FG_DATE:-$(date -d yesterday +%Y-%m-%d)}}"
  printf 'FG-RUN %s day=%s\n' "$(date -u +%FT%TZ)" "$DAY" >> "$FGLOG"

  "$PHP" artisan sitemap:generate >> "$FGLOG" 2>&1
  rc=$?
  [ "$rc" -ne 0 ] && printf 'FAIL sitemap:generate rc=%s\n' "$rc" >> "$FGLOG"

  FG_DAY="$DAY" "$ARTISAN" artisan tinker bin/day-fg.php >> "$FGLOG" 2>&1
  rc=$?
  [ "$rc" -ne 0 ] && printf 'FAIL day-fg rc=%s day=%s\n' "$rc" "$DAY" >> "$FGLOG"
fi

exit 0

