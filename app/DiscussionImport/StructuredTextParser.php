<?php

namespace App\DiscussionImport;

use DateTimeImmutable;
use DateTimeZone;

final class StructuredTextParser
{
    public function __construct(private readonly ImportProfile $profile) {}

    /**
     * Returns parsed units and sanitized issue codes. Callers must never print the returned unit payloads.
     */
    public function parse(string $bytes): array
    {
        if (! mb_check_encoding($bytes, 'UTF-8')) {
            return $this->fileFailure('E_SOURCE_ENCODING');
        }
        $bytes = str_replace(["\r\n", "\r"], "\n", $bytes);
        $lines = explode("\n", $bytes);
        $blocks = [];
        $current = null;
        $outsideMeaningful = 0;
        foreach ($lines as $lineNumber => $line) {
            if ($this->match('question_start', $line, $match)) {
                if ($current !== null) {
                    return $this->fileFailure('E_QUESTION_BOUNDARY_NESTED');
                }
                $current = ['start' => $lineNumber + 1, 'lines' => [$line]];
                continue;
            }
            if ($current !== null) {
                $current['lines'][] = $line;
                if ($this->match('question_end', $line)) {
                    $blocks[] = $current;
                    $current = null;
                }
            } elseif (trim($line) !== '') {
                $outsideMeaningful++;
            }
        }
        if ($current !== null) {
            return $this->fileFailure('E_QUESTION_BOUNDARY_OPEN');
        }
        if ($outsideMeaningful > 0) {
            return $this->fileFailure('E_UNASSIGNED_REGION', $outsideMeaningful);
        }
        if ($blocks === []) {
            return $this->fileFailure('E_NO_QUESTION_BOUNDARY');
        }

        $units = [];
        $issues = [];
        foreach ($blocks as $index => $block) {
            try {
                $units[] = $this->parseUnit($block['lines'], $index + 1, $block['start']);
            } catch (ImportFormatException $failure) {
                $issues[] = ['issue_id' => $this->issueId($index + 1, $failure->safeCode), 'code' => $failure->safeCode, 'unit' => $index + 1];
            }
        }

        return [
            'file_status' => $issues === [] ? 'validated' : ($units === [] ? 'quarantined' : 'partial'),
            'units' => $units,
            'issues' => $issues,
            'unassigned_regions' => 0,
        ];
    }

    private function parseUnit(array $lines, int $unitIndex, int $startLine): array
    {
        $questionMatch = [];
        if (! $this->match('question_start', $lines[0], $questionMatch)) {
            throw new ImportFormatException('E_QUESTION_START', $unitIndex);
        }
        $questionId = $this->capture($questionMatch, 'id', 'E_QUESTION_ID');
        $records = [];
        $record = $this->newRecord('question', $questionId, null, 0);
        $mode = 'metadata';
        $text = [];
        $order = 1;
        $closed = false;

        for ($offset = 1, $count = count($lines); $offset < $count; $offset++) {
            $line = $lines[$offset];
            if ($mode === 'title' || $mode === 'body') {
                $endPattern = $mode.'_end';
                if ($this->match($endPattern, $line)) {
                    $record[$mode] = implode("\n", $text);
                    $text = [];
                    $mode = 'metadata';
                } else {
                    $text[] = $line;
                }
                continue;
            }

            if ($this->match('question_end', $line)) {
                if ($record['type'] !== 'question') {
                    throw new ImportFormatException('E_DEPENDENT_RECORD_OPEN', $unitIndex);
                }
                if (! $record['placeholder']) {
                    $records[] = $this->finishRecord($record, $unitIndex);
                }
                $closed = true;
                break;
            }
            if ($this->match('answer_start', $line, $match)) {
                if ($record['type'] !== 'question') {
                    throw new ImportFormatException('E_RECORD_BOUNDARY_NESTED', $unitIndex);
                }
                if ($records === []) {
                    $records[] = $this->finishRecord($record, $unitIndex);
                }
                $record = $this->newRecord('answer', $this->capture($match, 'id', 'E_ANSWER_ID'), $questionId, $order++);
                continue;
            }
            if ($this->match('reply_start', $line, $match)) {
                if ($record['type'] !== 'question') {
                    throw new ImportFormatException('E_RECORD_BOUNDARY_OPEN', $unitIndex);
                }
                if ($records === []) {
                    $records[] = $this->finishRecord($record, $unitIndex);
                }
                $record = $this->newRecord('reply', $this->capture($match, 'id', 'E_REPLY_ID'), $this->capture($match, 'parent', 'E_REPLY_PARENT'), $order++);
                continue;
            }
            if ($this->match('answer_end', $line)) {
                if ($record['type'] !== 'answer') {
                    throw new ImportFormatException('E_ANSWER_END', $unitIndex);
                }
                $records[] = $this->finishRecord($record, $unitIndex);
                $record = $this->newRecord('question', $questionId, null, 0, true);
                continue;
            }
            if ($this->match('reply_end', $line)) {
                if ($record['type'] !== 'reply') {
                    throw new ImportFormatException('E_REPLY_END', $unitIndex);
                }
                $records[] = $this->finishRecord($record, $unitIndex);
                $record = $this->newRecord('question', $questionId, null, 0, true);
                continue;
            }
            if ($this->match('title_start', $line)) {
                if ($record['type'] !== 'question' || $record['placeholder']) {
                    throw new ImportFormatException('E_TITLE_SCOPE', $unitIndex);
                }
                $mode = 'title';
                continue;
            }
            if ($this->match('body_start', $line)) {
                if ($record['placeholder']) {
                    throw new ImportFormatException('E_BODY_SCOPE', $unitIndex);
                }
                $mode = 'body';
                continue;
            }
            if ($this->match('author_name', $line, $match)) {
                $this->once($record, 'author_name', $this->capture($match, 'value', 'E_AUTHOR_NAME'), 'E_AUTHOR_NAME_CONFLICT', $unitIndex);
                continue;
            }
            if ($this->match('author_id', $line, $match)) {
                $this->once($record, 'author_id', $this->capture($match, 'value', 'E_AUTHOR_ID'), 'E_AUTHOR_ID_CONFLICT', $unitIndex);
                continue;
            }
            if ($this->match('date', $line, $match)) {
                $rawDate = $this->capture($match, 'value', 'E_DATE_VALUE');
                $this->once($record, 'date_original', $rawDate, 'E_DATE_CONFLICT', $unitIndex);
                [$record['date'], $record['date_precision']] = $this->date($rawDate, $unitIndex);
                continue;
            }
            if ($this->match('triangle_counter', $line, $match)) {
                if ($record['type'] !== 'answer' || $record['placeholder']) {
                    throw new ImportFormatException('E_COUNTER_SCOPE', $unitIndex);
                }
                $raw = $this->capture($match, 'value', 'E_COUNTER_VALUE');
                if (! ctype_digit($raw) || (int) $raw > 4294967295) {
                    throw new ImportFormatException('E_COUNTER_VALUE', $unitIndex);
                }
                $this->once($record, 'counter', ['raw_value' => (int) $raw, 'mapping_status' => $this->profile->counterSemantics()], 'E_COUNTER_CONFLICT', $unitIndex);
                continue;
            }
            if (trim($line) !== '') {
                throw new ImportFormatException('E_UNIT_UNASSIGNED_REGION', $unitIndex);
            }
        }

        if (! $closed || $mode !== 'metadata') {
            throw new ImportFormatException('E_UNIT_BOUNDARY_OPEN', $unitIndex);
        }

        return $this->validateRelationships($questionId, $records, $unitIndex, $startLine);
    }

    private function validateRelationships(string $questionId, array $records, int $unitIndex, int $startLine): array
    {
        $byId = [];
        $question = null;
        foreach ($records as $record) {
            if (isset($byId[$record['source_id']])) {
                throw new ImportFormatException('E_RECORD_ID_DUPLICATE', $unitIndex);
            }
            $byId[$record['source_id']] = $record;
            if ($record['type'] === 'question') {
                if ($question !== null || $record['source_id'] !== $questionId) {
                    throw new ImportFormatException('E_QUESTION_ID_MISMATCH', $unitIndex);
                }
                $question = $record;
            }
        }
        if ($question === null) {
            throw new ImportFormatException('E_QUESTION_MISSING', $unitIndex);
        }
        foreach ($records as $record) {
            if ($record['type'] === 'answer' && $record['parent_source_id'] !== $questionId) {
                throw new ImportFormatException('E_ANSWER_PARENT', $unitIndex);
            }
            if ($record['type'] === 'reply') {
                $parent = $byId[$record['parent_source_id']] ?? null;
                if (! $parent || ! in_array($parent['type'], ['answer', 'reply'], true)) {
                    throw new ImportFormatException('E_REPLY_PARENT', $unitIndex);
                }
                $seen = [$record['source_id'] => true];
                $cursor = $parent;
                $depth = 1;
                while ($cursor['type'] === 'reply') {
                    if (isset($seen[$cursor['source_id']]) || $depth > 32) {
                        throw new ImportFormatException('E_REPLY_CYCLE', $unitIndex);
                    }
                    $seen[$cursor['source_id']] = true;
                    $cursor = $byId[$cursor['parent_source_id']] ?? null;
                    if (! $cursor) {
                        throw new ImportFormatException('E_REPLY_PARENT', $unitIndex);
                    }
                    $depth++;
                }
                if ($cursor['type'] !== 'answer') {
                    throw new ImportFormatException('E_REPLY_PARENT', $unitIndex);
                }
            }
        }

        return ['unit_index' => $unitIndex, 'source_line' => $startLine, 'question_source_id' => $questionId, 'records' => $records];
    }

    private function finishRecord(array $record, int $unitIndex): array
    {
        if ($record['placeholder']) {
            throw new ImportFormatException('E_RECORD_PLACEHOLDER', $unitIndex);
        }
        foreach (['date', 'date_original', 'body'] as $field) {
            if (! array_key_exists($field, $record) || ($field !== 'body' && $record[$field] === '')) {
                throw new ImportFormatException('E_RECORD_REQUIRED_'.$field, $unitIndex);
            }
        }
        if (! isset($record['author_name']) || $record['author_name'] === '') {
            $record['author_name'] = null;
            $record['author_attribution_status'] = 'absent';
            $record['author_display'] = $this->profile->unknownAuthorDisplay();
        } else {
            if (str_starts_with($record['author_name'], '@@')) {
                throw new ImportFormatException('E_AUTHOR_PREFIX_MALFORMED', $unitIndex);
            }
            $record['author_attribution_status'] = 'recognized';
            $record['author_display'] = str_starts_with($record['author_name'], '@')
                ? $record['author_name'] : '@'.$record['author_name'];
        }
        if ($record['type'] === 'question' && (! array_key_exists('title', $record) || $record['title'] === '')) {
            throw new ImportFormatException('E_QUESTION_TITLE', $unitIndex);
        }

        return $record;
    }

    private function newRecord(string $type, string $id, ?string $parent, int $order, bool $placeholder = false): array
    {
        return ['type' => $type, 'source_id' => $id, 'parent_source_id' => $parent, 'source_order' => $order, 'placeholder' => $placeholder];
    }

    private function date(string $raw, int $unitIndex): array
    {
        if (preg_match('/\b(?:ago|yesterday|today|tomorrow)\b/ui', $raw)) {
            throw new ImportFormatException('E_DATE_RELATIVE', $unitIndex);
        }
        $matches = [];
        $timezone = new DateTimeZone($this->profile->timezone());
        foreach ($this->profile->dateFormats() as $format) {
            $date = DateTimeImmutable::createFromFormat('!'.$format, $raw, $timezone);
            $errors = DateTimeImmutable::getLastErrors();
            if ($date && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0)) && $date->format($format) === $raw) {
                $matches[$date->format('Y-m-d\TH:i:sP')] = ['date' => $date, 'precision' => $this->precision($format)];
            }
        }
        if ($matches === []) {
            throw new ImportFormatException('E_DATE_UNPARSED', $unitIndex);
        }
        if (count($matches) > 1) {
            throw new ImportFormatException('E_DATE_AMBIGUOUS', $unitIndex);
        }
        $match = array_values($matches)[0];

        $canonical = match ($match['precision']) {
            'year' => $match['date']->format('Y'),
            'month' => $match['date']->format('Y-m'),
            'day' => $match['date']->format('Y-m-d'),
            default => $match['date']->format('Y-m-d H:i:sP'),
        };

        return [$canonical, $match['precision']];
    }

    private function precision(string $format): string
    {
        if (strpbrk($format, 'HhGgisv') !== false) {
            return 'second';
        }
        if (strpbrk($format, 'dj') !== false) {
            return 'day';
        }
        if (strpbrk($format, 'mnMF') !== false) {
            return 'month';
        }

        return 'year';
    }

    private function match(string $name, string $line, ?array &$matches = null): bool
    {
        $result = preg_match($this->profile->pattern($name), $line, $captured);
        if ($result === false) {
            throw new ImportFormatException('E_PATTERN_RUNTIME');
        }
        if ($result === 1) {
            $matches = $captured;
        }

        return $result === 1;
    }

    private function capture(array $matches, string $name, string $code): string
    {
        $value = $matches[$name] ?? null;
        if (! is_string($value) || $value === '') {
            throw new ImportFormatException($code);
        }

        return $value;
    }

    private function once(array &$record, string $key, mixed $value, string $code, int $unitIndex): void
    {
        if (array_key_exists($key, $record)) {
            throw new ImportFormatException($code, $unitIndex);
        }
        $record[$key] = $value;
    }

    private function fileFailure(string $code, int $unassigned = 0): array
    {
        return ['file_status' => 'quarantined', 'units' => [], 'issues' => [['issue_id' => $this->issueId(0, $code), 'code' => $code, 'unit' => null]], 'unassigned_regions' => $unassigned];
    }

    private function issueId(int $unit, string $code): string
    {
        return 'I-'.strtoupper(substr(hash('sha256', $unit.'|'.$code), 0, 12));
    }
}
