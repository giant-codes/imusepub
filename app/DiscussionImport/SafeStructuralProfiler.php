<?php

declare(strict_types=1);

namespace App\DiscussionImport;

/** Emits only fixed structural tokens and aggregate counts, never captured source text. */
final class SafeStructuralProfiler
{
    private const SEPARATORS = [
        '—' => 'EM_DASH', '–' => 'EN_DASH', '-' => 'HYPHEN', ':' => 'COLON',
        '·' => 'MIDDLE_DOT', '•' => 'BULLET', '|' => 'PIPE',
    ];

    private const DATE_PATTERNS = [
        'Y-M-D' => '/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D',
        'Y/M/D' => '/^[0-9]{4}\/[0-9]{2}\/[0-9]{2}$/D',
        'D-MONTH-Y' => '/^[0-9]{1,2} [A-Za-z]+ [0-9]{4}$/Di',
        'MONTH-D-Y' => '/^[A-Za-z]+ [0-9]{1,2},? [0-9]{4}$/Di',
    ];

    /** @return array<string,int> */
    public function profile(string $text): array
    {
        $families = [];
        $dates = [];
        $whitespace = [];
        $questions = $answers = $counterCandidates = $replies = $unknownFields = $opaqueLines = 0;
        $insideQuestion = false;
        $questionMetadata = false;
        $lines = preg_split('/\r\n|\n|\r/', $text) ?: [];

        foreach ($lines as $rawLine) {
            $line = preg_replace('/^[\x20\t\x0B\x0C\x{00A0}\x{202F}]+|[\x20\t\x0B\x0C\x{00A0}\x{202F}]+$/u', '', $rawLine) ?? $rawLine;
            if ($line === '') {
                continue;
            }
            $view = $this->matchingView($line);
            $question = $this->questionHeader($view);
            if ($question !== null) {
                $questions++;
                $insideQuestion = true;
                $questionMetadata = true;
                $this->increment($families, 'QUESTION_'.$question.'_PRIVATE_TEXT');
                foreach ($this->whitespaceClasses($rawLine) as $class) {
                    $this->increment($whitespace, $class);
                }
                continue;
            }

            $answer = $this->answerHeader($view);
            if ($answer !== null) {
                $answers++;
                $insideQuestion = true;
                $questionMetadata = false;
                $this->increment($families, 'ANSWER_'.$answer.'_PRIVATE_HEADER');
                foreach ($this->whitespaceClasses($rawLine) as $class) {
                    $this->increment($whitespace, $class);
                }
                $allHeaderSegments = preg_split('/[ \t]+(?:—|·)[ \t]+/u', $view) ?: [];
                foreach (array_slice($allHeaderSegments, 1) as $headerSegment) {
                    foreach ($this->dateFormatMatches($headerSegment) as $format) {
                        $this->increment($dates, $format);
                    }
                }
                if (preg_match('/(?:^|[ \t·—–|•:-])▲[ \t]*[0-9]+(?:[ \t·—–|•:-]|$)/u', $view) === 1) {
                    $counterCandidates++;
                    $this->increment($families, 'ANSWER_HEADER_TRIANGLE_COUNT');
                    $segments = preg_split('/[ \t]+(?:—|·)[ \t]+/u', $view) ?: [];
                    $hasUser = false;
                    $authorShape = 'NON_IDENTIFIER';
                    $headerSegments = preg_split('/[ \t]+(?:—|·)[ \t]+/u', $view) ?: [];
                    if (isset($headerSegments[1])) {
                        $authorShape = $this->authorShape($headerSegments[1]);
                    }
                    $hasUser = $authorShape === 'AT_PREFIXED_DISPLAY_LABEL';
                    $hasDate = false;
                    foreach (array_slice($segments, 1) as $segment) {
                        $dateMatches = $this->dateFormatMatches($segment);
                        $hasDate = $hasDate || $dateMatches !== [];
                    }
                    $this->increment($families, $hasUser ? 'ANSWER_COUNTER_WITH_USER_MARKER' : 'ANSWER_COUNTER_WITHOUT_USER_MARKER');
                    $this->increment($families, 'ANSWER_COUNTER_AUTHOR_'.$authorShape);
                    $this->increment($families, $hasDate ? 'ANSWER_COUNTER_WITH_DATE_PATTERN' : 'ANSWER_COUNTER_WITHOUT_DATE_PATTERN');
                }
                continue;
            }

            if ($insideQuestion && preg_match('/^.+?[ \t]+—[ \t]+.+$/u', $view) === 1) {
                $dateFormat = $this->terminalDateFormat($view);
                $replyAuthor = preg_split('/[ \t]+—[ \t]+/u', $view, 2)[0] ?? '';
                $replyAuthorShape = $this->authorShape($replyAuthor);
                if ($dateFormat !== null && ! in_array($replyAuthorShape, ['NON_IDENTIFIER', 'MALFORMED_PREFIX'], true)) {
                    $replies++;
                    $this->increment($families, 'REPLY_HEADER_EM_DASH_PRIVATE_TEXT_DATE');
                    $this->increment($dates, $dateFormat);
                    $this->increment($families, 'REPLY_HEADER_AUTHOR_'.$replyAuthorShape);
                    continue;
                }
            }

            if ($questionMetadata) {
                $fieldResult = $this->metadataFields($view);
                if ($fieldResult['recognized'] > 0) {
                    $this->increment($families, 'APPROVED_METADATA_FIELD');
                    $this->increment($families, 'APPROVED_METADATA_FIELD', $fieldResult['recognized'] - 1);
                    $questionMetadata = $fieldResult['ends_metadata'] ? false : true;
                    foreach ($fieldResult['dates'] as $format) {
                        $this->increment($dates, $format);
                    }
                    foreach ($fieldResult['author_labels'] as $labelToken) {
                        $this->increment($families, 'QUESTION_AUTHOR_FIELD_'.$labelToken);
                    }
                    $unknownFields += $fieldResult['unknown'];
                    continue;
                }
            }

            $opaqueLines++;
        }

        $result = [
            'question_candidates' => $questions,
            'answer_header_candidates' => $answers,
            'answer_header_counter_candidates' => $counterCandidates,
            'reply_header_candidates' => $replies,
            'unknown_field_candidates' => $unknownFields,
            'opaque_nonblank_lines' => $opaqueLines,
        ];
        foreach ($families as $family => $count) {
            $result['family_'.$family] = $count;
        }
        foreach ($dates as $format => $count) {
            $result['date_'.$format] = $count;
        }
        foreach ($whitespace as $class => $count) {
            $result['whitespace_'.$class] = $count;
        }
        ksort($result);

        return $result;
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

    private function questionHeader(string $line): ?string
    {
        if (preg_match('/^QUESTION[ \t]+[0-9]+[ \t]*(—|–|-|:|·|•|\|)[ \t]*.+$/iu', $line, $match) !== 1) {
            return null;
        }

        return self::SEPARATORS[$match[1]] ?? null;
    }

    private function answerHeader(string $line): ?string
    {
        if (preg_match('/^Answer[ \t]+[0-9]+[ \t]*(—|–|-|:|·|•|\|)[ \t]*.+$/iu', $line, $match) !== 1) {
            return null;
        }

        return self::SEPARATORS[$match[1]] ?? null;
    }

    /** @return array{recognized:int,unknown:int,ends_metadata:bool,dates:list<string>,author_labels:list<string>} */
    private function metadataFields(string $line): array
    {
        $labels = ['H1', 'Slug', 'Meta title', 'Meta description', 'Asked'];
        $recognized = 0;
        $unknown = 0;
        $dates = [];
        $authorLabels = [];
        $segments = preg_split('/[ \t]+·[ \t]+/u', $line) ?: [$line];
        foreach ($segments as $segment) {
            if (preg_match('/^([^:]{1,80}):[ \t]*(.*)$/u', $segment, $match) !== 1) {
                continue;
            }
            if (in_array(trim($match[1]), $labels, true)) {
                $recognized++;
                if (trim($match[1]) === 'Asked') {
                    foreach ($this->dateFormatMatches($match[2]) as $format) {
                        $dates[] = $format;
                    }
                }
            } elseif (($authorLabel = $this->questionAuthorLabelToken(trim($match[1]))) !== null) {
                $recognized++;
                $authorLabels[] = $authorLabel;
            } else {
                $unknown++;
            }
        }

        return ['recognized' => $recognized, 'unknown' => $unknown, 'ends_metadata' => false, 'dates' => $dates,
            'author_labels' => $authorLabels];
    }

    private function questionAuthorLabelToken(string $label): ?string
    {
        $normalized = mb_strtolower(preg_replace('/\s+/u', ' ', trim($label)) ?? '', 'UTF-8');

        return [
            'asked by' => 'ASKED_BY',
            'question author' => 'QUESTION_AUTHOR',
            'posted by' => 'POSTED_BY',
            'author' => 'AUTHOR',
            'user' => 'USER',
            'username' => 'USERNAME',
        ][$normalized] ?? null;
    }

    /** @return list<string> */
    private function dateFormatMatches(string $text): array
    {
        $matches = [];
        foreach (self::DATE_PATTERNS as $format => $pattern) {
            if (preg_match($pattern, trim($text)) === 1) {
                $matches[] = $format;
            }
        }

        return $matches;
    }

    private function terminalDateFormat(string $line): ?string
    {
        if (preg_match('/[ \t]+—[ \t]+([^—]+)$/u', $line, $match) !== 1) {
            return null;
        }
        foreach ($this->dateFormatMatches($match[1]) as $format) {
            return $format;
        }

        return null;
    }

    private function authorShape(string $source): string
    {
        $prefixed = str_starts_with($source, '@');
        $bare = $prefixed ? substr($source, 1) : $source;
        if (str_starts_with($bare, '@')) {
            return 'MALFORMED_PREFIX';
        }
        if (! $this->isBoundedDisplayLabel($bare)) {
            return 'NON_IDENTIFIER';
        }

        return $prefixed ? 'AT_PREFIXED_DISPLAY_LABEL' : 'BARE_DISPLAY_LABEL';
    }

    private function isBoundedDisplayLabel(string $label): bool
    {
        $label = trim($label);
        if ($label === '' || mb_strlen($label, 'UTF-8') > 255 || str_contains($label, '▲')
            || preg_match('/[\p{Cc}\p{Cf}]/u', $label) === 1
            || preg_match('/[\p{L}\p{N}]/u', $label) !== 1) {
            return false;
        }

        return preg_match('/^[\p{L}\p{M}\p{N}\p{P}\p{S}\p{Zs}]+$/u', $label) === 1;
    }

    private function increment(array &$counts, string $key, int $amount = 1): void
    {
        if ($amount > 0) {
            $counts[$key] = ($counts[$key] ?? 0) + $amount;
        }
    }

    /** @return list<string> */
    private function whitespaceClasses(string $line): array
    {
        $classes = [];
        foreach ([
            'SPACE' => ' ', 'TAB' => "\t", 'NBSP' => "\xC2\xA0", 'NARROW_NBSP' => "\xE2\x80\xAF",
        ] as $class => $character) {
            if (str_contains($line, $character)) {
                $classes[] = $class;
            }
        }

        return $classes;
    }
}
