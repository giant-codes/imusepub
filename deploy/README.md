# Deploying iMusePub

Use the iMusePub runner from the local project to publish to `https://imusepub.com`.
The runner packages the current application files, including uncommitted edits and new
assets. Neither Git push nor an old deployment repository is part of the workflow.

```powershell
# Validate the local release paths and display the target.
pwsh -NoProfile -File .\deploy\Deploy-iMusePub.ps1 -PreviewOnly

# Publish the working files.
pwsh -NoProfile -File .\deploy\Deploy-iMusePub.ps1 -Deploy
```

To prepare a release without switching the website over, run `-Stage`, then use
`-ActivateRelease <id>` with the printed ID when it is ready. `-Stage -Migrate` is
available for the first release, before there is an active deployment.

The runner uses the existing Hostinger SSH connection and `~/.ssh/id_ed25519`.
Set `IMUSEPUB_SSH_KEY` to override the private key path. Use `-Deploy -Migrate` after
reviewing pending migrations and backing up the production database. A normal deployment
stops before activating a release if any migrations are pending.

## Hostinger layout

All paths are relative to `/home/u709919885/domains/imusepub.com`.

| Path | Contents |
| --- | --- |
| `shared/.env` | Production settings and credentials, provisioned independently of the runner |
| `shared/storage` | Laravel logs, sessions, cache and application storage |
| `public_html/assets/uploads` | Public member media written by the app |
| `releases/<id>` | Application code, dependencies, and generated sitemaps for a release |
| `current` | Link to the active release |
| `public_html` | Public assets plus an entry point for the active Laravel release |

Set `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://imusepub.com` and a valid
`APP_KEY` in `shared/.env`. Use the Hostinger database and user `u709919885_imusepub`.
The runner omits local credentials, database dumps, uploads and runtime storage. Move
production data and media separately when needed.

The runner generates the sitemap set against the configured live database before switching
the active release. If the sitemap uses a different host, check the `canonical_domain`
setting in the admin panel. Configure Hostinger's cron to run `php artisan schedule:run`
each minute from `current` if the site's periodic jobs are needed.

The Hostinger web root is fixed, so public assets are synced before switching the `current`
link. Previous releases remain available on the server. Review static asset compatibility
and any database migrations separately when rolling back a release.
