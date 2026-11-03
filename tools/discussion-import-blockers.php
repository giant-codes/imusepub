<?php

declare(strict_types=1);

require dirname(__DIR__).'/vendor/autoload.php';
ini_set('display_errors', '0'); ini_set('log_errors', '0');
set_error_handler(static function (): never { throw new RuntimeException('E_OFFLINE_WARNING'); });
try {
    $state = realpath((string) ($argv[1] ?? ''));
    $allowed = str_replace('\\', '/', (string) getenv('LOCALAPPDATA')).'/QuesviImportPrivate/';
    if ($state === false || ! str_starts_with(strtolower(str_replace('\\', '/', $state).'/'), strtolower($allowed))) {
        throw new RuntimeException('E_PRIVATE_STATE_BOUNDARY');
    }
    $key = file_get_contents($state.'/private.key');
    $decrypt = static function (string $path) use ($key): array {
        $encrypted = file_get_contents($path);
        $plain = openssl_decrypt(substr($encrypted, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA,
            substr($encrypted, 0, 12), substr($encrypted, 12, 16), 'QuesviImportPrivate:v2');
        $decoded = $plain === false ? false : unserialize($plain, ['allowed_classes' => false]);
        if (! is_array($decoded)) { throw new RuntimeException('E_PRIVATE_STATE_AUTHENTICATION'); }
        return $decoded;
    };
    $manifest = $decrypt($state.'/unit-validation.enc');
    $report = (new App\DiscussionImport\EligibilityBlockerReport())->aggregate(array_values($manifest['units']));
    $shapes = [];
    $increment = static function (string $token, string $unitId) use (&$shapes): void { $shapes[$token][$unitId] = true; };
    $scan = json_decode(file_get_contents($state.'/scan-state.json'), true, 64, JSON_THROW_ON_ERROR);
    foreach ($scan['files'] as $fileKey => $saved) {
        if (basename($saved['payload']) !== $saved['payload']) { throw new RuntimeException('E_PRIVATE_STATE_BOUNDARY'); }
        $payload = $decrypt($state.'/'.$saved['payload']);
        foreach ($payload['analysis']['units'] as $index => $unit) {
            $id = hash('sha256', $fileKey.'|'.$index);
            $title = $unit['title_source'] ?? null;
            $h1 = $unit['metadata']['H1'][0]['raw'] ?? null;
            $slug = $unit['metadata']['Slug'][0]['raw'] ?? null;
            if (is_string($h1)) { $increment('QUESTION_HAS_H1_FIELD', $id); }
            if (is_string($title) && is_string($slug) && trim($title) === trim($slug)) { $increment('QUESTION_HEADER_EQUALS_SLUG', $id); }
            if (is_string($title) && is_string($h1) && trim($title) !== trim($h1)) { $increment('QUESTION_H1_DIFFERS_FROM_HEADER', $id); }
            $metaLines = [];
            foreach ($unit['metadata'] ?? [] as $entries) foreach ($entries as $entry) $metaLines[$entry['line']] = true;
            foreach ($unit['unknown_metadata'] ?? [] as $entry) {
                $token = isset($metaLines[$entry['line']]) ? 'UNKNOWN_FIELD_SAME_LINE_AS_APPROVED_METADATA' : 'UNKNOWN_FIELD_STANDALONE';
                $increment($token, $id);
                $fixed = match (mb_strtolower(trim($entry['key']), 'UTF-8')) {
                    'question', 'question text', 'question body', 'body', 'text', 'q' => 'UNKNOWN_FIELD_EXPLICIT_CONTENT_LABEL',
                    'tags', 'topics', 'topic', 'category', 'categories' => 'UNKNOWN_FIELD_TAXONOMY_LABEL',
                    'url', 'source', 'link', 'reference' => 'UNKNOWN_FIELD_REFERENCE_LABEL',
                    default => 'UNKNOWN_FIELD_OUTSIDE_FIXED_VOCABULARY',
                };
                $increment($fixed, $id);
                $decorated = preg_replace('/^(?:[-*][ \t]+|#{1,6}[ \t]+)?(?:\*\*)?(.+?)(?:\*\*)?$/u', '$1', trim($entry['key']));
                if (is_string($decorated) && in_array(strtolower(trim($decorated, '* ')), ['h1','slug','meta title','meta description','asked'], true)) {
                    $increment('UNKNOWN_FIELD_DECORATED_APPROVED_LABEL', $id);
                }
            }
            foreach ($unit['answers'] as $answer) {
                foreach ($answer['unknown_header'] ?? [] as $segment) {
                    $token = preg_match('/^(?:Date|Answered|Posted|Published):[ \t]*.+$/iu', $segment) === 1
                        ? 'ANSWER_HEADER_FIXED_DATE_LABEL' : (preg_match('/^[^:]+:[ \t]*.+$/u', $segment) === 1
                        ? 'ANSWER_HEADER_UNFAMILIAR_KEY_VALUE' : 'ANSWER_HEADER_UNCLASSIFIED_SEGMENT');
                    $increment($token, $id);
                    $plain = trim($segment, " *`[]()");
                    if ((new App\DiscussionImport\ProvisionalTextParser())->calendarDate($plain)['status'] === 'calendar_valid') {
                        $increment('ANSWER_HEADER_DECORATED_CALENDAR_DATE', $id);
                    } elseif (preg_match('/^(?:[0-9]+[ \t]+(?:replies|comments|words)|(?:Replies|Comments|Words):[ \t]*[0-9]+)$/iu', $segment) === 1) {
                        $increment('ANSWER_HEADER_ANCILLARY_COUNT_LABEL', $id);
                    } elseif (preg_match('/^[0-9]{4}[-\/][0-9]{2}[-\/][0-9]{2}[T ][0-9]{2}:[0-9]{2}/', $segment) === 1) {
                        $increment('ANSWER_HEADER_TIMESTAMP_SHAPE', $id);
                    } elseif (trim($segment) === '') {
                        $increment('ANSWER_HEADER_EMPTY_SEGMENT', $id);
                    } else { $increment('ANSWER_HEADER_OPAQUE_ANCILLARY_OR_REQUIRED', $id); }
                }
                if (($answer['date']['status'] ?? null) !== 'calendar_valid') {
                    $increment('ANSWER_DATE_NOT_RECOGNIZED_IN_HEADER', $id);
                }
            }
        }
    }
    $report['structural_families_distinct_units'] = array_map('count', $shapes);
    $report['database_access'] = false;
    echo json_encode($report, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable) { echo '{"status":"failed","code":"E_BLOCKER_REPORT_FAILED","database_access":false}'.PHP_EOL; exit(1); }
finally { restore_error_handler(); }
