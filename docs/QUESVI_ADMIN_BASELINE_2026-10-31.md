# Quesvi admin implementation baseline

Captured read-only from the local Laravel application and configured MySQL database on 2026-10-31, before admin feature migrations.

## Environment

- Project: `C:\xampp\htdocs\quesvi`
- App URL: `http://localhost/quesvi`
- Laravel: 12.70.2
- PHP: 8.2.12
- Database driver: MySQL/MariaDB on `127.0.0.1:3306`
- Database: `u709919885_quesvi`
- Existing registered migrations: 10, all reported as applied
- Existing routes: 103
- Mail: `log` driver; queue: `sync`
- App is local and maintenance mode is off

## Current data counts

| Table / record type | Count | Notes |
| --- | ---: | --- |
| Users | 10 | Existing accounts preserved |
| Questions | 1,631 | 1,629 have imported-author attribution; 2 have native user IDs; all 1,631 have `published_at` set |
| Answers | 31,323 | 31,320 have imported-author attribution; 3 have native user IDs; all 31,323 have `published_at` set |
| Replies/comments (`answer_comments`) | 896,049 | All have imported-author attribution; no native user IDs |
| Topics | 158 | |
| Question-topic links | 3,286 | |
| Question likes | 4 | Native like rows |
| Answer likes | 0 | Native like rows |
| Comment likes | 1 | Native like rows |
| Historical question-like baseline rows | 1,631 | |
| Historical answer-like baseline rows | 31,319 | |
| Historical comment-like baseline rows | 896,049 | |
| Question follows | 6 | |
| User follows | 0 | |
| Topic follows | 0 | |
| Saved questions | 1 | |
| Notifications | 87 | |
| Content reports | 0 | |
| Imported discussion authors | 24,676 | |
| Import batches | 11 | |
| Import record rows | 53,152 | 53,019 have imported-author attribution; 133 do not |
| Email verification records | 5 | |
| User session records | 26 | |
| Conversations/messages | 0 | No messaging tables currently exist |

The counts confirm that the working database is not limited to the earlier 133 imported discussions. Existing discussion rows have not been changed by this inventory.

## Existing features/schema observed

- Current user accounts use the `users` table with username, email, password hash, profile image, email verification timestamp, creation timestamp, and remember token.
- Questions and answers already have public/member audience, publication timestamp, hidden timestamp, imported author, and historical source metadata.
- Replies are stored in `answer_comments` and currently have hidden state and imported-author metadata, but no publication/moderation state.
- Existing Q&A authoring uses private drafts; its current publish action immediately creates published questions/answers.
- Existing moderation is member-account permission based (`moderation_permissions`) and handles hide/restore/report workflows; it is not an admin dashboard or pending-review workflow.
- Existing signup verification and password-reset routes are present. Email delivery is currently configured to the log driver.
- There are no admin account, conversation, or message tables and no `/admin` routes in the current route list.

## Protected backup

- File: `C:\xampp\quesvi-private-backups\quesvi-20261031-155050.sql`
- Size: 306,220,060 bytes
- SHA-256: `413A092D326991741E11778FAF88D539351294B05AE2A4BDCF47FAFEBCF1F644`
- Dump contains 48 table definitions and was read for verification.
- Backup folder ACL is restricted to the current Windows account.
- The temporary MySQL client credentials file was overwritten after the dump completed.

## Read-only access limitation

`php artisan db:show --counts` could not read `performance_schema.session_status` because the local database account lacks that permission. Application table/schema inspection and record counts succeeded. No grant expansion is needed for this work.
