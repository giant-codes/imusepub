# Scheduled discussions

The admin composer is available at `/admin/scheduled-discussions`. It saves the question, answers, replies, author attribution, and topics in a private schedule record. Public content rows are created together only after the scheduled time, using the configured application timezone (Africa/Kampala by default). On publication, each scheduled item gets a random aggregate starting count from 159 through 259 likes. Every published question, answer, and reply, including existing discussions, gets another 15 aggregate likes on each monthly anniversary of that individual item's `created_at`. Existing content starts at its next future anniversary; past months are not applied retroactively. These counts are not attached to individual member accounts.

The initial local archive enrollment is resumable and can be run with:

```powershell
C:\xampp\php\php.exe artisan discussions:backfill-monthly-like-boosts
```

The scheduler also checks recent public content every five minutes so ordinary new discussions are enrolled automatically. Scheduled publications are enrolled in the same publication transaction.

To run the scheduler locally for a manual check, open a terminal in the project and run:

```powershell
C:\xampp\php\php.exe artisan schedule:work
```

Keep that process running while checking. The scheduled publisher and monthly like booster both check once per minute. The publisher does not publish future items early. To process items that are already due immediately, run:

```powershell
C:\xampp\php\php.exe artisan discussions:publish-scheduled
```

Scheduled payloads are not exposed through public routes, search results, or sitemaps. At publication, the question, answers, replies, randomized starting counts, and monthly boost records are written in one transaction. Public indexing notifications run after that transaction; sitemap output picks up published content on its next normal generation.
