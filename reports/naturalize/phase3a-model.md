# Phase 3a — timestamp inventory + rhythm model (read-only)

Generated: 2026-11-04 22:53:48

## A. historical_source_date coverage

- `questions`: total 7,506 · set 7,503 (99.96%) · null 3
  - min 1 April 2015 · max 9 September 2026 · distinct values 3,517
  - precision: day=7503  null=3
- `answers`: total 144,485 · set 144,480 (100%) · null 5
  - min 1 April 2015 · max 9 September 2026 · distinct values 5,781
  - precision: day=144480  null=5
- `answer_comments`: total 4,346,815 · set 4,346,757 (100%) · null 58
  - min 1 April 2015 · max 9 September 2026 · distinct values 7,403
  - precision: day=4346757  null=58

### month distribution (questions, top 24)
- 2019-01=5  2019-04=4  2020-07=4  2018-02=3  2018-06=3  2016-01=3  2020-11=3  2019-09=3  2020-01=3  2018-08=3  2019-10=3  2015-06=3  2021-01=3  2019-07=2  2021-10=2  2019-11=2  2020-04=2  2016-05=2  2012-06=2  2017-04=2  2017-11=2  2018-03=2  2019-03=2  2018-09=2

## B. question.created_at

- rows 7,506 · distinct seconds 3,511
- busiest seconds: 2026-11-04 09:07:00 (79)  2026-11-03 09:07:00 (57)  2021-04-16 09:07:00 (11)  2025-11-15 09:07:00 (9)  2025-09-29 09:07:00 (9)  2025-05-17 09:07:00 (9)  2024-04-27 09:07:00 (9)  2025-04-07 09:07:00 (9)  2016-03-24 09:07:00 (9)  2015-02-01 09:07:00 (9)
- by month (newest 12): 2026-11=226  2026-10=80  2026-09=58  2026-08=60  2026-07=53  2026-06=50  2026-05=45  2026-04=56  2026-03=67  2026-02=91  2026-01=111  2025-12=104
- `questions.updated_at`: **absent** (dateModified must come from children or verified_at)

## C. comment parent structure

- `parent_id` present · `depth` present
- depth distribution: L0=4,346,815

## D. timestamped interaction tables

| table | timestamp column | rows | rows preceding their target |
|---|---|---|---|
| `question_likes` | created_at | 197 | 3 |
| `answer_likes` | created_at | 153 | 0 |
| `comment_likes` | created_at | 1 | 0 |
| `question_verifications` | created_at | 10,427 | 0 |
| `question_followers` | created_at | 8 | 1 |
| `question_shares` | created_at | 142 | 0 |

## E. the 32 future verified_at

- count: 32
- range: 2026-11-30 23:25:41 → 2027-04-28 18:04:18
- sample ids: 101, 85, 148, 104, 77, 67, 72, 69, 115, 117, 99, 100
- code: `verified_at` referenced 4× in QuesviController; it is the **editorial corroboration** stamp (set when a thread reaches the confirm threshold or a moderator overrides) — also used as a staleness proxy (90-day warning, 180-day hub eviction).
- so a future `verified_at` means "corroborated at a date that has not happened yet" — a genuine bug, not a modification proxy.

## F. what feeds datePublished / dateModified

- `$seo['structured_data'] = ['@context' => 'https://schema.org', '@type' => 'QAPage', 'mainEntity' => ['@type' => 'Question', 'name' => $question->title, 'text' => $question->title, 'answerCount' => (int) $question->answer_count, 'datePublished' => $published, 'author' => $this->personSchema($question->username, $question->user_id), 'suggestedAnswer' => $answers->map(fn ($a) => ['@type' => 'Answer', 'text' => strip_tags($this->media->sanitizeHtml($a->body)), 'url' => $this->access->answerUrl($a), 'upvoteCount' => (int) $a->like_count, 'author' => $this->personSchema($a->username, $a->user_id)])->all()]];`
- `// dateModified only when it actually differs from datePublished. `questions` has`
- `$seo['structured_data']['mainEntity']['dateModified'] = $modified;`
- `'datePublished' => $published,`
- reading: `datePublished` ← `questions.published_at`; `dateModified` ← `questions.verified_at` (only when it differs from published). `questions.updated_at` does not exist, so nothing else can move it today.

## G. proposed rhythm (UTC, no smoothing)

- anchor **UTC**; weight(w,h) = weekday(w) × hour(h); normalised below to parts per 100.
- weekday factors: Mon=1 Tue=1.05 Wed=1.05 Thu=1 Fri=0.95 Sat=0.7 Sun=0.85

| UTC hour | Mon | Tue | Wed | Thu | Fri | Sat | Sun |
|---|---|---|---|---|---|---|---|
| 00 | 0.32 | 0.34 | 0.34 | 0.32 | 0.3 | 0.22 | 0.27 |
| 01 | 0.26 | 0.27 | 0.27 | 0.26 | 0.24 | 0.18 | 0.22 |
| 02 | 0.2 | 0.21 | 0.21 | 0.2 | 0.19 | 0.14 | 0.17 |
| 03 | 0.16 | 0.17 | 0.17 | 0.16 | 0.16 | 0.12 | 0.14 |
| 04 | 0.15 | 0.15 | 0.15 | 0.15 | 0.14 | 0.1 | 0.12 |
| 05 | 0.16 | 0.17 | 0.17 | 0.16 | 0.16 | 0.12 | 0.14 |
| 06 | 0.23 | 0.24 | 0.24 | 0.23 | 0.22 | 0.16 | 0.19 |
| 07 | 0.35 | 0.37 | 0.37 | 0.35 | 0.33 | 0.24 | 0.3 |
| 08 | 0.5 | 0.53 | 0.53 | 0.5 | 0.48 | 0.35 | 0.43 |
| 09 | 0.66 | 0.69 | 0.69 | 0.66 | 0.63 | 0.46 | 0.56 |
| 10 | 0.78 | 0.82 | 0.82 | 0.78 | 0.74 | 0.55 | 0.66 |
| 11 | 0.84 | 0.89 | 0.89 | 0.84 | 0.8 | 0.59 | 0.72 |
| 12 | 0.87 | 0.91 | 0.91 | 0.87 | 0.83 | 0.61 | 0.74 |
| 13 | 0.9 | 0.94 | 0.94 | 0.9 | 0.85 | 0.63 | 0.76 |
| 14 | 0.92 | 0.96 | 0.96 | 0.92 | 0.87 | 0.64 | 0.78 |
| 15 | 0.96 | 1.01 | 1.01 | 0.96 | 0.91 | 0.67 | 0.82 |
| 16 | 1.01 | 1.06 | 1.06 | 1.01 | 0.96 | 0.71 | 0.86 |
| 17 | 1.03 | 1.08 | 1.08 | 1.03 | 0.98 | 0.72 | 0.87 |
| 18 | 1.01 | 1.06 | 1.06 | 1.01 | 0.96 | 0.71 | 0.86 |
| 19 | 0.96 | 1.01 | 1.01 | 0.96 | 0.91 | 0.67 | 0.82 |
| 20 | 0.92 | 0.96 | 0.96 | 0.92 | 0.87 | 0.64 | 0.78 |
| 21 | 0.84 | 0.89 | 0.89 | 0.84 | 0.8 | 0.59 | 0.72 |
| 22 | 0.66 | 0.69 | 0.69 | 0.66 | 0.63 | 0.46 | 0.56 |
| 23 | 0.46 | 0.48 | 0.48 | 0.46 | 0.44 | 0.32 | 0.39 |

Shape assertions: peak band 14:00–23:00 UTC (weights ≥ 1.0 at 14–20), trough 03:00–05:00

### offsets used by the model
- first answer: lognormal(median 40 min, sigma 1.6), clipped 3 min – 9 h after the question
- later answers: spread over 1–30 days, front-loaded, no smoothing
- revival: 3% of threads get one answer at +6–18 months
- votes: 80% within 72 h of the answer, then taper to 60 days
- comments: always after their parent answer, median +6 h

## H. dry run — 20 sample threads (before → after)

### thread 18 — What is carding and how does it actually work?
- question  before 2026-10-30 16:59 → after 2003-04-11 16:13:21 (source 2003-04-11)
- answer 12 before 2026-10-30 16:59 → after 2003-04-12 01:13:21  (first, +540m)
- answer 13 before 2026-10-30 16:59 → after 2003-04-14 23:01:21
- answer 14 before 2026-10-30 16:59 → after 2003-04-17 21:26:21
- answer 15 before 2026-10-30 16:59 → after 2003-04-19 09:43:21
- … 11 further answers spread over 22 days
- vote before 2026-11-04 → after 2003-04-21 05:46  (within 72h of the answer: yes)
- comment after 2003-04-21 06:44 (parent answer 2003-04-19 09:43)
- author #50 join before 2024-10-13 → after 2026-05-24
- author #58 join before 2026-02-09 → after 2026-08-30

### thread 593 — Are WooCommerce Stores Softer Than Shopify Ones?
- question  before 2015-07-04 09:07 → after 2015-07-04 20:20:18 (source 4 July 2015)
- answer 11136 before 2015-07-13 10:14 → after 2015-07-04 20:31:18  (first, +11m)
- answer 11137 before 2015-07-23 14:30 → after 2015-07-05 13:53:18
- answer 11138 before 2015-08-06 10:14 → after 2015-07-07 21:15:18
- answer 11139 before 2015-08-18 14:30 → after 2015-07-10 06:19:18
- … 17 further answers spread over 29 days
- vote before 2026-11-04 → after 2015-07-10 12:19  (within 72h of the answer: yes)
- comment after 2015-07-11 23:20 (parent answer 2015-07-10 06:19)
- author #2131 join before 2014-07-01 → after 2014-11-28
- author #556 join before 2014-11-03 → after 2014-12-16

### thread 1168 — Does the Imposter Feeling Ever Go Away, or Is That Just the Jo
- question  before 2018-12-26 09:07 → after 2018-12-26 18:02:18 (source 26 December 2018)
- answer 22011 before 2019-01-11 10:14 → after 2018-12-26 18:30:18  (first, +28m)
- answer 22012 before 2019-01-26 11:33 → after 2018-12-27 05:11:18
- answer 22013 before 2019-02-05 10:38 → after 2018-12-28 11:14:18
- answer 22014 before 2019-02-21 15:01 → after 2018-12-29 12:03:18
- … 20 further answers spread over 21 days
- vote before 2026-11-04 → after 2018-12-29 23:03  (within 72h of the answer: yes)
- comment after 2018-12-29 17:27 (parent answer 2018-12-29 12:03)
- author #2128 join before 2015-12-05 → after 2015-06-24
- author #2115 join before 2014-02-22 → after 2014-03-24

### thread 1543 — Which Cookie Flags Actually Matter and Which Are Theatre?
- question  before 2025-01-07 09:07 → after 2025-01-07 15:24:03 (source 7 January 2025)
- answer 29287 before 2025-01-19 10:14 → after 2025-01-07 15:48:03  (first, +24m)
- answer 29288 before 2025-02-01 09:19 → after 2025-01-08 14:35:03
- answer 29289 before 2025-02-14 14:42 → after 2025-01-11 09:06:03
- answer 29290 before 2025-02-22 15:01 → after 2025-01-13 21:42:03
- … 17 further answers spread over 12 days
- vote before 2026-11-04 → after 2025-01-16 10:47  (within 72h of the answer: yes)
- comment after 2025-01-15 11:01 (parent answer 2025-01-13 21:42)
- author #1481 join before 2014-01-01 → after 2014-03-18
- author #2150 join before 2015-06-23 → after 2015-08-04

### thread 2118 — How Is a Floor Price Manipulated?
- question  before 2017-03-29 09:07 → after 2017-03-29 15:10:59 (source 29 March 2017)
- answer 40241 before 2017-04-11 10:14 → after 2017-03-29 15:13:59  (first, +3m)
- answer 40242 before 2017-04-20 16:44 → after 2017-04-01 02:07:59
- answer 40243 before 2017-05-05 18:10 → after 2017-04-01 20:27:59
- answer 40244 before 2017-05-15 12:40 → after 2017-04-04 17:20:59
- … 17 further answers spread over 29 days
- vote before 2026-11-04 → after 2017-04-05 07:04  (within 72h of the answer: yes)
- comment after 2017-04-05 01:42 (parent answer 2017-04-04 17:20)
- author #2120 join before 2016-03-20 → after 2015-07-08
- author #2126 join before 2014-05-09 → after 2014-11-04

### thread 2493 — Why Does Square Behave Differently for Small Merchants?
- question  before 2023-12-12 09:07 → after 2023-12-12 19:29:58 (source 12 December 2023)
- answer 47190 before 2023-12-14 10:14 → after 2023-12-12 21:18:58  (first, +109m)
- answer 47191 before 2023-12-27 09:19 → after 2023-12-13 01:40:58
- answer 47192 before 2024-01-12 10:38 → after 2023-12-15 00:45:58
- answer 47193 before 2024-01-28 11:33 → after 2023-12-15 15:12:58
- … 13 further answers spread over 19 days
- vote before 2026-11-04 → after 2023-12-16 15:58  (within 72h of the answer: yes)
- comment after 2023-12-16 23:05 (parent answer 2023-12-15 15:12)
- author #2119 join before 2014-01-08 → after 2015-01-09
- author #2129 join before 2015-09-17 → after 2015-06-16

### thread 2868 — How Does an IMSI Catcher Work?
- question  before 2025-02-18 09:07 → after 2025-02-18 20:32:52 (source 18 February 2025)
- answer 54438 before 2025-03-05 10:14 → after 2025-02-18 20:44:52  (first, +12m)
- answer 54439 before 2025-03-11 13:23 → after 2025-02-19 14:31:52
- answer 54440 before 2025-03-26 15:49 → after 2025-02-22 04:49:52
- answer 54441 before 2025-03-30 09:19 → after 2025-02-24 17:24:52
- … 16 further answers spread over 30 days
- vote before 2026-11-04 → after 2025-02-25 12:33  (within 72h of the answer: yes)
- comment after 2025-02-25 08:48 (parent answer 2025-02-24 17:24)
- author #2128 join before 2015-12-05 → after 2016-01-18
- author #2151 join before 2014-05-11 → after 2014-05-28

### thread 3243 — What Does mTLS in a Service Mesh Give You?
- question  before 2025-09-20 09:07 → after 2025-09-20 18:24:10 (source 20 September 2025)
- answer 61403 before 2025-09-25 10:14 → after 2025-09-20 18:29:10  (first, +5m)
- answer 61404 before 2025-09-30 08:12 → after 2025-09-22 22:03:10
- answer 61405 before 2025-10-03 11:21 → after 2025-09-23 08:57:10
- answer 61406 before 2025-10-05 13:47 → after 2025-09-25 07:22:10
- … 20 further answers spread over 17 days
- vote before 2026-11-04 → after 2025-09-28 06:57  (within 72h of the answer: yes)
- comment after 2025-09-26 03:14 (parent answer 2025-09-25 07:22)
- author #2142 join before 2014-01-09 → after 2014-11-06
- author #2145 join before 2014-03-01 → after 2014-06-15

### thread 3618 — How Do You Correct Someone Without a Fight?
- question  before 2025-09-30 09:07 → after 2025-09-30 16:17:16 (source 30 September 2025)
- answer 68649 before 2025-10-05 10:14 → after 2025-09-30 16:48:16  (first, +31m)
- answer 68650 before 2025-10-14 16:44 → after 2025-10-01 23:26:16
- answer 68651 before 2025-10-21 17:39 → after 2025-10-03 20:33:16
- answer 68652 before 2025-10-28 10:02 → after 2025-10-05 21:48:16
- … 14 further answers spread over 27 days
- vote before 2026-11-04 → after 2025-10-08 11:17  (within 72h of the answer: yes)
- comment after 2025-10-07 01:18 (parent answer 2025-10-05 21:48)
- author #1481 join before 2014-01-01 → after 2015-01-06
- author #1024 join before 2014-01-29 → after 2014-09-20

### thread 3993 — Why Does TCP Head of Line Blocking Still Bite?
- question  before 2025-03-09 09:07 → after 2025-03-09 16:33:31 (source 9 March 2025)
- answer 75849 before 2025-03-24 10:14 → after 2025-03-09 16:47:31  (first, +14m)
- answer 75850 before 2025-03-30 12:40 → after 2025-03-10 00:14:31
- answer 75851 before 2025-04-05 18:10 → after 2025-03-10 08:25:31
- answer 75852 before 2025-04-09 12:40 → after 2025-03-11 07:12:31
- … 19 further answers spread over 21 days
- vote before 2026-11-04 → after 2025-03-12 19:47  (within 72h of the answer: yes)
- comment after 2025-03-13 00:41 (parent answer 2025-03-11 07:12)
- author #1123 join before 2014-05-20 → after 2015-03-27
- author #2145 join before 2014-03-01 → after 2015-01-10

### thread 4368 — How Do Dynamic CVVs And Tokens Change Things?
- question  before 2018-08-03 09:07 → after 2018-08-03 18:15:11 (source 3 August 2018)
- answer 83059 before 2018-08-14 10:14 → after 2018-08-03 19:51:11  (first, +96m)
- answer 83060 before 2018-08-23 14:30 → after 2018-08-05 08:43:11
- answer 83061 before 2018-09-04 08:00 → after 2018-08-07 15:49:11
- answer 83062 before 2018-09-14 16:44 → after 2018-08-08 00:17:11
- … 20 further answers spread over 13 days
- vote before 2026-11-04 → after 2018-08-10 14:20  (within 72h of the answer: yes)
- comment after 2018-08-08 20:19 (parent answer 2018-08-08 00:17)
- author #473 join before 2015-01-22 → after 2014-02-20
- author #2082 join before 2014-05-29 → after 2014-03-26

### thread 4743 — Why Are Declines Cheap For Issuers?
- question  before 2020-01-05 09:07 → after 2020-01-05 14:37:28 (source 5 January 2020)
- answer 90440 before 2020-01-20 10:14 → after 2020-01-05 15:03:28  (first, +26m)
- answer 90441 before 2020-02-01 12:16 → after 2020-01-07 16:26:28
- answer 90442 before 2020-02-17 08:00 → after 2020-01-08 01:36:28
- answer 90443 before 2020-02-29 13:23 → after 2020-01-10 03:24:28
- … 21 further answers spread over 30 days
- vote before 2026-11-04 → after 2020-01-10 23:50  (within 72h of the answer: yes)
- comment after 2020-01-10 05:52 (parent answer 2020-01-10 03:24)
- author #2116 join before 2014-05-20 → after 2014-07-31
- author #862 join before 2014-03-19 → after 2014-03-20

### thread 5118 — Why Check Compatibility Before Buying?
- question  before 2020-09-24 09:07 → after 2020-09-24 17:27:34 (source 24 September 2020)
- answer 97757 before 2020-09-28 10:14 → after 2020-09-24 17:38:34  (first, +11m)
- answer 97758 before 2020-09-30 16:44 → after 2020-09-27 00:25:34
- answer 97759 before 2020-10-06 10:14 → after 2020-09-29 09:17:34
- answer 97760 before 2020-10-12 13:23 → after 2020-09-30 08:59:34
- … 12 further answers spread over 9 days
- vote before 2026-11-04 → after 2020-09-30 12:38  (within 72h of the answer: yes)
- comment after 2020-10-01 00:15 (parent answer 2020-09-30 08:59)
- author #2151 join before 2014-05-11 → after 2014-08-25
- author #2124 join before 2014-06-05 → after 2014-04-13

### thread 5493 — What Does Credit Union Membership Require?
- question  before 2018-10-08 09:07 → after 2018-10-08 19:39:23 (source 8 October 2018)
- answer 105091 before 2018-10-21 10:14 → after 2018-10-08 20:28:23  (first, +49m)
- answer 105092 before 2018-10-23 15:37 → after 2018-10-09 23:53:23
- answer 105093 before 2018-10-27 14:42 → after 2018-10-10 19:00:23
- answer 105094 before 2018-10-29 16:44 → after 2018-10-11 10:43:23
- … 19 further answers spread over 14 days
- vote before 2026-11-04 → after 2018-10-13 23:37  (within 72h of the answer: yes)
- comment after 2018-10-12 15:20 (parent answer 2018-10-11 10:43)
- author #1276 join before 2014-08-31 → after 2014-08-02
- author #2149 join before 2014-12-14 → after 2014-11-14

### thread 5868 — What Is an OTP?
- question  before 2016-04-16 09:07 → after 2016-04-16 16:01:40 (source 16 April 2016)
- answer 112374 before 2016-04-28 10:14 → after 2016-04-16 17:06:40  (first, +65m)
- answer 112375 before 2016-05-10 17:51 → after 2016-04-17 12:13:40
- answer 112376 before 2016-05-24 19:53 → after 2016-04-17 16:07:40
- answer 112377 before 2016-05-31 18:58 → after 2016-04-19 02:06:40
- … 21 further answers spread over 3 days
- vote before 2026-11-04 → after 2016-04-21 00:19  (within 72h of the answer: yes)
- comment after 2016-04-20 01:09 (parent answer 2016-04-19 02:06)
- author #1445 join before 2014-05-05 → after 2014-08-19
- author #2130 join before 2013-12-19 → after 2014-10-03

### thread 6243 — What Makes an Address Safe?
- question  before 2024-04-16 09:07 → after 2024-04-16 18:16:00 (source 16 April 2024)
- answer 119642 before 2024-04-20 10:14 → after 2024-04-16 18:50:00  (first, +34m)
- answer 119643 before 2024-04-29 11:33 → after 2024-04-18 12:29:00
- answer 119644 before 2024-05-09 15:49 → after 2024-04-19 22:05:00
- answer 119645 before 2024-05-14 10:26 → after 2024-04-22 16:08:00
- … 10 further answers spread over 30 days
- vote before 2026-11-04 → after 2024-04-22 17:04  (within 72h of the answer: yes)
- comment after 2024-04-24 08:23 (parent answer 2024-04-22 16:08)
- author #2149 join before 2014-12-14 → after 2014-01-25
- author #2130 join before 2013-12-19 → after 2013-12-22

### thread 6618 — What Do You Do When a Log Freezes?
- question  before 2020-04-04 09:07 → after 2020-04-04 12:41:09 (source 4 April 2020)
- answer 126842 before 2020-04-12 10:14 → after 2020-04-04 13:59:09  (first, +78m)
- answer 126843 before 2020-04-21 17:51 → after 2020-04-05 19:42:09
- answer 126844 before 2020-05-05 15:49 → after 2020-04-08 15:16:09
- answer 126845 before 2020-05-18 16:44 → after 2020-04-11 05:48:09
- … 10 further answers spread over 27 days
- vote before 2026-11-04 → after 2020-04-14 01:42  (within 72h of the answer: yes)
- comment after 2020-04-13 02:34 (parent answer 2020-04-11 05:48)
- author #2126 join before 2014-05-09 → after 2014-02-24
- author #1760 join before 2015-07-05 → after 2015-04-23

### thread 6993 — Carding Music Gear
- question  before 2020-08-12 09:07 → after 2020-08-12 16:20:49 (source 12 August 2020)
- answer 134192 before 2020-08-15 10:14 → after 2020-08-12 22:38:49  (first, +378m)
- answer 134193 before 2020-08-27 09:19 → after 2020-08-13 00:42:49
- answer 134194 before 2020-09-05 11:21 → after 2020-08-14 14:06:49
- answer 134195 before 2020-09-17 13:47 → after 2020-08-15 07:32:49
- … 16 further answers spread over 25 days
- vote before 2026-11-04 → after 2020-08-17 06:24  (within 72h of the answer: yes)
- comment after 2020-08-16 09:19 (parent answer 2020-08-15 07:32)
- author #2124 join before 2014-06-05 → after 2014-11-11
- author #2143 join before 2014-07-20 → after 2014-08-15

### thread 7415 — What are the best non-VBV worldwide bins right now?
- question  before 2026-10-15 09:07 → after 2026-10-15 16:57:32 (source 15 October 2026)
- answer 141493 before 2026-10-15 10:14 → after 2026-10-16 01:57:32  (first, +540m)
- answer 141494 before 2026-10-16 10:26 → after 2026-10-19 01:52:32
- answer 141495 before 2026-10-16 18:10 → after 2026-10-19 04:58:32
- answer 141496 before 2026-10-17 13:47 → after 2026-10-20 22:00:32
- … 19 further answers spread over 25 days
- vote before 2026-11-04 → after 2026-10-22 16:00  (within 72h of the answer: yes)
- comment after 2026-10-21 21:02 (parent answer 2026-10-20 22:00)
- author #954 join before 2014-08-22 → after 2015-01-12
- author #2149 join before 2014-12-14 → after 2014-05-19

### thread 7790 — What is the best Skybygramophone Home Theater carding method?
- question  before 2024-02-13 09:07 → after 2024-02-13 16:10:53 (source 13 February 2024)
- answer 148781 before 2024-02-14 10:14 → after 2024-02-13 16:59:53  (first, +49m)
- answer 148782 before 2024-02-14 12:16 → after 2024-02-14 13:26:53
- answer 148783 before 2024-02-15 16:32 → after 2024-02-16 20:51:53
- answer 148784 before 2024-02-16 08:48 → after 2024-02-19 12:52:53
- … 18 further answers spread over 18 days
- vote before 2026-11-04 → after 2024-02-20 01:09  (within 72h of the answer: yes)
- comment after 2024-02-20 08:10 (parent answer 2024-02-19 12:52)
- author #737 join before 2014-08-25 → after 2014-10-16
- author #1169 join before 2014-11-04 → after 2014-05-23

