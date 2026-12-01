# Tick heartbeat

Appended by `.github/workflows/keepalive.yml` on the 1st of each month (and on demand via
`workflow_dispatch`). Its only job is to keep the repository active so GitHub does not disable the
scheduled `tick` workflow after ~60 days of inactivity — a disabled schedule looks exactly like a
dead driver.

If the newest line is more than ~2 months old, treat the drip as un-scheduled and check
`Actions → tick` for a disabled workflow.

- 2026-11-26 bootstrapped with the tick route and the primary/backup drivers.
2026-11-26T14:39:55Z keepalive: scheduled workflows confirmed alive
2026-12-01T06:38:16Z keepalive: scheduled workflows confirmed alive
