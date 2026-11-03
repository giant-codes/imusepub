<?php

declare(strict_types=1);

namespace App\DiscussionImport;

/** Offline structural analysis only. The returned payload is private and must never be printed. */
final class ProvisionalTextParser
{
    public const VERSION = 'provisional-4.7.0';

    public function parse(string $bytes): array
    {
        $encoding = (new SourceTextEncoding())->inspect($bytes);
        if ($encoding['status'] !== 'supported' || ! is_string($encoding['text'])) {
            return $this->failure($encoding['status'] === 'non_text' ? 'E_ENCODING_NON_TEXT' : 'E_ENCODING_UNSUPPORTED',
                0, $encoding['encoding'], $encoding['status']);
        }
        $text = str_replace(["\r\n", "\r"], "\n", $encoding['text']);
        $structuralProfile = (new SafeStructuralProfiler())->profile($encoding['text']);
        $lines = explode("\n", $text);
        $byteLineSpans = $this->byteLineSpans($encoding['text'], $encoding['encoding'], strlen($bytes));
        $blocks = [];
        $current = null;
        $outside = [];
        foreach ($lines as $index => $line) {
            $view = $this->matchingView($line);
            if (preg_match('/^QUESTION[ \t]+([0-9]+)[ \t]*(—|·)[ \t]*(.+)$/iu', $view, $match)) {
                if ($current !== null) {
                    $current['line_end'] = $index;
                    $blocks[] = $current;
                }
                $current = ['source_id' => $match[1], 'header_label' => $match[2], 'title_source' => trim($match[3]),
                    'line' => $index + 1, 'line_end' => null, 'lines' => []];
            } elseif ($current === null) {
                if (trim($line) !== '') {
                    $outside[] = ['line' => $index + 1, 'raw' => $line];
                }
            } else {
                $current['lines'][] = ['line' => $index + 1, 'raw' => $line];
            }
        }
        if ($current !== null) {
            $current['line_end'] = count($lines);
            $blocks[] = $current;
        }
        if ($blocks === []) {
            return $this->failure('E_QUESTION_LAYOUT_UNSUPPORTED', count($outside), $encoding['encoding'], $encoding['status']);
        }
        $issues = $outside === [] ? [] : ['E_PREAMBLE_UNASSIGNED'];
        $units = [];
        $ids = [];
        foreach ($blocks as $block) {
            $unit = $this->unit($block, $byteLineSpans);
            if (isset($ids[$unit['source_id']])) {
                $unit['issues'][] = 'E_QUESTION_ID_REPEATED';
                $units[$ids[$unit['source_id']]]['issues'][] = 'E_QUESTION_ID_REPEATED';
            }
            $ids[$unit['source_id']] = count($units);
            $units[] = $unit;
        }
        foreach ($units as &$unit) {
            $unit['issues'] = array_values(array_unique($unit['issues']));
            $unit['commit_eligible'] = false; // Provisional format and owner mapping decisions are not resolved.
            if ($outside !== []) {
                $unit['issues'][] = 'E_FILE_COVERAGE_UNRESOLVED';
            }
        }
        unset($unit);

        return ['file_status' => $outside === [] ? 'held' : 'quarantined', 'units' => $units, 'issues' => $issues,
            'unassigned_regions' => count($outside), 'outside' => $outside, 'encoding' => $encoding['encoding'],
            'encoding_status' => $encoding['status'], 'round_trip_verified' => $encoding['round_trip'],
            'structural_profile' => $structuralProfile];
    }

    private function unit(array $block, array $byteLineSpans): array
    {
        $unit = $block + ['metadata' => [], 'answers' => [], 'question_body_lines' => [], 'issues' => ['E_FORMAT_PROVISIONAL'],
            'unassigned' => [], 'question_author_candidates' => [], 'source_span_assignments' => []];
        $unit['question_title_source'] = $block['title_source'];
        unset($unit['lines']);
        $this->assignSpan($unit, $block['line'], 'question_title', $byteLineSpans);
        $answer = null;
        $reply = null;
        $answerIds = [];
        $questionBodyStarted = false;
        foreach ($block['lines'] as $entry) {
            $line = $entry['raw'];
            $view = $this->matchingView($line);
            if (preg_match('/^Answer[ \t]+([0-9]+)[ \t]*(—|·)[ \t]*(.+)$/iu', $view, $match)) {
                if (! $this->hasAnswerHeaderEvidence($match[3])) {
                    $unit['issues'][] = 'E_ANSWER_HEADER_AMBIGUOUS';
                    $unit['unassigned'][] = $entry;
                    $this->assignSpan($unit, $entry['line'], 'unassigned', $byteLineSpans);
                    continue;
                }
                $this->closeReply($reply, $answer);
                $this->closeAnswer($answer, $unit);
                $answer = $this->answer($block['source_id'], $match[1], $match[3], $entry['line']);
                $this->assignSpan($unit, $entry['line'], 'answer_header', $byteLineSpans);
                if (isset($answerIds[$match[1]])) {
                    $unit['issues'][] = 'E_ANSWER_ID_REPEATED';
                }
                $answerIds[$match[1]] = true;
                continue;
            }
            if (preg_match('/^(?:QUESTION\b|Answer[ \t]+[0-9]+\b)/iu', $view)) {
                $unit['issues'][] = 'E_BOUNDARY_UNSUPPORTED';
                $unit['unassigned'][] = $entry;
                $this->assignSpan($unit, $entry['line'], 'unassigned', $byteLineSpans);
                continue;
            }
            if ($answer === null) {
                if (trim($line) === '') {
                    $this->assignSpan($unit, $entry['line'], 'formatting', $byteLineSpans);
                    continue;
                }
                $metadataClass = $questionBodyStarted ? 'body' : $this->questionMetadata($entry, $unit);
                if ($metadataClass === 'body') {
                    $questionBodyStarted = true;
                    $unit['question_body_lines'][] = $entry;
                }
                $this->assignSpan($unit, $entry['line'], $metadataClass, $byteLineSpans);
                continue;
            }
            $parsedReply = $this->replyHeader($view, $block['source_id'], $answer['source_id'], $entry['line']);
            if ($parsedReply !== null) {
                $this->closeReply($reply, $answer);
                $reply = $parsedReply;
                $this->assignSpan($unit, $entry['line'], 'reply_header', $byteLineSpans);
                continue;
            }
            if (preg_match('/^@[^\s]+[ \t]+—[ \t]+/u', $line)) {
                $unit['issues'][] = 'E_REPLY_HEADER_UNRESOLVED';
            }
            // Colon punctuation within an established answer/reply body is visible content.
            if ($reply !== null) {
                $reply['body_lines'][] = $entry;
                $this->assignSpan($unit, $entry['line'], 'reply_body', $byteLineSpans);
            } else {
                $answer['body_lines'][] = $entry;
                $this->assignSpan($unit, $entry['line'], 'answer_body', $byteLineSpans);
            }
        }
        $this->closeReply($reply, $answer);
        $this->closeAnswer($answer, $unit);
        if ($unit['answers'] === []) {
            $unit['issues'][] = 'E_ANSWERS_MISSING';
        }
        if (! isset($unit['metadata']['Asked'])) {
            $unit['issues'][] = 'E_QUESTION_DATE_MISSING';
        }
        $questionBody = implode("\n", array_column($unit['question_body_lines'], 'raw'));
        $unit['boundary_label_source'] = $unit['question_title_source'];
        if (isset($unit['metadata']['H1'][0]['raw'])) {
            $unit['question_title_source'] = $unit['metadata']['H1'][0]['raw'];
        }
        $unit['question_body_source'] = trim($questionBody) === '' ? $unit['question_title_source'] : $questionBody;
        $metadataAnchor = isset($unit['metadata']['H1']) || isset($unit['metadata']['Asked']);
        if ($metadataAnchor && ($unit['unknown_metadata'] ?? []) !== []) {
            foreach ($unit['unknown_metadata'] as &$field) { $field['boundary_status'] = 'proven_metadata_prelude'; }
            unset($field);
            $unit['issues'] = array_values(array_diff($unit['issues'], ['E_METADATA_UNKNOWN']));
            foreach ($unit['source_span_assignments'] as &$span) {
                if ($span['role'] === 'metadata_unverified') { $span['role'] = 'ancillary_metadata'; }
            }
            unset($span);
        }
        unset($unit['question_body_lines']);
        $unit['source_span_coverage_verified'] = $this->verifySpanCoverage($unit, $block['line'], $block['line_end']);
        $unit['source_byte_span'] = [
            'start' => $byteLineSpans[$block['line']]['start'] ?? null,
            'end' => $byteLineSpans[$block['line_end']]['end'] ?? null,
        ];
        if (count($unit['question_author_candidates']) === 1) {
            $candidate = $unit['question_author_candidates'][0];
            $identity = $this->authorIdentity((string) $candidate['value']);
            if ($identity !== null) {
                $unit['question_author_label_token'] = $candidate['label_token'];
                $unit['question_author_source'] = trim($candidate['value']);
                $unit['question_author_display'] = $identity['display'];
                $unit['question_author_status'] = 'recognized';
            } else {
                $unit['question_author_status'] = 'invalid_bounded_value';
            }
        } elseif (count($unit['question_author_candidates']) > 1) {
            $unit['question_author_status'] = 'multiple_candidate_fields';
        } else {
            $unit['question_author_status'] = ($unit['unknown_metadata'] ?? []) === [] ? 'absent' : 'recognition_unresolved';
        }
        $unit['question_author_display'] = $unit['question_author_status'] === 'recognized'
            ? ($unit['question_author_display'] ?? '@unknown') : '@unknown';
        if ($unit['question_author_status'] !== 'recognized') {
            $unit['question_author_source'] = null;
        }
        $unit['question_author_attribution_status'] = match ($unit['question_author_status']) {
            'recognized' => 'recognized', 'absent' => 'absent', default => 'recognition_unresolved',
        };
        if ($unit['unassigned'] !== []) {
            $unit['issues'][] = 'E_UNIT_UNASSIGNED_REGION';
        }

        return $unit;
    }

    private function questionMetadata(array $entry, array &$unit): string
    {
        $segments = preg_split('/[ \t]+·[ \t]+/u', $entry['raw']);
        foreach ($segments as $segment) {
            if (! preg_match('/^([\p{L}\p{N}][\p{L}\p{M}\p{N} _-]{0,79}):[ \t]*(.*)$/u', $segment)) {
                return 'body';
            }
        }
        $classification = 'metadata';
        foreach ($segments as $segment) {
            preg_match('/^([\p{L}\p{N}][\p{L}\p{M}\p{N} _-]{0,79}):[ \t]*(.*)$/u', $segment, $match);
            $key = trim($match[1]);
            $value = $match[2];
            $authorLabel = $this->questionAuthorLabelToken($key);
            if ($authorLabel !== null) {
                $unit['question_author_candidates'][] = ['label_token' => $authorLabel, 'value' => $value, 'line' => $entry['line']];
                continue;
            }
            if (! in_array($key, ['H1', 'Slug', 'Meta title', 'Meta description', 'Asked'], true)) {
                $unit['unknown_metadata'][] = ['key' => $key, 'value' => $value, 'line' => $entry['line'],
                    'raw_label' => $match[1], 'raw_segment' => $segment, 'raw_line' => $entry['raw']];
                $unit['issues'][] = 'E_METADATA_UNKNOWN';
                $classification = 'metadata_unverified';
                continue;
            }
            if (isset($unit['metadata'][$key])) {
                $unit['issues'][] = 'E_METADATA_REPEATED';
            }
            $unit['metadata'][$key][] = ['raw' => $value, 'line' => $entry['line']];
            if ($key === 'Asked') {
                $date = $this->calendarDate($value);
                $unit['question_date'] = $date;
                if ($date['status'] !== 'calendar_valid') {
                    $unit['issues'][] = 'E_DATE_UNSUPPORTED';
                }
            }
        }

        return $classification;
    }

    private function assignSpan(array &$unit, int $line, string $role, array $byteLineSpans): void
    {
        $span = $byteLineSpans[$line] ?? null;
        $unit['source_span_assignments'][] = ['line' => $line, 'role' => $role,
            'byte_start' => $span['start'] ?? null, 'byte_end' => $span['end'] ?? null];
    }

    private function verifySpanCoverage(array $unit, int $lineStart, int $lineEnd): bool
    {
        $assignments = $unit['source_span_assignments'];
        $lines = array_column($assignments, 'line');
        sort($lines, SORT_NUMERIC);
        $expected = $lineStart <= $lineEnd ? range($lineStart, $lineEnd) : [];
        if ($lines !== $expected || count(array_unique($lines)) !== count($lines)) {
            return false;
        }
        foreach ($assignments as $span) {
            if (! is_int($span['byte_start']) || ! is_int($span['byte_end']) || $span['byte_start'] < 0
                || $span['byte_end'] < $span['byte_start']) {
                return false;
            }
        }
        usort($assignments, static fn (array $a, array $b): int => $a['byte_start'] <=> $b['byte_start']);
        for ($i = 1, $count = count($assignments); $i < $count; $i++) {
            if ($assignments[$i - 1]['byte_end'] !== $assignments[$i]['byte_start']) {
                return false;
            }
        }

        return $assignments !== [];
    }

    /** Maps decoded lines back to exact byte ranges after a verified lossless decode. */
    private function byteLineSpans(string $decoded, string $encoding, int $sourceByteLength): array
    {
        $codec = match ($encoding) {
            'UTF-8', 'UTF-8-BOM' => 'UTF-8',
            'UTF-16LE' => 'UTF-16LE', 'UTF-16BE' => 'UTF-16BE',
            'UTF-32LE' => 'UTF-32LE', 'UTF-32BE' => 'UTF-32BE',
            default => null,
        };
        if ($codec === null) {
            return [];
        }
        $parts = preg_split('/(\r\n|\r|\n)/', $decoded, -1, PREG_SPLIT_DELIM_CAPTURE);
        if (! is_array($parts)) {
            return [];
        }
        $bomLength = match ($encoding) {
            'UTF-8-BOM' => 3, 'UTF-16LE', 'UTF-16BE' => 2, 'UTF-32LE', 'UTF-32BE' => 4, default => 0,
        };
        $offset = 0;
        $spans = [];
        $line = 1;
        for ($i = 0; $i < count($parts); $i += 2) {
            $content = iconv('UTF-8', $codec, $parts[$i] ?? '');
            $separator = iconv('UTF-8', $codec, $parts[$i + 1] ?? '');
            if (! is_string($content) || ! is_string($separator)) {
                return [];
            }
            $start = $offset;
            if ($line === 1) {
                $offset += $bomLength;
                $start = 0;
            }
            $offset += strlen($content) + strlen($separator);
            $spans[$line] = ['start' => $start, 'end' => $offset];
            $line++;
        }
        if ($offset !== $sourceByteLength) {
            return [];
        }

        return $spans;
    }

    private function answer(string $questionId, string $id, string $header, int $line): array
    {
        $record = ['source_id' => $id, 'question_source_id' => $questionId, 'line' => $line,
            'raw_header' => $header, 'body_lines' => [], 'replies' => [], 'counters' => [], 'issues' => [], 'date' => null];
        $segments = preg_split('/[ \t]+(?:—|·)[ \t]+/u', $header);
        $first = $segments[0] ?? '';
        $authorAbsent = preg_match('/^▲[ \t]+[0-9]+$/u', $first) === 1
            || $this->calendarDate($first)['status'] === 'calendar_valid';
        $author = $authorAbsent ? '' : array_shift($segments);
        $identity = $this->authorIdentity($author ?? '');
        if ($identity !== null) {
            $record['source_author'] = $author;
            $record['display_author'] = $identity['display'];
            $record['author_prefix_status'] = $identity['prefix_status'];
            $record['author_attribution_status'] = 'recognized';
        } else {
            $record['source_author'] = null;
            $record['display_author'] = '@unknown';
            $record['author_attribution_status'] = ($author ?? '') === '' ? 'absent' : 'recognition_unresolved';
        }
        foreach ($segments as $segment) {
            if (preg_match('/^▲[ \t]+([0-9]+)$/u', $segment, $match)) {
                if (strlen($match[1]) > 10 || (strlen($match[1]) === 10 && strcmp($match[1], '4294967295') > 0)) {
                    $record['issues'][] = 'E_COUNTER_RANGE';
                }
                $record['counters'][] = ['raw' => $segment, 'value_decimal' => $match[1], 'mapping' => 'historical_answer_like_baseline_candidate'];
            } elseif (($date = $this->calendarDate($segment))['status'] === 'calendar_valid') {
                if ($record['date'] !== null) {
                    $record['issues'][] = 'E_DATE_CONFLICT';
                }
                $record['date'] = $date;
            } else {
                if (str_contains($segment, '▲')) {
                    $record['unknown_header'][] = $segment;
                    $record['issues'][] = 'E_COUNTER_UNREADABLE';
                } elseif ($this->looksLikeRequiredDate($segment)) {
                    $record['unknown_header'][] = $segment;
                    $record['issues'][] = 'E_HEADER_ATTRIBUTE_UNKNOWN';
                } else {
                    $record['ancillary_metadata'][] = ['raw' => $segment, 'boundary_status' => 'recognized_answer_header'];
                }
            }
        }
        if (count($record['counters']) > 1) {
            $record['issues'][] = 'E_COUNTER_CONFLICT';
        }
        if ($record['date'] === null) {
            $record['issues'][] = 'E_ANSWER_DATE_RECOGNITION_UNRESOLVED';
        }

        return $record;
    }

    private function looksLikeRequiredDate(string $segment): bool
    {
        return preg_match('/^(?:[0-9]{4}[-\/]|[0-9]{1,2}[ \/-][A-Za-z]+[ \/-][0-9]{4}|[A-Za-z]+ [0-9]{1,2},? [0-9]{4}|(?:Date|Answered|Posted|Published):)/iu', $segment) === 1;
    }

    private function replyHeader(string $line, string $questionId, string $answerId, int $lineNumber): ?array
    {
        if (! preg_match('/^(.+?)[ \t]+—[ \t]+(.+)$/u', $line, $match)) {
            return null;
        }
        $identity = $this->authorIdentity($match[1]);
        $rest = $match[2];
        $body = null;
        $date = $this->calendarDate($rest);
        if ($date['status'] !== 'calendar_valid') {
            // Greedy text consumes internal em dashes; only an explicitly supported terminal date is split.
            if (! preg_match('/^(.*)[ \t]+—[ \t]+([0-9]{4}[-\/][0-9]{2}[-\/][0-9]{2}|[0-9]{1,2} [A-Za-z]+ [0-9]{4}|[A-Za-z]+ [0-9]{1,2},? [0-9]{4})$/u', $rest, $terminal)) {
                return null;
            }
            $date = $this->calendarDate($terminal[2]);
            if ($date['status'] !== 'calendar_valid') {
                return null;
            }
            $body = $terminal[1];
        }

        return ['line' => $lineNumber, 'source_author' => $identity === null ? null : $match[1],
            'display_author' => $identity['display'] ?? '@unknown',
            'author_prefix_status' => $identity['prefix_status'] ?? null,
            'author_attribution_status' => $identity === null ? 'recognition_unresolved' : 'recognized',
            'question_source_id' => $questionId,
            'answer_source_id' => $answerId, 'parent_reply_id' => null, 'parent_status' => 'direct_answer',
            'date' => $date, 'inline_body' => $body, 'body_lines' => [], 'raw_header' => $line];
    }

    private function matchingView(string $line): string
    {
        if (preg_match('/^#{1,6}[ \t]+(.*)$/u', $line, $match) === 1) {
            $line = $match[1];
        }
        if (strlen($line) >= 4 && str_starts_with($line, '**') && str_ends_with($line, '**')) {
            $line = substr($line, 2, -2);
        }

        return preg_replace('/^[\x20\t\x{00A0}\x{202F}]+|[\x20\t\x{00A0}\x{202F}]+$/u', '', $line) ?? $line;
    }

    private function hasAnswerHeaderEvidence(string $header): bool
    {
        $segments = preg_split('/[ \t]+(?:—|·)[ \t]+/u', $header) ?: [];
        $hasCounter = false; $hasDate = false;
        foreach ($segments as $segment) {
            $hasCounter = $hasCounter || preg_match('/^▲[ \t]+[0-9]+$/u', $segment) === 1;
            $hasDate = $hasDate || $this->calendarDate($segment)['status'] === 'calendar_valid';
        }
        if ($hasCounter && $hasDate && (preg_match('/^▲[ \t]+[0-9]+$/u', $segments[0] ?? '') === 1
            || $this->calendarDate($segments[0] ?? '')['status'] === 'calendar_valid')) {
            return true;
        }
        $authorField = $segments[0] ?? '';
        $author = $this->authorIdentity($authorField) !== null;
        $authorFieldIsNotCounterOrDate = $authorField !== ''
            && preg_match('/^▲[ \t]*[0-9]+$/u', $authorField) !== 1
            && $this->calendarDate($authorField)['status'] !== 'calendar_valid';
        $counter = false;
        $date = false;
        foreach (array_slice($segments, 1) as $segment) {
            if (preg_match('/^▲[ \t]*[0-9]+$/u', $segment) === 1) {
                $counter = true;
            }
            if ($this->calendarDate($segment)['status'] === 'calendar_valid') {
                $date = true;
            }
        }

        return ($author || $authorFieldIsNotCounterOrDate) && ($counter || $date);
    }

    /** @return array{display:string,prefix_status:string}|null */
    private function authorIdentity(string $source): ?array
    {
        $source = trim($source);
        if (str_starts_with($source, '@@') || ! $this->isDisplayLabel(str_starts_with($source, '@') ? substr($source, 1) : $source)) {
            return null;
        }
        $bare = str_starts_with($source, '@') ? substr($source, 1) : $source;

        return ['display' => '@'.$bare, 'prefix_status' => str_starts_with($source, '@') ? 'already_prefixed' : 'prefix_added'];
    }

    private function isDisplayLabel(string $label): bool
    {
        $label = trim($label);
        if ($label === '' || mb_strlen($label, 'UTF-8') > 255 || str_contains($label, '▲')
            || preg_match('/[\p{Cc}\p{Cf}]/u', $label) === 1
            || preg_match('/[\p{L}\p{N}]/u', $label) !== 1
            || $this->calendarDate($label)['status'] === 'calendar_valid'
            || preg_match('/^▲[ \t]*[0-9]+$/u', $label) === 1) {
            return false;
        }

        return preg_match('/^[\p{L}\p{M}\p{N}\p{P}\p{S}\p{Zs}]+$/u', $label) === 1;
    }

    private function questionAuthorLabelToken(string $key): ?string
    {
        $normalized = mb_strtolower(preg_replace('/\s+/u', ' ', trim($key)) ?? '', 'UTF-8');

        return [
            'asked by' => 'ASKED_BY',
            'question author' => 'QUESTION_AUTHOR',
            'posted by' => 'POSTED_BY',
            'author' => 'AUTHOR',
            'user' => 'USER',
            'username' => 'USERNAME',
        ][$normalized] ?? null;
    }

    public function calendarDate(string $raw): array
    {
        $year = $month = $day = null;
        if (preg_match('/^([0-9]{4})([-\/])([0-9]{2})\2([0-9]{2})$/', $raw, $m)) {
            [$year, $month, $day] = [(int) $m[1], (int) $m[3], (int) $m[4]];
        } elseif (preg_match('/^([0-9]{1,2}) ([A-Za-z]+) ([0-9]{4})$/', $raw, $m)) {
            $months = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
            $position = false;
            foreach ($months as $monthIndex => $monthName) {
                if (strcasecmp($m[2], $monthName) === 0) {
                    $position = $monthIndex;
                    break;
                }
            }
            if ($position !== false) {
                [$year, $month, $day] = [(int) $m[3], $position + 1, (int) $m[1]];
            }
        } elseif (preg_match('/^([A-Za-z]+) ([0-9]{1,2}),? ([0-9]{4})$/', $raw, $m)) {
            $months = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
            $position = false;
            foreach ($months as $monthIndex => $monthName) {
                if (strcasecmp($m[1], $monthName) === 0) {
                    $position = $monthIndex;
                    break;
                }
            }
            if ($position !== false) {
                [$year, $month, $day] = [(int) $m[3], $position + 1, (int) $m[2]];
            }
        }
        $valid = $year !== null && $year >= 1 && checkdate($month, $day, $year);

        return ['original' => $raw, 'status' => $valid ? 'calendar_valid' : 'unknown',
            'calendar' => $valid ? sprintf('%04d-%02d-%02d', $year, $month, $day) : null,
            'precision' => $valid ? 'day' : 'unknown', 'timezone' => null, 'timestamp' => null];
    }

    private function closeReply(?array &$reply, ?array &$answer): void
    {
        if ($reply === null) {
            return;
        }
        $reply['body'] = ($reply['inline_body'] === null ? '' : $reply['inline_body'])
            .($reply['body_lines'] === [] ? '' : ($reply['inline_body'] === null ? '' : "\n").implode("\n", array_column($reply['body_lines'], 'raw')));
        $answer['replies'][] = $reply;
        $reply = null;
    }

    private function closeAnswer(?array &$answer, array &$unit): void
    {
        if ($answer === null) {
            return;
        }
        $answer['body'] = implode("\n", array_column($answer['body_lines'], 'raw'));
        if (trim($answer['body']) === '') {
            $answer['issues'][] = 'E_ANSWER_BODY_MISSING';
        }
        $unit['answers'][] = $answer;
        $answer = null;
    }

    private function failure(string $code, int $unassigned = 0, string $encoding = 'UNSUPPORTED', string $encodingStatus = 'unsupported'): array
    {
        return ['file_status' => 'quarantined', 'units' => [], 'issues' => [$code], 'unassigned_regions' => $unassigned,
            'outside' => [], 'encoding' => $encoding, 'encoding_status' => $encodingStatus, 'round_trip_verified' => false,
            'structural_profile' => []];
    }
}
