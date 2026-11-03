# `method` hub — subforum clustering proposal

**Status: proposal only.** No topics created, no threads moved.

Source: every visible thread filed under the `method` topic — **2,249 titles**, exported to
`method-titles.csv` (`id, title, reply_count, created_at`; `reply_count` = visible answers).

Method: titles lowercased, punctuation stripped, stopwords removed, then unigram and bigram
frequency. Clustering is **first-match-wins over ordered keyword rules**, so a title lands in
exactly one bucket. Co-assigned topics (the other topics those threads already carry) are
reported as a second, independent signal.

---

## 1. Top 60 single terms

```
  1. 223 carding      16.  32 help        31.  22 store      46.  20 behave
  2. 104 work         17.  31 run         32.  22 new        47.  20 vendor
  3.  89 change       18.  31 pickup      33.  22 local      48.  20 limits
  4.  56 worth        19.  29 before      34.  21 risk       49.  20 dispute
  5.  52 differ       20.  27 properly    35.  21 build      50.  19 test
  6.  48 matter       21.  26 card        36.  21 long       51.  19 like
  7.  46 without      22.  26 order       37.  21 log        52.  18 read
  8.  43 data         23.  26 plan        38.  21 accounts   53.  18 review
  9.  42 keep         24.  25 useful      39.  21 shop       54.  18 happens
 10.  40 behaviour    25.  24 track       40.  20 between    55.  18 need
 11.  36 handle       26.  23 time        41.  20 good       56.  18 affect
 12.  34 first        27.  23 across      42.  20 look       57.  18 rails
 13.  33 where        28.  23 sheet       43.  20 makes      58.  18 banking
 14.  33 account      29.  22 method      44.  20 set        59.  17 delivery
 15.  33 vertical     30.  22 belongs     45.  20 check      60.  17 address
```

## 2. Top 60 bigrams

```
  1.  16 look like          16.   3 method where      31.   3 rate limits
  2.   9 sheet track        17.   3 carding method    32.   3 long term
  3.   8 non vbv            18.   3 chain custody     33.   3 return windows
  4.   7 carding grocery    19.   3 without drowning  34.   3 channels worth
  5.   6 change behaviour   20.   3 monthly audit     35.   3 phone number
  6.   6 rails behaviour    21.   3 audit cover       36.   3 courier claims
  7.   6 mobile money       22.   3 recover after     37.   3 site list
  8.   5 post mortem        23.   3 age matter        38.   3 differ between
  9.   5 account age        24.   3 email domains     39.   3 change pickup
 10.   5 claims work        25.   3 small shop        40.   3 differ region
 11.   5 matter more        26.   3 worth building    41.   3 apps differ
 12.   5 gift card          27.   3 change risk       42.   3 between runs
 13.   5 onboard new        28.   3 source funds      43.   3 store pickup
 14.   5 local rails        29.   3 change results    44.   3 returns work
 15.   4 method work        30.   3 windows affect    45.   3 change plan
```

**Read this honestly:** the top terms are *verbs*, not nouns (`work`, `change`, `differ`,
`matter`). Titles were generated from templates, so single-word frequency is diluted and the
highest bigram appears only 16 times across 2,249 titles. Term frequency alone is a weak
clustering signal here — the vocabulary has to be read for its nouns.

## 3. Supporting signal — co-assigned topics

These threads already carry other topics. Top 20 by thread count:

```
118 ops        46 sites    34 standards
117 stores     44 shops    33 sheets
 82 verticals  44 skimming 33 diary
 78 countries  42 career
 57 legal      42 pickup
 51 crypto     42 sourcing
 49 core       41 money
47 comms       38 drops
```

The distribution is flat — 118 of 2,249 for the most common. `method` overlaps everything,
which is the core problem with it as a single hub.

---

## 4. Proposed subforums — 12, with sizes

| # | Proposed name | Titles | Notes |
|---|---|---|---|
| 1 | Records, audits & routines | **178** | Largest bucket. Cross-cutting: sheets, logs, post-mortems, daily/weekly rhythm |
| 2 | Checkouts & merchants | **173** | Merchant and brand behaviour, verticals, checkout flow |
| 3 | Shops & sourcing | **146** | Vendor choice, quality, reputation, pricing, batch scale |
| 4 | Bank logs & accounts | **115** | Logs, statements, KYC, account age, onboarding |
| 5 | Cashout, drops & resale | **112** | Pickup, couriers, addresses, resale, returns |
| 6 | Disputes, refunds & risk | **93** | Chargebacks, claims, legal, tax, scams, abuse |
| 7 | Cards & BINs | **80** | BIN ranges, VBV/non-VBV, AVS, credit/debit |
| 8 | Engineering & security practice | **78** | Pentest, ATT&CK, threat modelling, plus API/software design |
| 9 | Hardware & skimming | **67** | Skimmers, EMV, terminals, readers, contactless |
| 10 | Money movement & rails | **66** | Rails, wallets, crypto, fees, transfers |
| 11 | People, comms & career | **50** | Comms, email, phone, mentorship, community |
| 12 | Regions & geography | **35** | Country and region-specific behaviour |

**Assigned: 1,193 of 2,249 (53%).**
**Would not fit any: 1,056 (47%).**

## 5. The largest cluster with no natural home

**The unassigned remainder — 1,056 titles (47%) — is larger than any proposed subforum.**
These are practice titles whose only distinctive word is a generic verb: *"How do you keep
records without drowning?"*, *"How do you test properly?"*. They belong to a process, not a
subject, and no name in the list above would honestly claim them.

Within the *assigned* set the same problem appears from the other side: **Records, audits &
routines (178)** is the biggest single bucket and is also not a subject — it is a *practice*
that cuts across cards, logs and shops. Same for **Engineering & security practice (78)**,
which is really two populations (security ops and software design) merged only to stay inside
the 12-name limit.

So the honest conclusion: **`method` is a practices hub, not a topic hub.** Splitting it by
subject alone leaves ~half behind. Two candidate shapes:

1. **Subject split only** — the 12 above, and accept ~47% staying in a renamed `method`.
2. **Two-axis split** — keep `method` as the practice axis (what to do) and spin the subject
   buckets out as subforums (what it is about). Titles could legitimately appear in both,
   which is how the co-topic data already behaves.

## 6. Caveats

- Keyword rules are hand-tuned. Cluster sizes are estimates, not commitments; rerunning
  `php tools/cluster-method-titles.php` reproduces them exactly.
- The 47% is a property of the *titles*, which are template-generated. A body-text or
  embedding pass would likely classify more, at more cost.
- No thread carries more than one proposed cluster here (first-match-wins). Under option 2,
  multi-assignment would raise the assigned share.
- Raw material kept: `_method-terms.txt`, `_method-clusters.txt`, `_method-unassigned.txt`.
