<?php

declare(strict_types=1);

/** Fixed owner guidance only. No filesystem, configuration, source or database access. */
function qvDiscussionRepairGuideContent(): string
{
    return <<<'GUIDE'
QUESVI HELD DISCUSSION REPAIR GUIDE
Current format: provisional-4.7.0; eligibility rules 1.1.0; structural profile 4

PURPOSE AND CURRENT SCOPE
-------------------------
133 complete discussions were already imported and verified. The repair phase
concerns only the 106 held discussions. Do not edit, delete, recreate, renumber or
re-import the successful 133. Their durable receipts and original protected
source mapping remain authoritative. Later native likes, comments and edits must
survive. A mismatch requires review, not overwriting a target from an old source
or restoring an older database backup over current activity.

This phase prepares reports, templates and a separate repair workspace. It does
not modify the database or original source files. The owner-only status report
contains private titles and locators. Open it locally; do not paste its contents,
source excerpts, author labels, dates, counters or filenames into the AI chat.

WHAT REFORMATTING MEANS
-----------------------
Reformatting means changing only structural formatting: boundary lines, metadata
placement, header separators, equivalent date formatting, answer/reply header
formatting, or malformed Markdown wrappers around structural headers.

It does not mean rewriting question wording, paraphrasing answers, deleting
replies, changing usernames, changing like counts, inventing dates, or inventing
missing text. Preserve the substantive wording, paragraph sequence, answer order,
reply order, author labels and historical counters. Preserve original bytes and
metadata privately alongside each suggested formatting repair.

Use a corrected copy, never the original. Prefer one complete question per repaired
file. Keep instructions and notes outside the machine-importable text. Do not
copy this guide or the template README into repair-input as discussion files.

VERIFIED TEMPLATE SET
---------------------
Use the separately parser/validator/writer/retry-verified fabricated templates:
  01-complete-question.txt
  02-answer-ancillary-header.txt
  03-supported-dates.txt
  04-direct-reply-headers.txt
The accompanying README.txt contains explanatory notes and is not import input.
Every example is fabricated. Substitute only original source values, preserving
their meaning and provenance; do not copy fabricated authors, dates or likes into
a real discussion. A template's success does not itself validate a corrected copy.

QUESTION STRUCTURE AND METADATA
-------------------------------
A question starts with QUESTION, a numeric exported question ID, a spaced em dash
and its boundary label. Keep the original exported ID. The separate opaque source-
unit ID belongs in the repair association manifest, not in the numeric ID position.
Repeated exported IDs do not identify the same discussion and must not be merged.

H1 supplies the visible question title when present. Keep that original wording.
The boundary label remains private provenance and must not become a second visible
title. Put H1 and Asked metadata before ordinary question-body paragraphs and before
the first answer. Accepted explicit question-author labels are Asked by, Question
author, Posted by, Author, User and Username. Preserve a recognized original label
value; do not invent an asker to fill an absent or unresolved attribution.

The recognized ancillary labels Slug, Meta title and Meta description, and other
proven bounded metadata fields in an H1/Asked-anchored metadata prelude, remain
private metadata. Ordinary question paragraphs remain visible. Once ordinary body
text starts, a later colon-containing body line is body content. Do not move prose
into the metadata prelude merely to silence a validation issue.

Remove malformed heading/bold wrappers only from actual structural headers. Do
not strip Markdown from body text or turn a body sentence into a structural header.
If literal body text is indistinguishable from a reserved structural line, retain
the complete unit for parser support instead of deleting or disguising that text.

ANSWER HEADERS AND HISTORICAL LIKES
----------------------------------
Follow the verified answer-header template: Answer, a numeric answer ID, and
bounded fields separated by spaced em dashes (the parser also accepts spaced middle
dots in answer headers). Keep answer IDs distinct within their question and retain
the original answer order. The answer body follows the header and precedes its
replies or the next answer. Do not fold a malformed header into the answer body.

Preserve the original author label. A bare recognized label or a single leading @
is accepted; display adds one @ when necessary. Do not add a second @, rename an
author, link a historical label to a native account by name, or insert a literal
@unknown merely to make a missing field look recognized. The existing nullable
attribution/status mechanism supplies the exact @unknown display fallback.

The triangle and its nonnegative integer belong to that answer's historical like
baseline, separately from native reactions. Keep the original number, including
an explicit zero. A genuinely absent counter is not an invented zero. Do not move
these values to questions/replies or manufacture voters. Preserve each recognized
answer date and proven bounded ancillary field. Ancillary header fields stay in
protected metadata; answer/reply body text stays visible.

SUPPORTED DATES AND GENUINE ABSENCE
----------------------------------
The current parser accepts valid calendar days in these representations:
  YYYY-MM-DD
  YYYY/MM/DD
  D Month YYYY or DD Month YYYY
  Month D YYYY or Month DD YYYY
  Month D, YYYY or Month DD, YYYY
Month is a full English month name; comparison is case-insensitive. Numeric month
and day require two digits. Keep one consistent separator in a numeric date. Put
the day value alone in its proven metadata/header field, without an added date
label inside an answer field, weekday, time, surrounding punctuation or commentary.
The verified supported-dates template exercises all five representation families.

Reformat only the same known original calendar day. Confirm day/month ordering
before converting an ambiguous numeric source date. Do not borrow a question,
answer or reply date for another record, use today's/import date, or invent a
timezone or midnight. Keep the original date string privately with its precision.
If source time, timezone, month-only or year-only precision exists, do not erase it
to force the current day-only parser to accept the record. Such a case requires
precision-preserving parser support and comparison with original provenance.

If a record genuinely has no source date, leave that fact intact and record it in
the private repair manifest. Do not insert a fabricated accepted date. The schema
already allows nullable historical_source_date and historical_date_precision, and
the writer can preserve a null historical date. The current source parser and
validator, however, still require a recognized calendar day. Genuinely undated
records therefore need a separately reviewed parser/validator absence state,
distinguished from a recognition failure, with fabricated positive/negative tests.
No nullable-column migration is necessary merely to store genuine date absence.
Administrative creation/import timestamps must not be presented as source dates.

EXACT REPLY OWNERSHIP AND HEADER FORM
------------------------------------
The verified reply template demonstrates both supported forms:
  author [space] em dash [space] reply body [space] em dash [space] source day
  author [space] em dash [space] source day, then a nonempty reply body below
These are explanatory shapes, not literal machine-importable lines. Use the
separately validated template for exact characters and spacing. The reply separator
is an em dash, not a hyphen or middle dot. An inline date must be terminal and valid.
Internal em dashes in the reply body remain body text; a supported terminal date
establishes its final boundary. Continuation lines stay with that reply until the
next recognized reply, answer or question boundary. Empty reply bodies fail.

Place each reply after its containing answer and retain reply order. Every exported
reply is a direct child of that answer. An @mention inside reply text does not
create a nested reply, and must not be removed. If an author, delimiter or date
cannot be separated reliably, retain the whole affected unit for review. Never
drop unresolved reply text, merge it with a neighboring answer, or invent a date.

REPAIR THE ACTUAL HOLD FAMILIES
------------------------------
Counts overlap; they are distinct discussions affected by each code, not totals
to add together. More than one code can describe the same underlying formatting
problem. Fix the underlying structure once and revalidate every rule.

1. File boundaries and coverage
   E_FILE_BOUNDARY_OR_COVERAGE_UNRESOLVED: 30 discussions in 7 files.
   E_UNIT_SOURCE_SPAN_UNASSIGNED: 1.
   E_BOUNDARY_UNSUPPORTED: 1.
   E_UNIT_UNASSIGNED_REGION: 1.
   The latter codes can describe the same unrecognized boundary/unassigned line.
   Use the private suggested repair manifest to locate opaque units and their
   original line/byte spans locally. Determine the owner of every meaningful line,
   including any prefix before the first recognized question. Correct only proven
   boundary syntax. Move an existing paragraph only when its ownership is certain;
   never discard a prefix or silently call it ancillary metadata.
   Do not split automatically just because a line resembles a question. The owner
   should confirm each complete question, answer/reply membership and uncovered
   region first. Then prepare one corrected file for each independently separable
   question if that resolves the ambiguity, mapping it to its original opaque unit.
   A file is not completely repaired until all original units and meaningful source
   regions are accounted for. Record a held sibling rather than losing it.

2. Question dates
   E_DATE_UNSUPPORTED: 8.
   E_QUESTION_DATE_UNRESOLVED: 8.
   These commonly describe one question-date recognition problem, not two dates
   that need replacement. Keep the original Asked value privately. If it is a
   known full calendar day, express that same day in an accepted representation
   and in the correct metadata prelude. Otherwise retain the unit for precision-
   preserving or genuine-absence support. Do not infer a day from body text.

3. Answer dates and date-like header fields
   E_ANSWER_DATE_RECOGNITION_UNRESOLVED: 67.
   E_HEADER_ATTRIBUTE_UNKNOWN: 35.
   Keep author, historical triangle count, date and ancillary fields separated
   as in the verified answer template. Convert only a known original full day to
   an accepted representation. A remaining date-like field must not be hidden as
   ancillary metadata merely to pass validation. If a bounded field is genuinely
   ancillary, record that distinction in the private manifest and preserve its
   original value; a parser clarification may be required. A genuine undated
   answer requires the absence-support change described above, not a guessed day.

4. Reply headers
   E_REPLY_HEADER_UNRESOLVED: 52.
   Correct the separator or equivalent date formatting only when author/body/date
   ownership is established from the original. Use the exact supported reply form
   and keep every continuation line with the same answer/reply. Preserve body
   @mentions and internal punctuation. Missing/unsupported date precision or an
   ambiguous body/header split requires parser support or owner review; it does
   not authorize deleting the line or treating it as an answer-body continuation.

PROTECTED REPAIR WORKSPACE AND MANIFEST
---------------------------------------
Use only the dedicated protected repair-input directory supplied with this guide.
It is outside the web root and separate from originals, successful import staging
and fabricated fixtures. Keep it free of guide/README files and unassociated copies.
Do not move originals there. Prefer one complete held question per corrected file.

Each association must retain: original opaque source-unit ID; original private
source locator and content hash; original occurrence/line/byte bounds; corrected
copy path and hash; intended formatting-only changes; coverage of sibling units
and previously unassigned regions; and unresolved date/ownership questions. Exported
question numbers or matching titles alone are not sufficient associations.

For the 30 units affected by file-level coverage issues, the suggested manifest is
an inventory for owner review, not proof that automatic splitting is safe. A line
range is a suggestion until all boundaries and meaningful regions are accounted
for. Preserve ambiguous regions and block affected neighbors where ownership is
not proven. Never declare an entire original file repaired after fixing only one
of its discussions.

Every corrected copy must pass source validation before import database access.
Local deterministic checks must compare it with original protected provenance,
confirming the same visible question wording, question/answer/reply text and order,
authors, historical counter values, date meaning/precision and private metadata.
Approved structural changes must be explicit. Any substantive wording difference,
lost/reordered reply, changed author/count, ambiguous date or unaccounted region
holds the unit for owner review. Do not silently label a difference formatting-only.

The original opaque source-unit ID remains the identity for repaired imports.
Do not generate an unrelated identity solely from a new filename/path and import
it as a new discussion. Check durable receipts first; already imported units are
skipped or flagged for review, never recreated to refresh their content.

This repair-input workspace is for validation and owner review. A guarded binding
from each corrected copy to its original held-unit identity still needs to be
implemented and tested before a later repair import. Do not run the ordinary
source-directory importer directly on renamed copies or treat file placement as
permission to import them.

LATER GUARDED INCREMENTAL IMPORT
--------------------------------
Do not run the original one-time first-import executor. Newly validated held units
need the guarded incremental repair path, with current protected backup and restore
evidence, current schema checks, and existing receipt/target verification. Preserve
all native activity after the first import. A changed old target must be reported,
not overwritten, deleted or recreated. No older dump may replace current data.

Import only independently proven, newly validated held units, one transaction per
complete question. Keep members-only visibility, nullable @unknown attribution and
historical likes separate from native reactions. Suppress synchronous and queued
email, Telegram, mentions, notifications, indexing and other external publication.
The unchanged-source retry must import zero duplicates. Failed unit transactions
roll back and retain their corrected copies and provenance for review.

After a repair batch, append its result to the owner-only question-status history.
Report only aggregate newly imported questions/answers/replies/baseline records,
already-imported skips, still-held units and failures/rollbacks in chat. Private
titles, locators, excerpts, dates, authors, source counter values and manifests
remain in the protected local area for the owner to open themselves.
GUIDE;
}
