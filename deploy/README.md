# Deploying darkquora.com

`Deploy-DarkQuora.ps1` pipes `remote-deploy.sh` to the host over SSH. The remote script
fast-forwards a staging checkout of the bare repo, rsyncs the changed tracked files into
`public_html`, then runs the Laravel cache commands, migrations (with approval) and the
sitemap refresh, and finally checks that the site answers over HTTPS.

## Sitemaps are generated, not committed

`.gitignore` excludes `/public/sitemap*.xml`. `php artisan sitemap:generate` is the only
writer. Two consequences:

1. **It must run after the pull.** The generator reads the server's own database and the
   server's own `APP_URL`, so the host in every `<loc>` is `darkquora.com`. It runs inside
   `remote-deploy.sh`; if you ever deploy by another route, run `deploy/refresh-sitemap.ps1`
   yourself afterwards and do not consider the release finished until it exits 0.
2. **Never commit a copy.** A committed `public/sitemap.xml` is served by the web server
   ahead of the `/sitemap.xml` route, so it silently shadows the controller and reappears
   on every pull.

An ungenerated index does not 404: the route answers `503` with `Retry-After: 600` so
Google retries instead of dropping the sitemap.

## Commands

```powershell
# After a deploy, verify what the host is actually serving.
php artisan sitemap:verify --remote

# Regenerate the sitemaps on the host without a code release.
.\deploy\refresh-sitemap.ps1 -Remote

# Regenerate locally (defaults to C:\tools\php84\php.exe; override with $env:PHP_CLI).
.\deploy\refresh-sitemap.ps1
```

Both paths run `sitemap:generate --strict`, which fails when the written reply count does
not equal the eligible row count, and log to `deploy/logs/sitemap-*.log`.

A daily `sitemap:generate --strict` is scheduled in `routes/console.php`; it needs
`schedule:run` on a cron (or `schedule:work`), and is locked so two runs cannot overlap.

## SSH

`DARKQUORA_SSH_KEY` overrides the key path, which otherwise defaults to
`~/.ssh/id_ed25519`. No password or passphrase is stored.
