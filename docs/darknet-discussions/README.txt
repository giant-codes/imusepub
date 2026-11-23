DARK WEB DISCUSSION SERIES — AUTHORING NOTES (NOT AN IMPORT INPUT)

PURPOSE
Author new, SEO-targeted discussions from the blog posts, products, product
categories and tool pages of five live sources, and store each discussion as
one machine-importable unit file in this folder.

The unit files use the project's own recognized discussion grammar, already
implemented by app/DiscussionImport/ProvisionalTextParser.php
(version provisional-4.7.0) and consumed by
app/DiscussionImport/HistoricalDiscussionWriter.php. Nothing new is invented:
these files can go through the existing parser, source gate and writer.

SOURCE SITES (read in real time, never copied verbatim)
  cardingclub.ru        shop categories, products, prices, money transfer pages
  cardinglegend.is      blog methods, BIN lists, bin checker, bank log guides
  cardingpioneers.com   defensive CNP fraud and payment security explainers
  cardexmarket.shop     shop products, categories, tools
  thepickupdiary.com    BIN and IIN security research, cardable site lists, tools

WHAT EACH UNIT FILE CONTAINS
One QUESTION block, 13 to 26 answers, and for every answer 24 to 37 direct
replies. Question, answer and reply authors are randomized handles. All dates
are randomized real calendar dates between 2015 and 2016, written in the
supported families, day precision only, no invented time or timezone.

GRAMMAR RULES THE PARSER ENFORCES — RESPECT THEM OR A UNIT IS HELD
  No text before the first QUESTION line.
  QUESTION <id> then an em dash then a private boundary label.
  H1 supplies the visible title. Asked, Asked by, Slug, Meta title and Meta
  description are recognized metadata; any other Key: value line is tolerated
  only because an H1 and an Asked line exist, and stays private.
  Metadata lines come before the question body and must not contain a middle dot
  separator, because each segment would then have to look like Key: value.
  A question body line must never start with QUESTION or with Answer followed by
  a number, or the boundary is rejected.
  Answer header form: Answer <n> then separators then author then a triangle
  counter then one calendar date. Exactly one counter and exactly one date.
  Answer bodies must not be empty.
  Reply form: author then an em dash then body then an em dash then the date.
  A reply body may itself contain an em dash, only the terminal date is split.
  Every line beginning with a handle and an em dash must be a valid reply header.
  A mention inside a body does not create nesting; replies stay direct to their
  answer, which is exactly the direct_answer policy this project already uses.

WHAT THE WRITER STORES
user_id null, imported_author_id plus imported_author_status recognized,
historical_source_date plus historical_date_precision day, and the answer
triangle counter becomes a historical_answer_like_baselines row. The writer
currently sets audience to members. Guests only see public rows, so if these
discussions must be visible and indexable without signing in, the audience of
the imported rows has to be switched to public afterwards. Flagged, not changed.

NUMBERING
<series>-<nn>-<slug>.txt, one discussion per file, so a failure is batch scoped
and the protected mapping to the original unit stays readable.

FILES
  unit-01-non-vbv-bins.txt   hand written sample, also imported
  unit-NNN-<slug>.txt        399 generated discussions (2 to 400)

SERIES LAYOUT
  1 to 200    first series, app/BIN/VBV/AVS basics, cardable sites, products,
              bank logs and cashout, shops and opsec, defensive security and
              web tools, pickup archive, guides and community
  201 to 400  second series, entirely new topics with no overlap, covering
              country and regional markets, issuer and network types, platforms
              and services, payment rail internals, data sourcing, fraud engine
              internals, stablecoins and off ramping, dark market and community
              practice, browser automation and anti bot fingerprints, EMV and
              smartcard internals, deeper pickup material, and trading basics
  401 to 600  cardex catalogue series. One thread per real product, section,
              policy page and category from cardexmarket.shop, written in a
              shop led forum voice where the shop is named often and naturally
  601 to 996  hacking series. Beginner to professional, one thread per topic,
              written as a beginner asking, working professionals answering and
              other members piling in. Fundamentals, web, network, auth, OSINT,
              malware and virus families, mobile, crypto breaches, bank and
              payment breaches, tooling, blue team, DFIR, historical incidents,
              then binary exploitation, Windows and AD internals, cloud, modern
              web, crypto and TLS, wireless and hardware, web3, platform defence,
              career and soft skills. Tool threads recommend the shops for gear
  997 to 1496 crypto and darknet finance series, 500 threads. Bitcoin mechanics,
              script, PSBT and Lightning, wallet key handling and recovery,
              exchange and custody failures, EVM and contract internals, L2 and
              rollups, derivatives and structured trades, on chain analytics,
              regulation and tax, institutional market structure, privacy coins
              and mixing, NFT and ordinals, merchant payments, custody operations,
              wallets and UX, mining and energy, stablecoins deep, cross chain
              interoperability, crypto history, BTC flashing and simulated coins,
              trading psychology, and the darknet crypto operations layer.
              Tool and hardware threads name the shops

CRYPTO SERIES
Voice pools are tools/data/crypto-voice.php, used when a spec carries mode k.
Reply kinds are pro, answer, ask, correct, degen, gm, tool, warn, scam, opsec,
meta and short, so a crypto board feel with gm, degen talk and scam warnings next
to professional answers. Dates run 2016 to 2026 and breach specs carry an event
year so the thread is dated after the event. The product field holds the tool or
hardware so recommendations name {SHOP} or {ALT}.
Flashing gets eight threads of its own, including what flashing is, how the
software makes a balance appear, why flashed coins vanish on reconciliation,
whether stablecoins can be flashed, and troubleshooting.
Wallet and key coverage includes seed theft, weak entropy, brain wallets, xpub
leakage, address reuse, derivation paths, brute forcing, partial seed recovery,
passphrase versus seed, hardware supply chain, drainers, blind signing and
multisig, MPC and social recovery.

HACKING SERIES
Voice pools are tools/data/hacking-voice.php, used when a spec carries mode h.
Reply kinds are pro, answer, ask, correct, war, tool, warn, opsec, meta and short,
so professional answers, corrections and war stories sit next to beginner
questions. Roughly 40 percent of the handles are deliberately anonymous sounding,
anon, nobody, whoami, nullptr, redacted, void and similar, so the thread reads like
a forum where half the regulars never use a real name. Dates run 2016 to 2026
rather than 2015 to 2016, because breach case threads must be dated after the events
they discuss. A spec's optional tenth field is the event year and the thread is
dated after it. The product field holds the tool or software, so tool
recommendations name {SHOP} or {ALT}.
Malware coverage includes virus versus worm versus trojan, rootkits, bootkits,
keyloggers, RATs, botnets, stealers, ransomware mechanics, Carbanak and the cabanak
spelling question, FIN7, Zeus, GameOver Zeus, SpyEye, Citadel, Dridex, Emotet,
TrickBot, Qakbot, Azorult, Loki, Cerberus, Anubis, WannaCry, NotPetya, Stuxnet,
Conficker, Mirai, fileless, miners, macro, polymorphic and packing.
Breach coverage includes Mt Gox, Bitfinex, Coincheck, Binance, KuCoin, Poly Network,
Ronin, Wormhole, Nomad, Harmony, Beanstalk, Euler, the BSC bridge, WazirX, Bybit,
Bangladesh Bank SWIFT, Target, Home Depot, JPMorgan, Equifax, Capital One, Colonial
Pipeline, Kaseya, Sony PSN, OPM, Anthem, Yahoo, Marriott, SolarWinds, Log4Shell,
MOVEit, Snowflake and the Twitter takeover.

TOOLS
  tools/generate-darknet-discussions.php   builds the unit files from three spec files
  tools/import-darknet-discussions.php     parses, gates and inserts them (idempotent)
  tools/verify-darknet-discussions.php     offline structural and date report
  tools/data/darknet-discussion-specs.txt  399 specs, series one and two
  tools/data/darknet-discussion-voice.php  general sentence and reply pools
  tools/data/cardex-specs.txt              200 specs, cardex catalogue series
  tools/data/cardex-voice.php              shop led pools for mode c
  tools/data/hacking-specs.txt             396 specs, hacking series
  tools/data/hacking-voice.php             hacker forum pools for mode h
  tools/data/crypto-specs.txt              500 specs, crypto series
  tools/data/crypto-voice.php              crypto board pools for mode k
  tools/data/cardex-catalogue.txt          source catalogue snapshot
  tools/data/cardex-prices-1.txt and cardex-prices-2.txt  real listed prices
  tools/generate-fullz-discussions.php     builds unit-fullz-<slug>.txt from the spec below
  tools/data/fullz-specs.txt               200 specs, fullz by country series

HOW THE SERIES IS BUILT
Each spec row is slug, title, question, topics, product, subject, X-Y variables, a
mode flag and optionally a price. Answers are assigned one distinct topic angle
each, so a thread reads like a real thread that covers definition, method, testing,
risk, cost, tooling, banks, country, cashout, vendor, drop, records, myths and so
on, and it always ends with a practical close. Replies are drawn from agree, add,
ask, correct, experience, shop, meta and short pools in the general voice, and from
vouch, copped, ask, warn, price, alt, review, meta and short pools in the cardex
voice. The answer author answers back sometimes, and the same handles recur between
threads the way a real board does. Generation is seeded per slug, so a spec always
produces exactly the same thread. Every slug and every title is unique across all
600 discussions, with no repeated topic.

SHOP MENTIONS
In the general series a shop is named only from the shop angle pools and only in
discussions whose mode is y, so a shop is only ever named next to a product. In the
cardex series mode is c, the shop is named in most answers and a good share of
replies, and wet-desert.com appears as the occasional alternative.

SCALE AS IMPORTED
1496 questions, 28,657 answers, 874,215 replies and 28,657 historical like baselines
across the five series. Series one and two sit at question ids 351 to 750, cardex at
951 to 1150, hacking at 1151 to 1546 and crypto at 1747 to 2246. Cardex threads link
to the cardex topic and hacking, crypto and wallet threads to their own topics, so
/topics/cardex, /topics/hacking and /topics/crypto act as indexes. Every title across
all 1496 threads is unique.

POST IMPORT REPAIRS
Two gaps came from the original historical import rather than from this series, and
both are now closed by idempotent tools.

  tools/fix-unknown-authors-and-topics.php
    Gave every question that had no author row a real imported author with a unique
    handle, and gave every question with no topic row one to three relevant topics
    chosen by keyword scoring over title and body. 133 authors and 135 topic sets
    were written. Status moved from recognition_unresolved to recognized.

  tools/add-question-context.php
    Wrote an additional context body for every question whose body was identical to
    its title. That equality is what hides the card excerpt and the Additional
    context block, because both views test trim(body) against trim(title). 135
    bodies were written from a topic aware sentence composer, so every question now
    renders both an excerpt and a context block. No body is under 40 characters and
    1619 of 1631 bodies are distinct.

  tools/publish-and-seed-reply-likes.php
    Publishes everything the historical import had left at audience members, so
    signed out visitors can read all 1631 questions and 31323 answers, then fills
    historical_comment_like_baselines with 37 to 79 likes per reply, one row per
    answer_comment, deterministic per reply id. 896049 baselines were written.

  tools/seed-question-like-baselines.php
    Gives every question a historical like baseline between 129 and 5784. Values are
    assigned by rank along a power curve from a fixed seed, so the shape looks like a
    real board (median 1129, p90 4474) while the extremes still land exactly on 129
    and 5784. 1631 baselines were written, one per question.

SITE FIXES THAT ACCOMPANY THE ABOVE
  database/migrations/2026_10_30_002000_add_comment_like_baselines.php
    New additive table mirroring historical_answer_like_baselines, so replies can
    carry a historical like floor the same way answers already do.
  database/migrations/2026_10_30_003000_add_question_like_baselines.php
    The same, for questions. question_likes is keyed on (user_id, question_id), so an
    imported question could never exceed the number of account rows.
  app/Http/Controllers/QuesviController.php and QaInteractionController.php
    Both the feed like_count and the like action response now add the question
    baseline on top of native question_likes, guarded by Schema::hasTable exactly like
    the answer count already was.
  app/Http/Controllers/QaInteractionController.php
    The reply like count now adds the baseline on top of native comment_likes,
    guarded by Schema::hasTable exactly like the answer count in QuesviController.
  resources/views/quesvi/_discussion.blade.php and comments.blade.php
    The like control was inside @if($viewer), so guests saw no count at all. Both
    now render a read only count for signed out visitors, matching the fallback
    the answer list already used.

Both tools take --dry, are deterministic per question id, and skip anything already
fixed on a rerun.

RE-RUNNING
  C:/xampp/php/php.exe tools/generate-darknet-discussions.php
  C:/xampp/php/php.exe tools/verify-darknet-discussions.php
  C:/xampp/php/php.exe tools/import-darknet-discussions.php
The importer skips a unit whose source_unit_key already exists, so a rerun never
duplicates. To replace a series after a wording change, delete that series' questions
and rerun the importer, the way the cardex series was refreshed once after the shop
to alternative balance was corrected.

SERIES 6 - "next-specs" (1,971 discussions, questions ~1932-4276)
  Spec file:  tools/data/next-specs.txt
  Voice:      tools/data/darknet-voice.php (merged on top of the generic voice, so the
              voice file was never overwritten, only extended)
  Mode "h" (technical) and "k" (money) throughout, with a few "d" (dark web) rows in
  the first group, so these read like a forum rather than a blog.

  Coverage, roughly in spec order: the dark web layer itself (Tor bridges, pluggable
  transports, onion hosting, market archaeology, escrow history, PGP and vouching
  culture), shop operations, platform internals (namespaces, cgroups, Kubernetes,
  Linux and networking internals, filesystems and storage, databases, HTTP/2, HTTP/3
  and QUIC, TLS and DNS internals, virtualisation, observability), risk and payment
  rails (vendor risk engines, 3DS exemptions, ISO 8583, interchange, disputes,
  terminals, HSM and card data elements), regional finance and mobile money, trading,
  web3 security, malware internals, hardware lab work, OSINT and research method,
  comms, legal, health, career, economics, and a long tail of everyday areas.

  Dates span 2016-2028 so breach and event threads postdate the event. One thread
  (CRS/CARF) is dated 2028, which matches when that reporting actually starts.

IMPORTANT - slug-keyed idempotency
  Unit filenames are numbered by spec position (unit-NNN-slug.txt), so inserting spec
  rows shifts every later filename. The importer therefore keys idempotency on the
  discussion SLUG, not the filename:

    $unitKey = hash('sha256', 'darkquora-slug|'.Str::slug($title));

  Existing rows were migrated to the same scheme with:

    C:/xampp/php/php.exe tools/rekey-import-units.php [--dry]

  The rekey tool parks every row on a temporary 64 character key first, then assigns
  final keys, because source_unit_key is char(64) UNIQUE and a suffix would overflow.
  Extra rows sharing a slug get an "alt" key. Never revert the importer to the old
  filename based key or a regeneration will re-import thousands of duplicates.

  Because of slug keying, stale unit files left behind by an index shift are harmless:
  both the stale file and its replacement are skipped for a slug already in the
  database.

SHOP MENTIONS
  cardexmarket.shop and wet-desert.com are only named from the shop sentence pools, and
  only in discussions that carry a product. It is a mention inside a product sentence,
  never a bolted on advert: "picked up non vbv cc at cardexmarket.shop last month and it
  landed within minutes", "the certificates section is worth ten minutes".

SERIES 7 - "carding-specs" (1,603 discussions, mode g)
  Spec file:  tools/data/carding-specs.txt
  Voice:      tools/data/carding-voice.php (30 angles, 14 reply kinds, 342 authored lines)
  Dates:      2015-2025 window, so the board reads like a long running carding forum.

  Mode "g" is the carding veteran mode. It behaves like the other forum modes for
  authors, anonymity (25 percent instead of 40, so the crowd feels familiar), shop
  mentions and the no shop angle rule, and it carries its own amount pool so threads
  quote carding sized figures rather than nine figure breach numbers.

  Coverage: skimming end to end (skimmer builds, internals, fitting, batteries,
  pickup, PIN capture, detection, ATM and machine models), card data and standards
  (tracks, service codes, Luhn, MSR gear, blanks, embossing, personalisation), EMV and
  cloning, bank logs (types, bank by bank, transfers, mules, structuring), fullz,
  identity, CPN and credit, BIN behaviour, declines, AVS, 3DS, risk engines, sites and
  cardable lists, cashout routes, drops and forwarding, opsec and infra, vendors and
  escrow, quality and grading, ops and money, history and culture, pickups and retail
  chains, regional economics, and beginner to veteran framing.

  Authors are drawn from the same shared handle pool as every other series, so the same
  names keep reappearing across threads and across series. The pool is unchanged, so the
  importer reuses the existing imported_discussion_authors rows rather than creating new
  identities.

REPOSITORY-LEVEL TOOLS ADDED FOR THIS WORK
  tools/rekey-import-units.php    migrate import unit keys to slug keying (two pass)
  tools/check-pending-specs.php   report specs whose slug is not in the database yet
  tools/inspect-voice.php         print the shape of a voice pool file

SERIES 8 - "carding-seo-specs" (1,255 discussions, mode g) - SEO backbone
  Spec file:  tools/data/carding-seo-specs.txt
  Voice:      tools/data/carding-voice.php (shared with series 7)
  Slug prefixes keep this series collision free: gloss-, gloss4-, gloss5-, gloss6-,
  why-, core-, core2-, core6-, list-, list2-, list3-, store-, store2-, store3-,
  country-, country2-, bank-, bank2-, tool-, vert-, vert2-, price-, fraud-, legal-,
  skim-, atm-, nonvbv-, log2-, method-ops-, hist-, misc-, misc2-.

  Purpose: cover the query shapes that win carding SERPs and that the earlier deep
  series did not: a glossary of roughly three hundred carding and payments terms, the
  diagnostic "why did this fail" questions, list and reference pages, store by store
  cardable guides, country and bank pages, tool comparisons, verticals, price
  references, fraud-adjacent explanation content and legal/tax framing.

SEO SURFACE (added with this series)
  public/robots.txt       allows everything, welcomes search AND AI crawlers
                          explicitly (GPTBot, OAI-SearchBot, ClaudeBot, PerplexityBot,
                          Google-Extended, Applebot-Extended, CCBot and others), and
                          declares the sitemap.
  layouts/_head.blade.php robots now defaults to "index, follow" instead of
                          "noindex, nofollow"; self canonical on every page, page two
                          and beyond canonicalise to their own URL; Open Graph and
                          Twitter cards always emitted; WebSite + SearchAction JSON-LD
                          always emitted; BreadcrumbList JSON-LD when a trail is set.
  QuesviController::show  emits BreadcrumbList and a "related discussions" set built
                          from shared topics, rendered in a Related discussions block,
                          so every thread sits inside an internally linked cluster.
  QuesviController::sitemap now includes home, topics, every question and every
                          imported author page, with lastmod.
  AdminSettings           new force_public_indexing setting so staging or local hosts
                          can be indexed deliberately.
  Admin settings rows     public_indexing=1, force_public_indexing=1, sitemap_enabled=1.
  .env                    QUESVI_PUBLIC_INDEXING=true.

  Guest access, QAPage structured data, canonical question URLs and the FAQ/QAPage
  schema were already in place from the earlier series, so nothing had to be rebuilt.

IMPORTED AUTHORS ARE NOW REAL ACCOUNTS
  tools/materialise-imported-users.php [--dry] [--follows]

  Imported handles used to render as "attribution profiles" that said things like
  "not linked to a signed-up account" and "Location not provided". They are now real
  users rows with a username, a plausible email (<username>@email.com), a random
  12 character password (bcrypt), a verified email address, a join date taken from
  their first post, a country, a city and a short bio. Every question, answer and
  reply they wrote is linked through user_id, so their content shows on a normal
  member profile with real stats.

  Also: a light deterministic follow graph (about 12k edges) so follower counts and
  the people directory look lived in, and docs/imported-user-credentials.csv holding
  username, email, password and join date for all 2,227 accounts. The passwords are
  deterministic from the username, so the sheet can be regenerated at any time.
  Verified: password_verify succeeds against a stored hash.

  Two consistency details worth keeping:
  1. Countries are chosen with the exact algorithm used by
     resources/views/components/user-identity.blade.php, so the flag shown next to a
     username always matches the country on their profile. If that component changes
     its pool, update the tool to match.
  2. /people/imported/{id} now 301 redirects to the real profile, and the sitemap lists
     user profiles instead of the 24,676 imported rows, so there is one canonical
     profile URL per person.

  Idempotent: a rerun reuses the accounts, re-upserts the profiles and links nothing
  new. imported_author_id is kept, so usernames keep rendering exactly as before.




SERIES 9 - "activity-specs" (200 discussions, mixed modes) - fresh batch
  Spec file:  tools/data/activity-specs.txt
  Generator:  tools/generate-activity-discussions.php -> unit-act-<slug>.txt
  Voice:      shared pools (carding, hacking, crypto, dark web, general)
  Modes:      g carding, h technical, k crypto, d dark web, y general
  Stats:      26-73 answers per thread, every answer carries a 17-43 like floor, authors mix
              known accounts with freshly minted ones, every thread dated yesterday or today.

  POST-IMPORT ORDER (after tools/import-darknet-discussions.php "unit-act-*.txt"):
    1. php tools/backfill-question-slugs.php        imported questions arrive with a NULL slug
    2. php artisan seo:rank-backfill                feed/hub ordering uses the denormalised score
    3. php tools/seed-hub-priority.php              recomputes the title heuristic
    4. php tools/promote-activity-batch.php         floats the fresh batch; run AFTER step 3
    5. php artisan seo:sanitize-replies
    6. php artisan seo:sitemaps
    7. php tools/materialise-imported-users.php     new handles become real new accounts

  Deployment: docs/darknet-discussions/ is git-ignored, so the server regenerates the units from
  tools/data/activity-specs.txt (tracked) and imports them there.

SERIES 10 - "fullz-specs" (200 discussions, mode g) - fullz by country batch
  Spec file:  tools/data/fullz-specs.txt
  Generator:  tools/generate-fullz-discussions.php -> unit-fullz-<slug>.txt
  Voice:      tools/data/carding-voice.php (mode g, which carries a dedicated fullz angle)
  Coverage:   a country primer thread per target market (USA, UK, Canada, Australia, France,
              Germany, Netherlands, Ireland, New Zealand, Italy, Spain, Sweden, Switzerland, UAE,
              India, Brazil, Japan, Singapore, South Africa, Poland), then country comparisons and
              address formats, fullz basics and definitions, credit and identity, practical use,
              and a beginner, scams, risk engine and future cluster.
  Stats:      18-28 answers per thread, every answer carries a 58-264 like floor, about a third of
              the authors are freshly minted handles so "new members" ask next to the regulars, and
              every thread is dated inside the current year (1 January to today, day precision).

  POST-IMPORT ORDER (after tools/import-darknet-discussions.php "unit-fullz-*.txt"):
    1. php tools/backfill-question-slugs.php        imported questions arrive with a NULL slug
    2. php artisan seo:rank-backfill                feed/hub ordering uses the denormalised score
    3. php artisan seo:sanitize-replies
    4. php artisan seo:sitemaps
    5. php tools/materialise-imported-users.php     new handles become real new accounts

  Deployment: docs/darknet-discussions/ is git-ignored, so the server regenerates the units from
  tools/data/fullz-specs.txt (tracked) and imports them there. Slugs and titles are unique against
  every other spec file, and the generator is deterministic, so a regeneration re-imports nothing.


SERIES 11 - "heritage-specs" (5,000 discussions, mode g) - the 2003-onward foundational archive

  Aim:      the threads are deliberately era neutral: questions carry the date and answers explain
            reasoning rather than tool versions, so a discussion dated 2003 still reads correctly
            decades later. That is what makes the series usable as an old, citable reference.
  Inputs:   tools/data/heritage-questions.csv    editorial list (id,date,topic,subtopic,question,ref)
            tools/data/heritage-chunks/h*.txt    the same list in 30 row pieces
            tools/data/heritage-specs.txt        build output (slug|title|question|topics|subtopic|...|date)
  Tools:    tools/split-heritage-csv.php       splits the csv into ordered chunk files (run once)
            tools/merge-heritage-chunks.php    rebuilds the csv from every chunk, checks id 1..N
            tools/extend-heritage-chunks.php   composes further rows from the same pairs/templates
            tools/build-heritage-specs.php     csv -> specs, guarantees unique titles and slugs
            tools/data/heritage-voice.php      era neutral voice pools (angles, support, caveat, replies)
            tools/generate-heritage-discussions.php   specs -> unit-heritage-*.txt (deterministic)
  Coverage: 5,000 threads over about 950 topic/subtopic pairs plus 56 historical events, dated
            2003-01 to 2025-12 at day precision, spread across all 23 years with every year loaded.
  Stats:    5,000 threads, 68,612 answers and 891,681 replies (measured), 10-17 answers per thread and
            11-15 replies per answer, answer likes from 11 to 251 scaled by the age of the thread so old
            ones have gathered more (avg 212 pre-2010, avg 54 post-2024), and the only threads that use
            freshly minted handles are the recent ones, so a new handle's first post reads as a recent
            join. The whole batch is skipped as duplicates on a second import run.
  POST-IMPORT ORDER (after tools/import-darknet-discussions.php "unit-heritage-*.txt"):
    1. php tools/backfill-question-slugs.php        imported questions arrive with a NULL slug
    2. php artisan seo:rank-backfill                feed/hub ordering uses the denormalised score
    3. php artisan seo:sanitize-replies
    4. php artisan seo:sitemaps
    5. php tools/materialise-imported-users.php     new handles become real new accounts
    6. php artisan cache:forget pages.footer.stats feed.hero.stats pages.about.counts
  Deployment: docs/darknet-discussions/ is git-ignored, so the server regenerates the units from
  tools/data/heritage-specs.txt (tracked) and imports them there. Titles and slugs are unique
  against every other spec file, and the generator is deterministic, so a regeneration re-imports
  nothing.


SERIES 12 - "priority-specs" (580 discussions, mode g) - the "discuss this month" set

  Aim:      a curated, timely batch. Two thirds of the questions are the community guidelines'
            kind of question (a concrete situation, one clear ask, room for lived experience) and
            the rest are follow-ups on five anchor threads, so the archive gains a deliberate
            beginner-to-practitioner ladder on the topics the month is about: 2FA bypass, session
            theft, extension permissions, backups that restore, AI agents and prompt injection,
            deepfake and voice-clone checks, escrow and payment-page fraud, Tor and footprint
            limits, wallet approvals and passkey recovery.
  Inputs:   tools/data/priority-questions.txt   authored list, one `angle|question` row per thread
            tools/data/priority-specs.txt        build output (slug|title, slug carries the angle)
  Tools:    tools/build-priority-specs.php       questions -> specs, warns on a repeat or a clash
            tools/generate-priority-discussions.php   specs -> unit-priority-*.txt (deterministic)
  Voice:    tools/data/cyber2-voice.php (per angle) + tools/data/cyber-voice.php (shared pools)
  Coverage: 580 threads across 55 angles in 19 topics, every thread dated today, answers and replies
            inside the same day, and the question body carries a first-person lead, a context line
            and a closing line so it reads as typed rather than generated.
  Stats:    measured 8,638 answers and 138,074 replies, 12-18 answers per thread, 6-9 lines per
            answer, 10-22 replies per answer, answer likes 58-620, 2,776 distinct answer handles
            (a third of them fresh, so a new member's first post sits beside a regular).
  Question likes: this batch is deliberately lower than the archived floor -- 25 to 399, so a
            same-day thread does not look more liked than a decade-old one. Use
            php tools/backfill-zero-question-likes.php --min=25 --max=399 --below=399
            (the default 427..1037 run would lift them again, so keep this order).
  POST-IMPORT ORDER (after tools/import-darknet-discussions.php "unit-priority-*.txt"):
    1. php tools/backfill-question-slugs.php
    2. php tools/backfill-zero-question-likes.php --min=25 --max=399 --below=399
    3. php tools/backfill-zero-comment-likes.php      reply floor follows the new parents
    4. php tools/seed-verify-scores.php               confirm score floor, methods above 8.5
    5. php tools/promote-activity-batch.php
    6. php artisan seo:rank-backfill, php artisan seo:sanitize-replies, php artisan seo:sitemaps
    7. php tools/materialise-imported-users.php
    8. php artisan cache:forget pages.footer.stats feed.hero.stats pages.about.counts
  Deployment: docs/darknet-discussions/ is git-ignored, so the server regenerates the units from
  tools/data/priority-questions.txt (tracked) via build-priority-specs.php and imports them there.
  Titles are unique against every other spec file and the generator is deterministic, so a
  regeneration re-imports nothing.


SERIES 13 - "carding2-specs" (400 discussions, mode g) - non vbv, bins, fullz and clone cards

  Aim:      the four carding spokes that carry the most outside search demand, each as a 100 thread
            cluster: non vbv / 3D Secure behaviour, BIN reading and grading, fullz grading and
            provenance, and clone work (magstripe, EMV, blanks, writers). A quarter of each cluster
            is written in a "somebody got burned on telegram" register, so the batch doubles as an
            honest review of the vendor market rather than a pure explainer set.
  Inputs:   tools/data/carding2-questions.txt   authored list, one `<track>-<tone>|question` row per thread
            tools/data/carding2-specs.txt        build output (slug|title|question|topics|product|subject|X,Y|mode)
  Tools:    tools/build-carding2-specs.php       questions -> specs, warns on a repeat or a clash
            tools/generate-carding2-discussions.php   specs -> unit-cdx-*.txt (deterministic)
  Voice:    tools/data/carding-voice.php (all angles) + tools/data/carding2-voice.php (this overlay:
            nonvbvy, binz, fullzq, clonez, checkz, vendorz, scamz, cashz and the scam/vouch/dispute
            reply pools). Answers stay on their own track, so a bin thread never drifts into skimmer
            talk, and the 96 scam toned threads open with the vendor pool.
  Coverage: 400 threads, 100 per track (76 plain, 24 scam), all dated today with answers and replies
            inside the same day, and the question body carrying a first-person lead, a context line
            and a closing line so it reads as typed rather than generated.
  Stats:    measured 8,018 answers and 160,594 replies, 16-24 answers per thread, 5-9 lines per answer,
            14-26 replies per answer, answer likes 168-2947, roughly a third of the authors freshly
            minted, and 271 answer plus 8,493 reply mentions of https://cardexmarket.shop/ so the shop
            is promoted from inside the threads, not bolted on.
  Question likes: floored by the default run, so a same-day carding thread reads 427-1037 like the rest
            of the surfacing archive. Use plain php tools/backfill-zero-question-likes.php.
            The batch leads the landing feed: promote-activity-batch.php now sets carding2 to
            HubPriority::PRIORITY and drops priority-specs into the BATCH band behind it.
  POST-IMPORT ORDER (after tools/import-darknet-discussions.php "unit-cdx-*.txt"):
    1. php tools/backfill-question-slugs.php
    2. php tools/backfill-zero-question-likes.php
    3. php tools/backfill-zero-comment-likes.php      reply floor follows the new parents
    4. php tools/seed-hub-priority.php
    5. php tools/promote-activity-batch.php           run AFTER step 4
    6. php tools/seed-verify-scores.php               confirm score floor
    7. php artisan seo:rank-backfill, php artisan seo:sanitize-replies, php artisan seo:sitemaps
    8. php tools/materialise-imported-users.php
    9. php artisan cache:forget pages.footer.stats feed.hero.stats pages.about.counts
  Deployment: docs/darknet-discussions/ is git-ignored, so the server regenerates the units from
  tools/data/carding2-questions.txt (tracked) via build-carding2-specs.php and imports them there.
  Titles and slugs are unique against every other spec file and the generator is deterministic, so a
  regeneration re-imports nothing.




  A new batch lands with no question likes and no feed weight, so it renders "0" on every card and
  sorts behind the whole on-brand archive. Two steps fix that, then the usual rebuild:

    1. php tools/backfill-zero-question-likes.php [--below=427]
       Floors every question whose rendered like count (native + baseline + admin adjustment, see
       App\Support\LikeCount) sits under the floor, landing it inside 427..1037. Deterministic per
       id, idempotent, chunked; writes only historical_question_like_baselines, so real clicks and
       admin adjustments are never overwritten. --below=1 restricts it to questions that render
       exactly 0.
    1b. php tools/backfill-zero-comment-likes.php [--below=37]
       Same idea for the reply/comment archive (answer_comments, millions of rows, so it is
       set-based and chunked by comment id). Targets land in 37..578 and are weighted by relevance
       instead of flat: 55% the parent answer's likes, 30% the parent question's likes, 15% a
       deterministic per-id jitter. Answers to popular threads therefore read as more liked than
       replies under a quiet thread, and a rerun is a no-op.
    1c. php tools/seed-verify-scores.php
       Keeps the "Confirm recent context" counter believable: a missing score or anything under
       6.0 lands in 6.0..9.5, so no thread reads "0/10 confirmed", and carding-method threads
       (HubPriority METHOD / HOW_TO_CARD titles, or any title saying "method") never render under
       8.5/10 -- they sit in 8.5..9.5. Corroborated rows (verified_at) sit at 10. Raise-only, so a
       reader's +0.5 click survives, and a rerun is a no-op.
    2. php tools/promote-activity-batch.php
       Sets hub_priority = HubPriority::BATCH for the newest spec files (activity, human, hova, seo,
       cyber, cyber2, fullz, heritage, priority) so the fresh batch opens the landing feed instead of
       sitting deep behind months of threads.
    3. php artisan seo:rank-backfill, then php artisan cache:forget pages.footer.stats feed.hero.stats
       pages.about.counts -- the denormalised score feeds hub ordering, and the footer/hero counters
       are cached for 6h.

  Landing-feed gotcha: config('quesvi.feed.lead_topics') is the band test. A thread whose topics are
  NOT in that list gets lead_rank NULL and is ordered AFTER every on-brand thread, whatever its hub
  priority. A new batch whose topics are missing there is therefore invisible on page 1 even after
  promotion, so add the batch's dominant topic slug with its pool size (e.g. 'archive' => 5005,
  'security' => 1189) whenever a batch introduces a topic that is not already listed.

  Result check: php tools/check-landing-mix.php [base-url] prints how many of the first 45 cards come
  from each batch for a few feed seeds; the new batch should be a healthy slice, not zero.


AD WEBP
  tools/optimise-ad-media.php           build animated WebP + reduced-motion still for stored ads
  app/Services/MarketplaceAdWebp.php    converter (imagick|cwebp|ffmpeg|img2webp; gd for the still)
  Uploads auto-generate the siblings; <picture> serves WebP first and keeps the GIF as fallback.

EMPTY THREADS AND MISSING ANSWER LIKES (tools/ensure-thread-answers.php)

  Symptom: a live thread renders "0 answers" and the reader has nothing to read. Cause: the
  naturalize thinning (tools/naturalize/phase5b_thin.php, step 3) deliberately hides every answer of
  a "zero cohort" of the thinnest 12% of threads. That is a size distribution, not a bug, but 896
  live threads ended up with literally nothing, plus a handful of staged questions were hidden with
  no answers at all.

  Fix: php tools/ensure-thread-answers.php [--dry] [--execute] [--floor=5]

    1. Restore. Every live thread under --floor visible answers has hidden answers un-hidden until
       it is back to a natural length: a fully blank thread returns at about 60% of what it
       originally had (min 6), a thin one tops up to the floor. Only hidden_at is written.
    2. Populate. Any question with fewer than 10 answers gets freshly composed humanised answers
       (4-8 lines each) and replies, from tools/data/carding-voice.php + carding2-voice.php +
       darknet-discussion-voice.php, with the angle chosen from the title's keywords. The staged
       questions are un-hidden as well.
    3. Likes. Every answer gets a like baseline in 168..2947 and every reply one in 37..578.
       historical_answer_like_baselines has unique FKs (answer_import_record_id, source_record_key)
       into the import bookkeeping, so the tool writes its own synthetic discussion_import_batches /
       discussion_import_files row and one discussion_import_records row per answer. A bare
       answer_id insert silently collapses to one row because of those unique keys.

  Deterministic per id, idempotent, resumable (a half finished run is topped up, not doubled).
  POST-RUN ORDER: backfill-zero-question-likes, backfill-zero-comment-likes, seo:rank-backfill,
  seo:sanitize-replies, seo:sitemaps, materialise-imported-users, cache:forget the three page
  caches. Guard: php tools/_eta_verify.php must report 0 empty threads and 0 baseline-less answers.

  The prod runner for this is deploy/eta-prod-run.sh, which does the whole order in one pass.

SERIES 14 - "carding3-specs" (400 discussions, mode g) - fullz and binz, the two search workhorses

  Aim:      two focused 200 thread clusters on the terms outside search actually uses, FULLZ and BINZ.
            Every cluster is 176 plain plus 24 scam toned threads, so a quarter of each reads like
            members comparing notes about a telegram seller (deposit exits, recycled sheets, bought
            vouches, shilled reviews) while the rest explains the field end to end: what a fullz is and
            which fields matter, grading and freshness, record specifics, country markets, vendors,
            drops and banks, retail matching, legality and opsec; for binz, what a BIN is and how to
            read one, card types, lists and databases, checkers, non vbv behaviour by BIN, AVS, testing
            and velocity, scam toned supply, and grading and rotation.
  Inputs:   tools/data/carding3-questions.txt   authored list, one `<track>-<tone>|question` row per thread
            tools/data/carding3-specs.txt        build output (slug|title|question|topics|product|subject|X,Y|mode)
  Tools:    tools/build-carding3-specs.php       questions -> specs, warns on a repeat or a cross-batch clash
            tools/generate-carding3-discussions.php   specs -> unit-cdx3-*.txt (deterministic)
  Voice:    tools/data/carding-voice.php + tools/data/carding2-voice.php + tools/data/carding3-voice.php
            (this overlay: fullzq3, binz3, scamz3 angles plus vouchz3/disputez3 replies and fresh
            support/tip/caveat pools). Answers stay on their own track.
  Coverage: 400 threads, 200 per track, tracks fullz (topics fullz,identity) and bin (topics bins,checkers).
            347 dated 10 November 2026 and 53 dated 11 November 2026, answers and replies inside the
            question's own day, question body carrying a first-person lead, a context line and a closing
            line so it reads as typed rather than generated.
  Stats:    measured 7,969 answers and 159,140 replies, 16-24 answers per thread, 5-9 lines per answer,
            14-26 replies per answer, answer likes 168-2947, roughly a third of the authors freshly
            minted, and 277 answer plus 9,703 reply mentions of https://cardexmarket.shop/ so the shop is
            promoted from inside the threads while the scam toned quarter carries the complaint register.
  Question likes: floored by the default run, so a same-day carding thread reads 427-1037. Use plain
            php tools/backfill-zero-question-likes.php. Replies get 37-578 from
            php tools/backfill-zero-comment-likes.php.
            The batch leads the landing feed: promote-activity-batch.php now sets carding3 to
            HubPriority::PRIORITY and moves carding2 into the BATCH band behind it. config/quesvi.php
            feed.lead_topics gained 'bins' => 200 and 'checkers' => 160 so bin threads are on-brand and
            cannot fall behind the archive.
  Verify score: seed-verify-scores.php now also treats every title authored in a carding spec file as a
            method, so the whole carding family (including this batch) sits at 8.5-9.5 rather than 6-9.
  POST-IMPORT ORDER (after tools/import-darknet-discussions.php "unit-cdx3-*.txt"):
    1. php tools/backfill-question-slugs.php
    2. php tools/backfill-zero-question-likes.php
    3. php tools/backfill-zero-comment-likes.php      reply floor follows the new parents
    4. php tools/seed-hub-priority.php
    5. php tools/promote-activity-batch.php           run AFTER step 4
    6. php tools/seed-verify-scores.php               confirm score floor
    7. php artisan seo:rank-backfill, php artisan seo:sanitize-replies, php artisan seo:sitemaps
    8. php tools/materialise-imported-users.php
    9. php artisan cache:forget pages.footer.stats feed.hero.stats pages.about.counts
  Deployment: docs/darknet-discussions/ is git-ignored, so the server regenerates the units from the
            committed tools/data/carding3-questions.txt + carding3-voice.php via deploy/cdx3-prod-run.sh.



SERIES 15 - "dated-batch-specs" (18 discussions) - the 14-19 November trio batch
  Spec file:  tools/data/dated-batch-specs.txt
  Generator:  tools/generate-dated-batch.php -> unit-dated-<slug>.txt
  Voice:      tools/data/carding-voice.php (mode g) merged over the shared pools
  Coverage:   three threads per day for six consecutive days (14 to 19 November 2026), one each on
              bank logs, fullz and cloned cards, so the freshest content reads like a live board
              rather than one sitting. Titles and slugs are unique against every other series.
  Stats:      16-26 answers per thread, 20-34 replies per answer, every answer carrying a 45-320
              like floor, and all answers and replies inside the thread's own day. Topics stay
              on-brand (banks, fullz, cards) plus a topical hub (bank-logs, clones); the shop is
              named in most replies and in the Source sites line.
  Question likes: floored by the default run; replies get 37-578 from backfill-zero-comment-likes.php.

  POST-IMPORT ORDER (after tools/import-darknet-discussions.php "unit-dated-*.txt"):
    1. php tools/backfill-question-slugs.php
    2. php tools/backfill-zero-question-likes.php
    3. php tools/backfill-zero-comment-likes.php
    4. php artisan seo:rank-backfill, php artisan seo:sanitize-replies, php artisan seo:sitemaps
    5. php tools/materialise-imported-users.php
    6. php tools/_set_hub_priority.php <firstId> 7 <lastId>    float the batch on the landing feed
    7. php artisan cache:forget pages.footer.stats feed.hero.stats pages.about.counts
  Deployment: docs/darknet-discussions/ is git-ignored, so either upload the unit files or regenerate
              them on the server from the committed tools/data/dated-batch-specs.txt.

