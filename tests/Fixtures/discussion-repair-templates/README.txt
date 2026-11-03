FABRICATED REPAIR TEMPLATES — EXPLANATORY NOTES, NOT AN IMPORT INPUT

Every example is wholly fabricated. Never copy its wording, authors, dates or like
values into a real discussion. Retain the real discussion's own content and values.
Only the four numbered .txt files are machine-importable examples. Keep these notes
outside repair-input. Each numbered example contains exactly one question.

01-complete-question.txt shows the recognized QUESTION boundary, H1 visible title,
Asked question date, optional Asked by author, recognized metadata, ordinary visible
question context, two answers, answer-local historical like counts and direct replies.
H1 supplies the visible title; the boundary label remains private provenance.

02-answer-ancillary-header.txt shows a bounded ancillary question field before the
question body and a bare ancillary field inside a recognized answer header. Both
remain private metadata. Do not move discussion body text into such fields. A field
that looks like an unsupported required date or an unreadable counter remains held.

03-supported-dates.txt verifies these five date-representation families:
  YYYY-MM-DD       example 2025-02-03
  YYYY/MM/DD       example 2025/02/03
  D Month YYYY     example 3 February 2025
  Month D YYYY     example February 3 2025
  Month D, YYYY    example February 3, 2025
The numeric month/day are two digits. English month names must be written in full;
their letter case is insensitive. Textual days can have one or two digits. All
dates must be actual valid calendar dates. The same families are accepted for
question, answer and reply dates. No time or timezone is invented. These examples
all use fabricated day-precision dates.

04-direct-reply-headers.txt verifies two exact reply forms:
  author — body — accepted terminal date
  author — accepted date
  nonempty body on the following line(s)
The reply separators are em dashes with whitespace on both sides. A reply body must
be nonempty. All following ordinary body lines stay in that reply until another
recognized reply or answer header. An internal em dash in the inline reply body is
retained; only the recognized terminal date is split. @mentions do not create nested
parents. Replies remain in their source order and directly under their answer.

Answer headers use Answer, an answer number, then spaced em-dash or middle-dot
separators. Keep the source author label; the display adds one @ when necessary.
The triangle count is that answer's historical like baseline, separate from native
reactions. The example with an explicit zero verifies that zero is not missing.

The current validator requires recognized question, answer and reply dates. A
genuinely absent historical date must stay absent and held for parser/validator
support; never fill it with a question date, reply date, today's date or an invented
timestamp. The existing historical date columns and writer are nullable, but that
does not make a date-less input pass the current source gate.

Do not put notes, code fences or unassigned text before QUESTION. Prefer one repaired
discussion per file, with a separate protected mapping to its original opaque unit
ID. Do not split ambiguous original files automatically or replace the originals.

Verification command (offline, fabricated fixtures and SQLite memory only):
  C:/xampp/php/php.exe tools/verify-discussion-repair-templates.php
It does not bootstrap the application or read its environment/configuration cache.
Every numbered example must pass the current parser/profile, source gate, date and
relationship checks, actual historical writer and unchanged retry in SQLite memory.
