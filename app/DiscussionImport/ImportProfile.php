<?php

namespace App\DiscussionImport;

use JsonException;

final class ImportProfile
{
    public const VERSION = '4.0.0';

    private const QUESTION_AUTHOR_LABELS = ['Asked by', 'Question author', 'Posted by', 'Author', 'User', 'Username'];

    private const REQUIRED_PATTERNS = [
        'question_start', 'question_end', 'answer_start', 'answer_end',
        'reply_start', 'reply_end', 'author_name', 'author_id', 'date',
        'triangle_counter', 'title_start', 'title_end', 'body_start', 'body_end',
    ];

    private function __construct(public readonly array $settings, public readonly string $hash) {}

    public static function fromJson(string $json): self
    {
        try {
            $settings = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new ImportFormatException('E_PROFILE_JSON');
        }
        if (! is_array($settings) || ($settings['profile_version'] ?? null) !== 4) {
            throw new ImportFormatException('E_PROFILE_VERSION');
        }
        if (($settings['counter_semantics'] ?? null) !== 'historical_answer_like_baseline') {
            throw new ImportFormatException('E_PROFILE_COUNTER_SEMANTICS');
        }
        if (($settings['date_precision_policy'] ?? null) !== 'preserve_source_precision'
            || ($settings['timezone_basis'] ?? null) !== 'explicit_export_metadata') {
            throw new ImportFormatException('E_PROFILE_DATE_POLICY');
        }
        if (($settings['reply_parent_policy'] ?? null) !== 'direct_answer'
            || ($settings['author_display_policy'] ?? null) !== 'prefix_at_for_display_only') {
            throw new ImportFormatException('E_PROFILE_IMPORT_RULE');
        }
        if (($settings['unknown_author_policy'] ?? null) !== 'nullable_with_display_fallback'
            || ($settings['unknown_author_display'] ?? null) !== '@unknown') {
            throw new ImportFormatException('E_PROFILE_UNKNOWN_AUTHOR');
        }
        if (($settings['question_author_field_labels'] ?? null) !== self::QUESTION_AUTHOR_LABELS) {
            throw new ImportFormatException('E_PROFILE_QUESTION_AUTHOR_LABELS');
        }
        if (($settings['profile_kind'] ?? null) === 'structural_question_units') {
            $required = [
                'structural_parser_version' => ProvisionalTextParser::VERSION,
                'title_policy' => 'h1_when_present_else_boundary_text',
                'boundary_label_policy' => 'private_provenance',
                'question_metadata_policy' => 'bounded_fields_in_anchored_prelude_private',
                'answer_header_extra_policy' => 'proven_header_ancillary_private',
                'body_policy' => 'preserve_visible_body_text',
                'encoding_policy' => 'lossless_supported_unicode',
            ];
            foreach ($required as $name => $expected) {
                if (($settings[$name] ?? null) !== $expected) { throw new ImportFormatException('E_PROFILE_STRUCTURAL_POLICY'); }
            }
            return new self($settings, hash('sha256', self::canonicalJson($settings)));
        }
        if (($settings['encoding'] ?? null) !== 'UTF-8') {
            throw new ImportFormatException('E_PROFILE_ENCODING');
        }
        if (! is_string($settings['timezone'] ?? null) || ! in_array($settings['timezone'], timezone_identifiers_list(), true)) {
            throw new ImportFormatException('E_PROFILE_TIMEZONE');
        }
        if (! is_array($settings['date_formats'] ?? null) || $settings['date_formats'] === []) {
            throw new ImportFormatException('E_PROFILE_DATE_FORMATS');
        }
        foreach ($settings['date_formats'] as $format) {
            if (! is_string($format) || $format === '' || strlen($format) > 80) {
                throw new ImportFormatException('E_PROFILE_DATE_FORMAT');
            }
        }
        if (! is_array($settings['patterns'] ?? null)) {
            throw new ImportFormatException('E_PROFILE_PATTERNS');
        }
        foreach (self::REQUIRED_PATTERNS as $name) {
            $pattern = $settings['patterns'][$name] ?? null;
            if (! is_string($pattern) || strlen($pattern) > 500 || @preg_match($pattern, '') === false) {
                throw new ImportFormatException('E_PROFILE_PATTERN_'.$name);
            }
            if (! self::isAnchored($pattern)) {
                throw new ImportFormatException('E_PROFILE_PATTERN_UNANCHORED');
            }
        }
        foreach (['question_start', 'answer_start', 'reply_start'] as $name) {
            if (! str_contains($settings['patterns'][$name], '?P<id>') && ! str_contains($settings['patterns'][$name], '?<id>')) {
                throw new ImportFormatException('E_PROFILE_ID_CAPTURE');
            }
        }
        if (! str_contains($settings['patterns']['reply_start'], '?P<parent>') && ! str_contains($settings['patterns']['reply_start'], '?<parent>')) {
            throw new ImportFormatException('E_PROFILE_PARENT_CAPTURE');
        }
        foreach (['author_name' => 'value', 'author_id' => 'value', 'date' => 'value', 'triangle_counter' => 'value'] as $name => $capture) {
            if (! str_contains($settings['patterns'][$name], '?P<'.$capture.'>') && ! str_contains($settings['patterns'][$name], '?<'.$capture.'>')) {
                throw new ImportFormatException('E_PROFILE_VALUE_CAPTURE');
            }
        }

        return new self($settings, hash('sha256', self::canonicalJson($settings)));
    }

    public function pattern(string $name): string
    {
        return $this->settings['patterns'][$name];
    }

    public function timezone(): string
    {
        return $this->settings['timezone'];
    }

    public function counterSemantics(): string
    {
        return $this->settings['counter_semantics'];
    }

    public function dateFormats(): array
    {
        return $this->settings['date_formats'];
    }

    public function questionAuthorFieldLabels(): array
    {
        return self::QUESTION_AUTHOR_LABELS;
    }

    public function unknownAuthorDisplay(): string
    {
        return $this->settings['unknown_author_display'];
    }

    private static function canonicalJson(array $value): string
    {
        ksort($value);
        foreach ($value as &$item) {
            if (is_array($item) && ! array_is_list($item)) {
                $item = json_decode(self::canonicalJson($item), true, 64, JSON_THROW_ON_ERROR);
            }
        }

        return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    private static function isAnchored(string $pattern): bool
    {
        $delimiter = $pattern[0] ?? '';
        $end = strrpos($pattern, $delimiter);
        if ($delimiter === '' || $end === 0) {
            return false;
        }
        $body = substr($pattern, 1, $end - 1);

        return (str_starts_with($body, '^') || str_starts_with($body, '\\A'))
            && (str_ends_with($body, '$') || str_ends_with($body, '\\z'));
    }
}
