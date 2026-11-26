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
LOG_LOCK=$LOG.lock
ROTATION_STAMP=$HOME/logs/.schedule-log-rotated
PUBLOG=$HOME/logs/publish-scheduled.log
FGLOG=$HOME/logs/fg.log
REL=/home/u709919885/domains/imusepub.com/current
PHP="${PUBTICK_PHP:-/usr/bin/php}"
ARTISAN="${PUBTICK_ARTISAN:-/opt/alt/php83/usr/bin/php}"

with_schedule_log_lock() (
  umask 077
  exec 9>> "$LOG_LOCK" && flock -x 9 && "$@"
)

append_schedule_line() {
  printf '%s\n' "$*" >> "$LOG"
}

log_failure() {
  with_schedule_log_lock append_schedule_line "FAIL $(date -u +%FT%TZ) $*"
}

rotate_schedule_log() (
  if [ -f "$ROTATION_STAMP" ]; then
    local now last
    now=$(date -u +%s) && last=$(stat -c %Y -- "$ROTATION_STAMP") || exit 1
    if [ "$last" -le "$now" ] && [ "$((now - last))" -lt 604800 ]; then
      exit 0
    fi
  fi

  # Replace rather than truncate so readers that already opened the old inode can finish.
  local retained original_size retained_size
  retained=$(mktemp -- "$LOG.rotate.XXXXXX") || exit 1
  trap 'rm -f -- "$retained"' EXIT
  tail -n 20000 -- "$LOG" > "$retained" || exit 1
  original_size=$(stat -c %s -- "$LOG") && retained_size=$(stat -c %s -- "$retained") || exit 1
  if [ "$retained_size" -lt "$original_size" ]; then
    chmod --reference="$LOG" -- "$retained" && mv -fT -- "$retained" "$LOG" || exit 1
  fi
  touch -- "$ROTATION_STAMP"
)

begin_tick() {
  append_schedule_line "TICK $(date -u +%FT%TZ)" || return 1
  if ! rotate_schedule_log; then
    append_schedule_line "FAIL $(date -u +%FT%TZ) schedule log rotation"
  fi
}

append_schedule_output() {
  cat -- "$1" >> "$LOG"
}

run_laravel_schedule() (
  local output rc
  if ! output=$(mktemp -- "$LOG.artisan.XXXXXX"); then
    log_failure 'schedule:run log tempfile'
    exit 1
  fi
  trap 'rm -f -- "$output"' EXIT
  "$PHP" artisan schedule:run > "$output" 2>&1
  rc=$?
  with_schedule_log_lock append_schedule_output "$output" || log_failure 'schedule:run log append'
  [ "$rc" -eq 0 ] || log_failure "schedule:run rc=$rc"
)

# Make the log directory before writing the heartbeat, including on a fresh host.
mkdir -p "$HOME/logs" 2>/dev/null
with_schedule_log_lock begin_tick

cd "$REL" || { rc=$?; log_failure "cd resolution=$REL rc=$rc"; exit 1; }

[ -x "$PHP" ] || log_failure "php missing=$PHP"
[ -x "$ARTISAN" ] || log_failure "artisan php missing=$ARTISAN"
[ -f artisan ] || log_failure "artisan file missing in $REL"

# Use a distinct flock conflict code so a publisher exit of 1 is recorded as a failure.
flock -n -E 75 /tmp/imusepub-publish.lock "$ARTISAN" artisan discussions:publish-scheduled >> "$PUBLOG" 2>&1
rc=$?
case "$rc" in
  0)
    # Shared with the read-only watchdog and preserved across releases.
    touch -- storage/logs/pubtick-heartbeat || log_failure 'publisher heartbeat write'
    ;;
  75) with_schedule_log_lock append_schedule_line "SKIP publish (lock held) $(date -u +%FT%TZ)" ;;
  *) log_failure "publish rc=$rc" ;;
esac

if [ "${1:-}" != --skip-schedule ]; then
  run_laravel_schedule
fi

# Staleness alarm: a backlog this deep means ticks cannot keep up — or, more often, that nothing is
# driving them. Alert-only; the drip resumes on its own once ticks come back.
DUE=$("$ARTISAN" artisan realism:due 2>/dev/null | tr -dc '0-9')
STALE_OVER="${PUBTICK_STALE:-120}"
if [ -n "$DUE" ] && [ "$DUE" -gt "$STALE_OVER" ]; then
  with_schedule_log_lock append_schedule_line "STALE due=$DUE over=$STALE_OVER $(date -u +%FT%TZ)"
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

