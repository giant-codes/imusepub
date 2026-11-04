# Phase 0 — baseline discovery (read-only)

Generated: 2026-11-04 17:12:11  ·  DB: u709919885_quesvi

Counts: questions=7,506 (hidden 8)  answers=144,485  comments=4,346,815  users=2,237  topics=305

## A. Timestamp integrity

- answers: total=144,485 distinct_second_timestamps=102,062
- answers stamped on a second shared with another answer: rows=70,390 groups=27,967 biggest_group=120
- busiest answer timestamps: 2026-11-04 10:14:00 (120)  2026-11-03 10:14:00 (61)  2026-11-04 09:31:00 (59)  2026-11-04 14:42:00 (57)  2026-11-04 18:58:00 (57)

### answer.created_at minus question.created_at
- delta buckets: <1h=997  1-24h=1,828  1-7d=9,487  30d+=104,780  7-30d=25,492  negative=1,901
- answers dated before their own question: 2,023

### comment.created_at minus answer.created_at
- delta buckets: <1h=26,880  1-24h=159,077  1-7d=709,569  7d+=3,393,713  negative=57,576
- comments dated before their own answer: 57,576

### verified_at
- verified_at set: 1,502  in the FUTURE: 32  range 2026-03-30 12:47:43 -> 2027-04-28 18:04:18
- by year: 2026=1471  2027=31

### like/vote rows older than their target
- question_likes: total=198 earlier_than_target=3
- answer_likes: total=154 earlier_than_target=0
- comment_likes: total=1 earlier_than_target=0

## B. User distribution

- distinct users with >=1 answer: 2047  p50=52 p90=63 p99=849 max=909  p90/p50 ratio=1.21
- distinct users with >=1 question: 1708  p50=3 p90=5 p99=47 max=61
- users with 0 posts: 71   no bio: 10   no avatar: 2,236
- users whose join date is AFTER their first post: 1,222
- users who only ever answered (never asked): 458

### Handle pattern buckets (of 2,237 handles)
- pure word: 1,403
- word+digits(1-2): 63
- word+long digits: 529
- leet: 274
- underscore: 238
- has digit at all: 610
- handle length histogram: 4=11  5=22  6=78  7=142  8=266  9=369  10=403  11=391  12=265  13=142  14=91  15=48  16=9

## C. Vote and comment shape

- votes per ANSWER (baseline+adjustment+native, as rendered): buckets: 40+=144,485
- votes per QUESTION: buckets: 40+=7,506
- baseline answer votes: min=257 max=589 avg=384.4 (native answer_likes rows: 154)
- comments per ANSWER: buckets: 0=3  1-2=1  3-9=2,463  10-40=142,018
- answers per QUESTION (first 12 buckets): 0=6  1=1  2=2  11=3  12=5  13=521  14=526  15=529  16=509  17=520  18=758  19=532
- zero-answer threads: 6
- accepted-answer COLUMN present: NO — no accepted/ best-answer column exists in the schema

## D. Text shape

- question body length: buckets: 1-39=2,984  40-119=4,397  120-399=124  400+=1
- answer body length: buckets: 1-39=3  40-119=5  120-399=128,003  400+=16,474

### Duplicate title groups (6)
- "How does the Coingate route work and what makes it different from other ramps?" x2
    - id=48  slug=how-does-the-coingate-route-work-and-what-makes-it-different-from-other-ramps-2  created=2026-10-30 17:00:08  answers=0  first_answer_len=
    - id=55  slug=how-does-the-coingate-route-work-and-what-makes-it-different-from-other-ramps  created=2026-10-30 17:00:12  answers=40  first_answer_len=1771
- "What is the Moonpay method and where exactly does it break?" x2
    - id=47  slug=what-is-the-moonpay-method-and-where-exactly-does-it-break-2  created=2026-10-30 17:00:07  answers=0  first_answer_len=
    - id=54  slug=what-is-the-moonpay-method-and-where-exactly-does-it-break  created=2026-10-30 17:00:11  answers=40  first_answer_len=1630
- "What is the Bitmachina method and why does the Simplex checkout matter?" x2
    - id=46  slug=what-is-the-bitmachina-method-and-why-does-the-simplex-checkout-matter-2  created=2026-10-30 17:00:06  answers=0  first_answer_len=
    - id=53  slug=what-is-the-bitmachina-method-and-why-does-the-simplex-checkout-matter  created=2026-10-30 17:00:11  answers=40  first_answer_len=1681
- "Does Trust Wallet work as a CC-to-BTC rail, and how?" x2
    - id=45  slug=does-trust-wallet-work-as-a-cc-to-btc-rail-and-how-2  created=2026-10-30 17:00:06  answers=0  first_answer_len=
    - id=52  slug=does-trust-wallet-work-as-a-cc-to-btc-rail-and-how  created=2026-10-30 17:00:10  answers=40  first_answer_len=1678
- "What is the full Amazon method, from account to drop to exit?" x2
    - id=50  slug=what-is-the-full-amazon-method-from-account-to-drop-to-exit-2  created=2026-10-30 17:00:09  answers=0  first_answer_len=
    - id=57  slug=what-is-the-full-amazon-method-from-account-to-drop-to-exit  created=2026-10-30 17:00:13  answers=46  first_answer_len=2102
- "Is Kraken usable as a CC-to-BTC rail, or is it bank-only in practice?" x2
    - id=49  slug=is-kraken-usable-as-a-cc-to-btc-rail-or-is-it-bank-only-in-practice-2  created=2026-10-30 17:00:08  answers=0  first_answer_len=
    - id=56  slug=is-kraken-usable-as-a-cc-to-btc-rail-or-is-it-bank-only-in-practice  created=2026-10-30 17:00:12  answers=38  first_answer_len=1520

### Title template matches
- Explained Without Any Jargon: 1
- Complete Guide: 0
- Everything You Need to Know: 0
- Ultimate: 1
- The Best : 685
- Top digit: 56
- in 20xx: 15
- How To: 6
- How Do: 2,115
- What Is: 1,239
- titles ending in "?": 6,859   ALL-CAPS titles: 0   titles over 90 chars: 1
- titles starting with a lowercase letter: 2

## E. Surfaces to strip (grep of resources/views, routes, app)

- `people/imported` — 5 hit(s) e.g. resources/views\quesvi\comments.blade.php:5, resources/views\quesvi\show.blade.php:13, resources/views\quesvi\_card.blade.php:5, resources/views\quesvi\_discussion.blade.php:2, routes\quesvi.php:33
- `imported_author` — 47 hit(s) e.g. resources/views\quesvi\comments.blade.php:5, resources/views\quesvi\show.blade.php:13, resources/views\quesvi\show.blade.php:14, resources/views\quesvi\_card.blade.php:5, resources/views\quesvi\_discussion.blade.php:2, app\DiscussionImport\HistoricalDiscussionRecovery.php:197
- `historical_source_date` — 17 hit(s) e.g. resources/views\layouts\_footer.blade.php:5, resources/views\questions\_card.blade.php:8, resources/views\quesvi\comments.blade.php:5, resources/views\quesvi\show.blade.php:13, resources/views\quesvi\_card.blade.php:5, resources/views\quesvi\_discussion.blade.php:2
- `historical_date_precision` — 7 hit(s) e.g. app\DiscussionImport\HistoricalDiscussionWriter.php:52, app\DiscussionImport\HistoricalDiscussionWriter.php:181, app\DiscussionImport\HistoricalDiscussionWriter.php:195, app\DiscussionImport\HistoricalDiscussionWriter.php:234, app\DiscussionImport\HistoricalDiscussionWriter.php:301, app\DiscussionImport\HistoricalDiscussionWriter.php:317
- `discussion_import` — 38 hit(s) e.g. app\DiscussionImport\HistoricalDiscussionRecovery.php:30, app\DiscussionImport\HistoricalDiscussionRecovery.php:63, app\DiscussionImport\HistoricalDiscussionRecovery.php:67, app\DiscussionImport\HistoricalDiscussionRecovery.php:81, app\DiscussionImport\HistoricalDiscussionRecovery.php:83, app\DiscussionImport\HistoricalDiscussionRecovery.php:112
- `historical_` — 56 hit(s) e.g. resources/views\layouts\_footer.blade.php:5, resources/views\questions\_card.blade.php:8, resources/views\quesvi\comments.blade.php:5, resources/views\quesvi\show.blade.php:13, resources/views\quesvi\_card.blade.php:5, resources/views\quesvi\_discussion.blade.php:2
- `content_like_adjustments` — 11 hit(s) e.g. app\Http\Controllers\AdminContentController.php:169, app\Http\Controllers\AdminContentController.php:184, app\Http\Controllers\AdminDashboardController.php:35, app\Http\Controllers\QaInteractionController.php:64, app\Http\Controllers\QaInteractionController.php:114, app\Http\Controllers\QaInteractionController.php:235
- `'imported'` — 9 hit(s) e.g. resources/views\layouts\_footer.blade.php:5, app\DiscussionImport\HistoricalDiscussionRecovery.php:145, app\DiscussionImport\HistoricalDiscussionRecovery.php:190, app\DiscussionImport\HistoricalDiscussionRecovery.php:201, app\DiscussionImport\HistoricalDiscussionRecovery.php:221, app\DiscussionImport\HistoricalDiscussionWriter.php:157
- `Imported` — 7 hit(s) e.g. resources/views\admin\content\index.blade.php:6, app\Http\Controllers\QaInteractionController.php:252, app\Http\Controllers\QaInteractionController.php:324, app\Http\Controllers\QaInteractionController.php:427, app\Http\Controllers\QuesviController.php:61, app\Http\Controllers\QuesviController.php:553

## Verdict

Answers within an hour of their question: **2%**; more than 30 days after it: **72.5%**. 
Answers sharing a second with another answer: **48.7%** of rows (102062 distinct seconds across 144,485 rows). 
That is a stamped corpus, not a grown one. Roughly half of all answers land on a second another answer already occupies, and the delta curve has almost no head (2% inside an hour) but a very heavy tail (>30 days), which is the importer writing a fixed offset rather than a rhythm. Phase 3 is therefore a rebuild of every answer and comment timestamp, not a tidy-up. On the timestamp finding alone this is nearer a **two-month** shape: ~150k rows have to move, the first-answer and revival tails have to be created, and vote/comment ordering re-derived after. Nothing downstream (titles, engagement, schema) is hard, but none of it should start until the clock is honest.
