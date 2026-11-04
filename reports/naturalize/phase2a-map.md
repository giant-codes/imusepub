# Phase 2a — author model, merge map, handle pass (read-only)

Generated: 2026-11-04 18:17:18

## A. Author data model

### `imported_discussion_authors` schema
- `id` int(11) NOT NULL (PRI)
- `source_scope_hash` char(64) NOT NULL (MUL)
- `source_author_key` char(64) NOT NULL 
- `display_name` varchar(255) NOT NULL 
- `created_at` timestamp NOT NULL 
- indexes: PRIMARY(id, unique); import_author_source_unique(source_scope_hash, unique); import_author_source_unique(source_author_key, unique)
- rows: 24,694  (source_scope_hash buckets: 53)

### FK / columns referencing it
- `answers`.`imported_author_id` -> `imported_discussion_authors` (fk_answers_imported_author)
- `answer_comments`.`imported_author_id` -> `imported_discussion_authors` (fk_answer_comments_imported_author)
- `discussion_import_records`.`imported_author_id` -> `imported_discussion_authors` (discussion_import_records_imported_author_id_foreign)
- `questions`.`imported_author_id` -> `imported_discussion_authors` (fk_questions_imported_author)
- actual columns named `imported_author_id`: answers, answer_comments, discussion_import_records, questions

### Per-table identity coverage

| table | user_id set | imported_author_id set | both | neither |
|---|---|---|---|---|
| questions | 6,542 | 7,503 | 6,539 | 0 |
| answers | 126,020 | 144,480 | 126,015 | 0 |
| answer_comments | 3,783,692 | 4,346,757 | 3,783,657 | 23 |

| like / interaction table | rows | imported_author_id? |
|---|---|---|
| `question_likes` | 198 | no (user_id only) |
| `answer_likes` | 154 | no (user_id only) |
| `comment_likes` | 1 | no (user_id only) |
| `question_verifications` | 10,496 | no (user_id only) |
| `question_followers` | 8 | no (user_id only) |
| `question_shares` | 142 | no (user_id only) |

### How the renderer chooses an author today (post-1a)

- `QuesviController::questions()` selects `username` as `COALESCE('@'.display_name, u.username, '@unknown')`, so the handle printed is the archive handle first and the account handle only as a fallback.
- The card then branches on `!empty($question->user_id)` -> `user_url($username, $user_id)`, `@elseif($question->imported_author_id)` -> `user_url($username)`. After 1a **both branches produce the same `/user/{username}` URL**, so the branch is now cosmetic.
- Result: an author with only `imported_author_id` renders identically to one with `user_id`. That is why the map below can key on `username` alone.

### Handles with no account row (the 18)

| author_id | handle | questions | answers | comments |
|---|---|---|---|---|
| 53870 | `vexmaster` | 3 | 40 | 920 |
| 53872 | `nocturneproxy` | 0 | 40 | 1020 |
| 53878 | `staticky` | 2 | 41 | 948 |
| 53933 | `emberwolf` | 4 | 35 | 925 |
| 53957 | `onyxplug` | 1 | 29 | 811 |
| 53960 | `sparrowbin` | 1 | 32 | 889 |
| 53961 | `sonicbinner` | 2 | 40 | 962 |
| 53967 | `fluxcourier` | 0 | 35 | 924 |
| 53970 | `riftdealer` | 3 | 31 | 894 |
| 53978 | `vaultbear` | 0 | 34 | 947 |
| 53980 | `rivetowl` | 4 | 35 | 969 |
| 53995 | `quartzhawk` | 1 | 33 | 879 |
| 54005 | `lucidtrader` | 1 | 34 | 958 |
| 54070 | `cobaltjr` | 0 | 39 | 902 |
| 54103 | `mintpilot` | 3 | 35 | 957 |
| 54137 | `nulltoken` | 4 | 41 | 965 |
| 54149 | `frostline` | 1 | 42 | 988 |
| 54302 | `heliosdrop` | 0 | 38 | 886 |
- total: 18 handles, all short-tail

### users.username constraint
- unique index present: username
- collation: utf8_general_ci
- duplicate usernames today: 0
- rename risk: the unique index is on `username` and the collation is case-insensitive, so a rename must be checked case-insensitively too.

## B. Merge map proposal

- per-author tally loaded from cache (2047 users authored answers)
- users ranked: 2,237  survivors: 350 (25 editors + 100 regulars + 225 light)  retirees to fold in: 1,887
- editors carry 24430 answers before merging

### Resulting distribution across the 350 (answers per account)
- min=68 p50=72 p90=929 p99=3048 max=3058  p90/p50=12.9
- editors: 3058, 3026, 3015, 3002, 3041, 3038, 3014, 3003, 3002, 3035, 3032, 3023, 3051, 3048, 3043, 3011, 3011, 3048, 3037, 3029, 3000, 3055, 3023, 3018, 3054
- total answers held by the 350: 143,831 of 143,831

## C. Handle pass (surviving 350)

- survivors flagged: 113 of 350 (long numeric tail 79, contains underscore 22, contains a digit 95)

| user_id | current | proposed | note |
|---|---|---|---|
| 2127 | `anon_7f3a` | `anon7f3a` | strip digits + underscore |
| 2140 | `sudo_me` | `sudome` | strip digits + underscore |
| 2139 | `handle_99` | `handle` | strip digits + underscore |
| 2143 | `null_user` | `nulluser` | strip digits + underscore |
| 2118 | `anon_ke` | `anonke` | strip digits + underscore |
| 2136 | `grey_h4t` | `greyh4t` | strip digits + underscore |
| 2115 | `ghost404` | `ghost` | strip digits |
| 2124 | `unknown_user` | `unknownuser` | strip digits + underscore |
| 2149 | `seen_nothing` | `seennothing` | strip digits + underscore |
| 2142 | `n0body` | `n0body` | unchanged (already clean) |
| 2126 | `xx_anon_xx` | `xxanonxx` | strip digits + underscore |
| 2130 | `x_anon_x` | `xanonx` | strip digits + underscore |
| 2125 | `anon1337` | `anon2` | strip digits + de-collide |
| 2117 | `just_lurking` | `justlurking` | strip digits + underscore |
| 2122 | `0xdead` | `0xdead` | unchanged (already clean) |
| 2135 | `a_n_o_n` | `anon3` | strip digits + underscore + de-collide + de-collide |
| 2128 | `quiet_one` | `quietone` | strip digits + underscore |
| 2132 | `user_null` | `usernull` | strip digits + underscore |
| 2146 | `anon_z` | `anonz` | strip digits + underscore |
| 2141 | `no_one` | `noone` | strip digits + underscore |
| 2138 | `idk_who` | `idkwho` | strip digits + underscore |
| 2113 | `anon_004` | `anon4` | strip digits + underscore + de-collide + de-collide + de-collide |
| 376 | `eider_duck` | `eiderduck` | strip digits + underscore |
| 687 | `cryptocourier200` | `cryptocourier` | strip digits |
| 1294 | `coldrider844` | `coldrider` | strip digits |
| 447 | `quantumporter65` | `quantumporter` | strip digits |
| 1354 | `opticmaster473` | `opticmaster` | strip digits |
| 862 | `blackbox9` | `blackbox` | strip digits |
| 767 | `hardshark835` | `hardshark` | strip digits |
| 1169 | `sockhawk712` | `sockhawk` | strip digits |
| 690 | `staticbanker287` | `staticbanker` | strip digits |
| 847 | `deltaline255` | `deltaline` | strip digits |
| 1678 | `proxybear388` | `proxybear` | strip digits |
| 2004 | `blindrider242` | `blindrider` | strip digits |
| 1330 | `shellkeeper902` | `shellkeeper` | strip digits |
| 1778 | `vectorboss322` | `vectorboss` | strip digits |
| 723 | `noobslayer17` | `noobslayer` | strip digits |
| 954 | `ghostx279` | `ghostx` | strip digits |
| 479 | `northraven607` | `northraven` | strip digits |
| 1233 | `freshpro103` | `freshpro` | strip digits |
| 1383 | `opticdev637` | `opticdev` | strip digits |
| 1638 | `cleandev19` | `cleandev` | strip digits |
| 2082 | `rootboss477` | `rootboss` | strip digits |
| 1461 | `glitchops828` | `glitchops` | strip digits |
| 843 | `lunarwolf71` | `lunarwolf` | strip digits |
| 791 | `northcode453` | `northcode` | strip digits |
| 1891 | `fastline658` | `fastline` | strip digits |
| 485 | `lunarfox416` | `lunarfox` | strip digits |
| 551 | `busybull379` | `busybull` | strip digits |
| 734 | `quietline417` | `quietline2` | strip digits + de-collide |
| 1896 | `vectorking213` | `vectorking` | strip digits |
| 1695 | `cipherman453` | `cipherman` | strip digits |
| 1925 | `coppershark100` | `coppershark` | strip digits |
| 755 | `driftbyte980` | `driftbyte` | strip digits |
| 746 | `dropbanker828` | `dropbanker` | strip digits |
| 1978 | `nodedev546` | `nodedev` | strip digits |
| 1939 | `shellowl299` | `shellowl` | strip digits |
| 879 | `lunarkid803` | `lunarkid` | strip digits |
| 486 | `kernelrider610` | `kernelrider` | strip digits |
| 2001 | `sockwolf314` | `sockwolf` | strip digits |
| 1368 | `packetmaster986` | `packetmaster` | strip digits |
| 1322 | `cleanbroker45` | `cleanbroker` | strip digits |
| 1947 | `bufferagent89` | `bufferagent` | strip digits |
| 715 | `rustbull932` | `rustbull` | strip digits |
| 1979 | `southdev388` | `southdev` | strip digits |
| 1384 | `luckyporter998` | `luckyporter` | strip digits |
| 1345 | `madtrader697` | `madtrader` | strip digits |
| 2071 | `amberrider111` | `amberrider` | strip digits |
| 1959 | `fuzzybroker663` | `fuzzybroker` | strip digits |
| 1076 | `neoninja612` | `neoninja` | strip digits |
| 1392 | `busyking337` | `busyking` | strip digits |
| 1746 | `luckykid107` | `luckykid` | strip digits |
| 464 | `solarwalker225` | `solarwalker` | strip digits |
| 1440 | `idlewolf480` | `idlewolf` | strip digits |
| 558 | `hashwolf876` | `hashwolf` | strip digits |
| 1884 | `atr_changer` | `atrchanger` | strip digits + underscore |
| 569 | `onyxshark1` | `onyxshark` | strip digits |
| 460 | `primeowl409` | `primeowl` | strip digits |
| 1633 | `urbanx221` | `urbanx` | strip digits |
| 1312 | `glitchbull660` | `glitchbull` | strip digits |
| 1194 | `coldraven552` | `coldraven` | strip digits |
| 1034 | `daemonhunter273` | `daemonhunter` | strip digits |
| 807 | `southwolf949` | `southwolf` | strip digits |
| 444 | `northboss268` | `northboss` | strip digits |
| 721 | `wisewolf956` | `wisewolf` | strip digits |
| 1275 | `rustbyte96` | `rustbyte` | strip digits |
| 591 | `revolut_uk` | `revolutuk` | strip digits + underscore |
| 1309 | `binbanker170` | `binbanker` | strip digits |
| 1849 | `vectorcode350` | `vectorcode` | strip digits |
| 1184 | `stackcode9` | `stackcode` | strip digits |
| 605 | `kernelcourier814` | `kernelcourier` | strip digits |
| 668 | `busypilot767` | `busypilot` | strip digits |
| 1511 | `kernelbanker448` | `kernelbanker` | strip digits |
| 1149 | `maddealer335` | `maddealer` | strip digits |
| 1362 | `threadtrader962` | `threadtrader` | strip digits |
| 456 | `staticline706` | `staticline` | strip digits |
| 650 | `cipherporter366` | `cipherporter` | strip digits |
| 1873 | `daemoncode865` | `daemoncode` | strip digits |
| 616 | `freshbanker948` | `freshbanker` | strip digits |
| 478 | `vinylbear500` | `vinylbear` | strip digits |
| 1839 | `freshbyte209` | `freshbyte` | strip digits |
| 2050 | `luckypro799` | `luckypro` | strip digits |
| 1924 | `freshbroker992` | `freshbroker` | strip digits |
| 948 | `wisebanker581` | `wisebanker` | strip digits |
| 1664 | `onyxpilot161` | `onyxpilot` | strip digits |
| 2083 | `orbitowl747` | `orbitowl` | strip digits |
| 920 | `shadowcode12` | `shadowcode` | strip digits |
| 2074 | `solarowl872` | `solarowl` | strip digits |
| 777 | `nightbroker614` | `nightbroker` | strip digits |
| 373 | `plover_grey` | `plovergrey` | strip digits + underscore |
| 1755 | `cobaltmaster661` | `cobaltmaster` | strip digits |
| 956 | `quantumbanker658` | `quantumbanker` | strip digits |
| 983 | `echobyte982` | `echobyte` | strip digits |
- every proposal is checked against all 2,237 existing handles before assignment

## D. Collision risks once the map is applied

- conversations whose participants all fold into one account: 1
- messages inside them (sender will equal recipient): 3
- `question_likes`: already self-votes today=0
- `answer_likes`: already self-votes today=0
- `comment_likes`: already self-votes today=0
- like rows between two accounts that become the same account: 3 of 352 checked
- answers where author==asker today=2; after the map=1,533

## E. Carried into 2b
- Drop the `historical` footer stat added in 1a; keep the renamed `historical` array key.
