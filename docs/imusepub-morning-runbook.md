# iMusePub morning runbook — 27 November 2026

All operator times are Kampala time (`UTC+03:00`). The publish window is on **27 November**. The F/G archive being verified is **26 November**. The Hostinger publisher runs every minute, with GitHub Actions as backup.

## Morning checks

| Kampala time | Check | Pass |
| --- | --- | --- |
| 05:45 | Read the unattended snapshot. Record HTTP status for `/`, `/people`, and `/topics`, confirm `storage/framework/down` is absent, record `realism:due`, check the last 10 minutes of `TICK` lines, and record `fails_last_hour` from `GET /_tick/status`. | All three responses are 200, no maintenance marker, `due=0`, recent `TICK` lines, `fails_last_hour=0`. |
| 06:00–07:00 | Observe unattended publication. Record the exact first actual publish time, each batch size, and the intended and displayed timestamps for every item. | Published items have the intended payload timestamps to the second. No failed or missing rows. Publish batches may be held until eligible under the existing minimum and hold. |
| 06:10 | Read `~/logs/fg.log` for archive day `2026-11-26` and tie the verdict to the 06:07 invocation. | The matching result contains both `verdict=PASS` and `shape=informational`. |
| After observing the F/G hook | Run the read-only day F/G summary on local and live and compare. | `F=`, `G=`, and `verdict=` are identical, with `F=pass G=pass verdict=PASS` on both. |

The 05:45 capture is armed in **Hostinger hPanel → Cron Jobs**. Hostinger uses UTC. The saved entry is `45 2 27 11 *` and runs the following command at 02:45 UTC on 27 November:

```sh
/opt/alt/php83/usr/bin/php /home/u709919885/bin/imusepub-morning-snapshot.php 2026-11-27
```

The script exits outside the specified UTC date and uses a lock and result file to prevent a second capture. Read `~/logs/imusepub-0545-2026-11-27.json` over SSH. The separate Codex one-shot only reads and reports that artifact when the desktop is available. If the artifact is absent, record that failure separately from any later manual checks. The snapshot does not publish.

Any failed cell starts the abort evaluation below immediately. Preserve the failing output and timestamp. Do not force a publish or run the F/G hook to fill a missing cron record.

## Evidence to collect

### Snapshot and watchdog

- The 05:45 `TICK` check covers `02:35`–`02:45 UTC` on 27 November. Read UTC timestamps embedded in `~/logs/schedule.log`. A recent file modification time alone is insufficient. Use the existing Bearer authentication for the status endpoint and keep its value out of logs and incident notes.
- The minute wrapper checks rotation once per week and keeps the newest 20,000 lines of `schedule.log`. The lock file is `~/logs/schedule.log.lock` and the last successful rotation check is recorded by the mtime of `~/logs/.schedule-log-rotated`.
- Check `php artisan realism:due` from the active release. It counts only rows still `scheduled` and due at the time of the check. Also check publisher output and newly `failed` rows. A low due count does not prove successful publishing if rows became `failed`.
- For a watchdog incident, record the latest distinct probe run IDs, branch, conclusion, timestamps, and available HTTP/status output. The relevant workflow is `watchdog.yml` on `main`. A rerun of one run ID is one observation. Skipped, cancelled, and intentional test runs are not successful probes.

### Actual publishes and batches

Take a read-only snapshot of `~/logs/publish-scheduled.log` and `~/logs/schedule.log` just before the window, then read new output during and after the window. For each publisher invocation, record the new `Published N scheduled discussion(s); M failed or skipped.` line, its associated tick time, and the matching new database rows. Check the `tick` and `tick-backup` run logs for any fallback batches. Some batches straddle a minute boundary, so counting rows by minute is only an approximation if the publisher output is missing.

Verify the database identity and session clock before using the query, especially when comparing live with local. Use Kampala time on both connections. The live database is `u709919885_imusepub` and the local database is `scratch_imusepub`.

```sql
SELECT DATABASE() AS database_name, @@session.time_zone AS session_timezone,
       TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(), NOW()) AS utc_offset_seconds;

SELECT sd.id, sd.scheduled_at, sd.published_at AS actual_at,
       q.slug, q.published_at AS displayed_at,
       JSON_UNQUOTE(JSON_EXTRACT(sd.payload, '$.question.created_at')) AS intended_at
FROM scheduled_discussions AS sd
LEFT JOIN questions AS q ON q.id = sd.published_question_id
WHERE sd.status = 'published'
  AND sd.published_at >= '2026-11-27 06:00:00'
  AND sd.published_at <  '2026-11-27 07:00:00'
ORDER BY sd.published_at, sd.id;
```

The first row gives the first actual publish in the window. Compare `displayed_at` and `intended_at` as instants to the second, parsing an explicit payload offset if present and otherwise using the application timezone. A missing question link is a failure. An item can publish later than its archive timestamp and still be correct. Two items due at 06:17 with a five-item minimum can legitimately wait about 20 minutes. If a low count remains in `Holding` after it should be eligible, check the oldest due time, `FAIL` lines, and newly failed rows.

**Day 1 decision:** Two or three batches across the day are acceptable if the displayed timestamps match the payload. Record actual batch sizes before drawing conclusions. If the day's items land in one block, investigate collapsed windows with the recorded tick, published-row, and payload evidence. Keep `min_batch` and the guard unchanged tonight and tomorrow. Consider a target-proportional minimum only if a week of low-count days shows repeated clumping.

### F/G evidence and comparison

At 06:10, correlate the result to the `FG-RUN 2026-11-27T03:07:…Z day=2026-11-26` block in `~/logs/fg.log`. Earlier minute-07 runs may also mention the same archive day. Check for both tokens on the result line regardless of order. `PASS (empty day)` without `shape=informational` does not meet this check.

After collecting the unattended evidence, compare summaries from the same archive date on both hosts. Run these from their respective Laravel roots. The verifier reads the database and may sample HTTP URLs. Leave its output on the command stream and preserve `~/logs/fg.log` as the cron record.

```powershell
# Local, from C:\xampp\htdocs\iMusePub
$previousFgDay = $env:FG_DAY
try {
    $env:FG_DAY = '2026-11-26'
    php artisan tinker bin/day-fg.php
} finally {
    $env:FG_DAY = $previousFgDay
}
```

```sh
# Live, inside the authenticated Hostinger SSH session
cd ~/domains/imusepub.com/current
FG_DAY=2026-11-26 php artisan tinker bin/day-fg.php
```

Save the `FG 2026-11-26` lines side by side. Compare `F=`, `G=`, and `verdict=` separately. Report item counts and shape too, even if the three required outcomes match. For any row-level difference, reconcile archive items by stable question slug and ordered children, comparing content, author, and payload-derived times. Database IDs and actual scheduler execution times can differ between hosts.

## Abort procedure

Evaluate the following rules in order on any failed morning check, when the live backlog crosses a threshold, or when the watchdog fails. Count `due` using the live `realism:due` reading. Record its timestamp and the matching local reading. Capture the relevant log lines and run IDs before changing state.

| Priority | Trigger | Action before diagnosis |
| --- | --- | --- |
| 1 | Live `due > 300` at any time, **or** two consecutive distinct watchdog failures. | Quarantine the current Kampala day's remaining `scheduled` rows on both sides by setting `status='failed'`. Record the exact rows. |
| 2 | After 07:00 Kampala, live `due > 120`, and priority 1 is not met. | Move the current Kampala day's remaining `scheduled` rows `+1 day` on both sides. Record the original and new values. |
| 3 | A morning cell failed and neither write threshold is met. | Stop morning sign-off, save evidence, and diagnose. No row update is authorized under this branch. |

The thresholds are strict. Exactly 120 or 300 does not cross the corresponding threshold. Priority 1 wins when both apply. A successful watchdog run breaks a failure streak. Do not schedule an extra driver or change the 60-second guard during abort or diagnosis.

### Record and lock before changing rows

1. Open one incident ledger with a UTC incident ID and Kampala decision time. Record the trigger, checks, run IDs, live/local `due`, database names, and before counts by scheduled date and status. If due is high, record overdue counts by `DATE(scheduled_at)` so older backlog remains visible.
2. Freeze the intended day in the ledger at the incident decision time. For the 27 November run, select only rows with `status='scheduled'`, `published_question_id IS NULL`, `published_at IS NULL`, and `scheduled_at >= '2026-11-27 00:00:00' AND scheduled_at < '2026-11-28 00:00:00'`. Existing local/live cohort differences are possible. Record each side's actual cohort, and investigate unexpected differences without broadening the selection.
3. On live, use the existing publisher flock at `/tmp/imusepub-publish.lock` to coordinate the update. On each database, use a transaction and select the cohort with `FOR UPDATE`. The database row lock also coordinates any publisher that does not take the file lock. Before updating, save the selected IDs, stable payload slugs, original `scheduled_at`, `status`, `last_error`, `updated_at`, and payload digests in a private incident record. Save it outside version control with restricted access. Never include secrets or payload bodies in the shared notes.
4. Update only those captured IDs with predicates for their recorded `scheduled_at`, still-`scheduled` status, and still-null publication fields. Verify the affected count, exact requested field changes, and unchanged payload digests before committing each side. If a side cannot be updated safely, record which side committed and stop. The two databases are not one transaction. Resume the same incident only on the unmodified side after rechecking its recorded predicates.

### Apply the selected action

- **Quarantine:** Change the selected rows to `failed` and set an incident marker such as `ops-quarantine:<incident-id>` in `last_error`. Keep `scheduled_at`, the payload, and publication fields. Preserve the original `last_error` in the ledger. Report before and after counts, then diagnose the publisher, heartbeat, backlog, or maintenance failure. A pre-existing `failed` row is outside the cohort.
- **Shift:** For each captured row, set `scheduled_at` to its **recorded original value plus one calendar day**. For this run that moves the cohort from 27 November to 28 November while preserving its scheduled time of day. Keep status, payload, and publication fields. Verify destination counts and spacing, including rows already scheduled for that day. The historical `tmp_shift.php` targets a different date and is unsuitable. A repeat evaluation of this incident must not add another day to a row already moved.
- **Requeue after a quarantine:** After fixing the cause, match only the ledger IDs that are still `failed`, still unpublished, and still carry this incident's marker. Lock them again. Restore `status='scheduled'` and the original `last_error`. Preserve the original schedule if it is still in the future. If that window has passed, record a future schedule before requeuing, keeping the intended spacing and the same offsets on both sides. Do not release past-due times as a single catch-up batch. Verify the release count, payload hashes, and watchdog recovery. The marker and status predicates prevent a repeat release.

After either write, rerun `realism:due` on both sides and record new counts by scheduled date and status. Older overdue rows are outside the current-day cohort and may still contribute to `due`. Record that separately and diagnose before expanding scope. If a later check triggers the emergency branch after a completed shift, do not silently chase shifted rows into the next day.
