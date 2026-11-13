# Deploying darkquora.com

`Deploy-DarkQuora.ps1` pipes `remote-deploy.sh` to the host over SSH. The remote script
fast-forwards a staging checkout of the bare repo, rsyncs the changed tracked files into
`public_html`, then runs the Laravel cache commands, migrations (with approval) and the
sitemap refresh, and finally checks that the site answers over HTTPS.

## Sitemaps are generated, not committed

`.gitignore` excludes `/public/sitemap*.xml`. `php artisan sitemap:generate` is the only
writer and `remote-deploy.sh` is the only thing that calls it. Two consequences:

1. **It must run after the pull.** The generator reads the server's own database and the
   server's own `APP_URL`, so the host in every `<loc>` is `darkquora.com`. It runs inside
   `remote-deploy.sh`; if you ever deploy by another route, run `sitemap:generate --strict`
   on the host afterwards and do not consider the release finished until it exits 0.
2. **Never commit a copy.** A committed `public/sitemap.xml` is served by the web server
   ahead of the `/sitemap.xml` route, so it silently shadows the controller and reappears
   on every pull.

The run is staged and swapped in: children first, the index last. A run that dies part way
leaves the previously served set live, and `--strict` refuses to publish at all when the
written reply count is short of the eligible rows.

An ungenerated index does not 404: the route answers `503` with `Retry-After: 600` so
Google retries instead of dropping the sitemap.

## Commands

```powershell
# After a deploy, verify what the host is actually serving.
php artisan sitemap:verify --remote

# Regenerate on the host without a code release (the daily schedule does the same thing).
ssh hostinger "cd ~/domains/darkquora.com/public_html && php artisan sitemap:generate --strict"
```

`seo:sitemaps` is an alias of `sitemap:generate`, from `$aliases` on the same command —
one implementation, two names. Both fail when the written reply count does not equal the
eligible row count.

A daily `sitemap:generate --strict` is scheduled in `routes/console.php`; it needs
`schedule:run` on a cron (or `schedule:work`), and is locked so two runs cannot overlap.

## SSH

`DARKQUORA_SSH_KEY` overrides the key path, which otherwise defaults to
`~/.ssh/id_ed25519`. No password or passphrase is stored.
