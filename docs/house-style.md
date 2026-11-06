# Dark Quora house style

Derived from the archive itself, not invented. Everything below describes what the corpus
already does, tightened into rules so new answers stay congruent with the 120k that came
before them.

Sample used: visible answers and their comments across the imported series (carding specs,
SEO backbone, hacking, crypto, platform internals) plus the newest 2026 batches.

## The register

Answers are **short, flat and concrete**. They are not essays and they are not chat.

- Opening line **is the answer**, not a preamble. No "Great question", no "In this article",
  no restating the title.
- Second person, present tense, imperative advice: *"Sample properly or you will grade a batch
  off the first two you opened."*
- One idea per line, blank line between them. A typical answer is two to four of these.
  400 characters is already a long answer. A one-word answer is correct when that is the
  whole answer — the corpus is deliberately bimodal, so do not pad it.
- Name the failure mode, not the category: *"A list from March is a starting point only"*
  beats *"bins change frequently"*.
- Occasional section breaks only where the corpus already uses them: `Practical tip, …`,
  `Simple rule, …`, `The honest definition of … is boring. It is …`.
- Lowercase is normal inside a sentence. Do not shout. Only capitalise proper nouns and
  product names, and use the vendor's own casing (PayPal, UberEats, OpenOcean, ChangeNow).
- No hedging stack. Pick one: either it works or you say what it depends on.
- No "It depends" as a standalone line.

Comments (the replies under an answer) are **one to three sentences**, and they are
reactions: agreement, a narrow correction, a named exception, an aside. *"Agreed."* is a
complete comment. They never re-explain the parent.

## Titles

- A real question, in sentence case, ending in `?` — `How do you …`, `What is …`, `Why does …`.
- Keep the searchable noun phrase intact. `How do you choose the right proxy for carding`
  keeps *proxy* + *carding*; do not drop either.
- **No** suffix furniture: nothing ending `Explained Without Any Jargon`, `Complete Guide`,
  `Everything You Need to Know`, `Ultimate`. Not `Top 5`.
- Year in the title **only when the answer genuinely moves with the year** (a bins list, a
  fee schedule). A definition never needs the year.
- 45–75 characters is the working range. Never over 90.
- One per normalised form: case, whitespace and punctuation are normalised before uniqueness
  is checked, so two titles that differ only in punctuation are a bug.

## Glossing a term

Gloss on **first use in a thread, only when the term carries the answer**, inline, in the same
sentence. Do not open a parenthesis to define something the answer never uses again.

- Yes: "AVS checks the numeric part of the address, not the street name, which is why a
  correct postcode still passes."
- No: "AVS (Address Verification System), which is a system that…".

A term already glossed in the question does not need glossing again in the first answer.

## Where dated claims go

- **Not in the first line.** The first line stays durable.
- Mid or late in the answer, with the reason attached, so the reader can re-derive it:
  *"Ranges move every quarter, so the July list is a starting point only."*
- One date per claim. Do not stack three months of history onto one line.
- Prefer "as of March" over a bare "in March" when the claim may have moved.
- Claimed dates are only as good as their source — if unsure, "used to" and "last time I
  checked" are honest and both already appear in the corpus.

## Never in the first 150 words

1. `In this article` / `Let's dive in` / `Without further ado`.
2. A restatement of the title as the first sentence.
3. History lessons (how carding began, what a card is in general terms).
4. Disclaimers and hedging preambles.
5. A list of what the answer will cover.
6. `It depends` with no direction.
7. Emoji, exclamation marks beyond one, bullet-point markdown in a two-line answer.

## Labelling AI-drafted posts

- Set `authored_by_ai = true` on the row. That is the only structural requirement.
- In JSON-LD, that flag emits
  `digitalSourceType: https://schema.org/TrainedAlgorithmicMediaDigitalSource` on the node.
- In prose, **do not write "As an AI"**. The corpus reads as one desk; the label is metadata,
  not a disclaimer. Exception: a post that is explicitly about a model (a ChatGPT/Claude
  method thread) may name the model as a tool, which is normal vocabulary.
- Human-written follow-ups to an AI-drafted thread are **not** labelled — the flag is
  per-row, so a hand-written answer under an AI question stays `false`.

## The first ten threads to hand-write

Chosen for search traffic first (head terms a newcomer actually types) and representativeness
second (each one exercises a different part of the style above, and three are currently
`noindex,follow` because they are thin — hand-writing them promotes them into the sitemap).

| # | URL | Why this one |
|---|---|---|
| 1 | https://darkquora.com/what-is-carding | The head term. Thin and generic. Sets the tone for everything else. |
| 2 | https://darkquora.com/what-is-a-bank-log-and-what-is-actually-in-one | The core artefact. Highest-intent definition on the site. |
| 3 | https://darkquora.com/what-is-a-bin-number-on-a-card | **Currently thin/noindexed.** Very high search volume, very short answer today. |
| 4 | https://darkquora.com/non-vbv-vs-vbv-cards-whats-the-actual-difference | **Currently thin/noindexed.** The single most-asked scene question. |
| 5 | https://darkquora.com/what-is-3d-secure-and-why-does-it-block-carding | The blocker concept. Tests "gloss on first use, don't pad". |
| 6 | https://darkquora.com/what-is-avs-and-why-does-it-kill-orders-even-when-the-card-is-fine | Second blocker. Tests naming the failure mode over the category. |
| 7 | https://darkquora.com/how-do-you-choose-the-right-proxy-for-carding | Setup. Tests imperative register and "no hedging stack". |
| 8 | https://darkquora.com/what-do-antidetect-browsers-actually-change-under-the-hood | Setup, technical. Tests the one-idea-per-line format on a mechanical topic. |
| 9 | https://darkquora.com/how-does-the-dump-and-pin-atm-cashout-method-work | Cashout. Tests a process explained without a numbered list. |
| 10 | https://darkquora.com/what-makes-a-bank-log-sellable-in-2026 | The dated-claim case. Year is justified here; use it and show where the date goes. |

Order matters: 1–6 first (they are the head terms and three need promoting out of noindex),
then 7–10. Re-check each from step 8 of the publish routine — a hand-written body over 120
characters with at least one visible answer drops the `noindex` automatically.

## Editing existing bodies

- **Vocabulary, structure and casing only.** Do not introduce facts that were not already
  in the thread. If a claim needs a date it did not have, that is still a vocabulary change,
  not a new fact.
- Preserve the length spread. Trimming a 900-character answer to 140 is a regression, not a
  tidy-up.
- A body is stored twice once edited: `body` is live and `body_orig` is the pre-edit copy.
  Nothing is hard-deleted.
