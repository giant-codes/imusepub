<?php

namespace App\Services;

/**
 * Composes unique, human meta descriptions from real content.
 *
 * Threads previously used `Str::limit($title, 160)`, so every description simply
 * repeated its own title. This service builds the description from the opening of
 * the question body and the opening clause of the top voted answer, trimmed to a
 * clean word boundary inside the snippet budget.
 *
 * Precedence for threads stays: `question_seo.meta_description` (CMS override)
 * first, then this composer. Callers keep the override check themselves.
 */
class SeoDescription
{
    /** Hard ceiling in characters; the SERP trims around here anyway. */
    public const LIMIT = 158;

    /** Anything composed shorter than this triggers the fallback chain. */
    public const FLOOR = 100;

    /** A tail sentence must be at least this long, and must not be a question. */
    private const MIN_TAIL = 40;

    /** How many sentences of an answer body to consider for the tail. */
    private const MAX_TAIL_SENTENCES = 4;

    /** Characters allowed for a single quoted thread title inside a hub description. */
    private const TITLE_BUDGET = 50;

    /** Last-resort suffix when every composed candidate stays under the floor. */
    private const THREAD_PADDING = 'Full thread on Dark Quora.';

    /**
     * Answer openers that read as filler. A tail starting with one of these is
     * skipped in favour of the next sentence, and dropped if nothing else remains.
     */
    private const GENERIC_TAIL_PREFIXES = [
        'that is how it works',
        'filed under',
        'it depends',
        'your mileage may vary',
        'that is the whole thing',
        'that is the point',
        'simple as that',
        'nothing more to it',
    ];

    /** A reply-page title excerpt shorter than this is not worth showing. */
    private const MIN_TITLE_EXCERPT = 25;

    /** Set when the last-resort pad was used; A2.1 measures how often that happens. */
    public static int $paddingUsed = 0;

    /** Last thread() intermediate lengths, for tooling. */
    public static array $lastSteps = [];

    /**
     * @param  object  $question  Question row (needs title, body).
     * @param  array<int, object>  $answers  Visible answers, highest voted first.
     * @param  array<int, string>  $tags  Topic names attached to the thread.
     */
    public function thread(object $question, array $answers = [], array $tags = []): string
    {
        $title = $this->plain((string) ($question->title ?? ''));
        $base = $this->cut($this->dropTitleEcho($this->plain((string) ($question->body ?? '')), $title), self::LIMIT);
        $tail = $this->tailFrom($answers, $base);
        $tagPhrase = $this->tagPhrase($tags);

        // Fallback chain, first candidate that reaches the floor wins. If none does,
        // keep the longest candidate so the tail and tag phrase are not thrown away.
        $out = $base;
        foreach ([[$base, $tail], [$base, $tagPhrase, $tail], [$base, $tagPhrase], [$base]] as $parts) {
            $candidate = $this->compose($parts);
            if (mb_strlen($candidate) > mb_strlen($out)) {
                $out = $candidate;
            }
            if (mb_strlen($candidate) >= self::FLOOR) {
                break;
            }
        }
        $out = $this->finish($out, self::LIMIT);

        // finish() can drop a dangling connector, which pushes the string back under
        // the floor. Re-check on the finished string, not before it.
        $padApplied = false;
        if (mb_strlen($out) < self::FLOOR) {
            $padded = $this->finish($this->compose([$out, self::THREAD_PADDING]), self::LIMIT);
            if (mb_strlen($padded) > mb_strlen($out)) {
                $out = $padded;
                $padApplied = true;
                self::$paddingUsed++;
            }
        }

        self::$lastSteps = [
            'body' => mb_strlen((string) ($question->body ?? '')),
            'base' => mb_strlen($base),
            'tail' => mb_strlen($tail),
            'tag' => mb_strlen($tagPhrase),
            'final' => mb_strlen($out),
            'pad' => $padApplied,
        ];

        return $out !== '' ? $out : $title;
    }

    /**
     * @param  array<int, string>  $titles  Highest engagement thread titles in the hub.
     */
    /**
     * @param  array<int, string>  $titles  Highest engagement thread titles in the hub.
     * @param  array<int, string>  $siblings  Other topic names, used when the hub is empty.
     */
    public function topic(string $name, int $count, array $titles, array $siblings = [], int $siblingTotal = 0): string
    {
        $label = $this->topicLabel($name);

        if ($count === 0) {
            // An empty hub would otherwise emit a bare name. Point at related topics,
            // sorted by name, and state how many are actually listed.
            $names = $this->plainAll($siblings);
            usort($names, static fn (string $a, string $b): int => strnatcasecmp($a, $b));
            $others = array_map($this->topicLabel(...), array_slice($names, 0, 5));

            if ($others === []) {
                return $this->finish($label.' has no discussions yet', self::LIMIT);
            }

            $listed = count($others);
            $phrase = $listed >= 3
                ? 'Browse '.$listed.' topics including '
                : 'Browse related topics including ';
            $out = $label.' has no discussions yet. '.$phrase.$this->list($others).'.';
            if (mb_strlen($out) < self::FLOOR) {
                $out .= ' Explore the full topic list for your next read.';
            }

            return $this->finish($out, self::LIMIT);
        }

        $head = $label.': '.number_format($count).' discussion'.($count === 1 ? '' : 's');

        $bits = [];
        foreach (array_slice($titles, 0, 2) as $title) {
            $title = $this->cut($this->plain((string) $title), self::TITLE_BUDGET);
            if ($title !== '') {
                $bits[] = $title;
            }
        }

        $out = $head.($bits === [] ? '' : ' — including '.$this->list($bits));
        if (mb_strlen($out) < self::FLOOR) {
            $out .= ' Browse the full hub for every thread.';
        }

        return $this->finish($out, self::LIMIT);
    }

    /** Capitalise a lowercase topic seed for use inside prose. */
    public function topicLabel(string $name): string
    {
        $name = $this->plain($name);
        if ($name === '') {
            return '';
        }

        return implode(' ', array_map(static function (string $word): string {
            if ($word === '' || preg_match('/\p{Lu}/u', $word) === 1) {
                return $word;
            }

            return mb_strtoupper(mb_substr($word, 0, 1)).mb_substr($word, 1);
        }, preg_split('/\s+/u', $name) ?: []));
    }

    /**
     * @param  array<int, string>  $topics  Topic names the member has contributed to.
     * @param  array{questions?: int, answers?: int, replies?: int}  $stats
     * @param  array<int, string>  $tags  Answer-side topics, used to reach the floor.
     */
    public function profile(object $author, array $topics, array $stats, array $tags = []): string
    {
        $name = $this->plain((string) ($author->username ?? 'Member'));

        $bits = [];
        foreach (['questions' => 'question', 'answers' => 'answer', 'replies' => 'reply'] as $key => $noun) {
            $value = (int) ($stats[$key] ?? 0);
            if ($value > 0) {
                $bits[] = number_format($value).' '.$this->plural($value, $noun);
            }
        }

        $head = $bits === [] ? $name : $name.' has posted '.$this->list($bits);
        $labels = array_slice($this->plainAll($topics), 0, 3);
        $bio = $this->cut($this->plain((string) ($author->bio ?? '')), 80);
        $body = $this->composeProfile($head, $labels, $bio);

        // Floor for thin profiles: widen to 3 topics + 2 tags, then pad with a stock line.
        if (mb_strlen($body) < self::FLOOR && $tags !== []) {
            foreach (array_slice($this->plainAll($tags), 0, 2) as $tag) {
                if (! in_array($tag, $labels, true)) {
                    $labels[] = $tag;
                }
            }
            $body = $this->composeProfile($head, array_slice($labels, 0, 5), $bio);
        }
        if (mb_strlen($body) < self::FLOOR) {
            foreach ([
                ' Browse their questions and answers for the detail.',
                ' Join the discussion and share your own.',
                ' Start with their most recent post.',
            ] as $pad) {
                if (mb_strlen($body) >= self::FLOOR) {
                    break;
                }
                $body .= $pad;
            }
        }

        return $this->finish($body, self::LIMIT) ?: $name;
    }

    /** @param array<int, string> $labels */
    private function composeProfile(string $head, array $labels, string $bio): string
    {
        $labels = array_map($this->topicLabel(...), $labels);
        $tail = $labels === [] ? '' : '. Mostly on '.$this->list($labels).'.';

        return $head.$tail.($bio !== '' ? ' '.ucfirst($bio) : '');
    }

    private function plural(int $value, string $noun): string
    {
        if ($value === 1) {
            return $noun;
        }

        return $noun === 'reply' ? 'replies' : $noun.'s';
    }

    /** Strip markup, entities and light markdown so the snippet reads as prose. */
    private function plain(string $value): string
    {
        $text = strip_tags($value);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = (string) preg_replace('/\*\*(.+?)\*\*/su', '$1', $text);
        $text = (string) preg_replace('/(?<![\w*])\*(?!\s)(.+?)(?<!\s)\*(?![\w*])/su', '$1', $text);
        $text = (string) preg_replace('/`([^`]+)`/u', '$1', $text);
        $text = (string) preg_replace('/^#{1,6}\s*/mu', '', $text);
        $text = (string) preg_replace('/\s+/u', ' ', $text);

        return trim($text);
    }

    /** @param array<int, string> $values */
    private function plainAll(array $values): array
    {
        $out = [];
        foreach ($values as $value) {
            $clean = $this->plain((string) $value);
            if ($clean !== '') {
                $out[] = $clean;
            }
        }

        return $out;
    }

    /** If the body opens by restating the title, skip the echo. */
    private function dropTitleEcho(string $body, string $title): string
    {
        if ($title === '' || $body === '') {
            return $body;
        }
        $head = mb_substr($body, 0, mb_strlen($title) + 4);
        if (mb_strtolower(trim($head, " .?!:-,;")) === mb_strtolower(trim($title, ' .?!:-,;'))) {
            $body = trim(mb_substr($body, mb_strlen($title)), " .?!:-,;");
        }

        return $body;
    }

    /**
     * First qualifying sentence across the answers, highest voted first.
     *
     * A candidate is rejected when it is shorter than MIN_TAIL, is itself a
     * question, or already appears in the body. Rejecting moves to the next
     * sentence, then to the next answer; returning '' drops the tail entirely.
     *
     * @param  array<int, object>  $answers
     */
    private function tailFrom(array $answers, string $base): string
    {
        foreach ($answers as $answer) {
            $text = $this->plain((string) ($answer->body ?? ''));
            $seen = 0;
            foreach ($this->sentences($text) as $sentence) {
                if (++$seen > self::MAX_TAIL_SENTENCES) {
                    break;
                }
                if (mb_strlen($sentence) < self::MIN_TAIL || str_ends_with($sentence, '?') || $this->isGenericTail($sentence)) {
                    continue;
                }
                // The base is already cut to the ceiling, so probe only its opening.
                if ($base !== '' && mb_strpos($base, mb_substr($sentence, 0, 30)) !== false) {
                    continue;
                }

                return $this->cut($sentence, self::LIMIT);
            }
        }

        return '';
    }

    /**
     * Title for a reply page: question first, then a short answer excerpt.
     *
     * The excerpt is dropped entirely when the opening sentence is filler or too
     * short to be worth the characters, and when the question title is already long.
     */
    public function replyTitle(string $questionTitle, string $answer): string
    {
        $questionTitle = trim($questionTitle);
        if ($questionTitle === '' || mb_strlen($questionTitle) > 55) {
            return $questionTitle;
        }
        $room = 60 - mb_strlen($questionTitle) - 3;
        if ($room < 10) {
            return $questionTitle;
        }

        $sentence = $this->firstSentence($answer);
        if ($sentence === '' || mb_strlen($sentence) < self::MIN_TITLE_EXCERPT || $this->isGenericTail($sentence)) {
            return $questionTitle;
        }

        $excerpt = $this->cut($sentence, min(40, $room));

        return $excerpt === '' ? $questionTitle : $questionTitle.' — '.$excerpt;
    }

    /** Opening sentence of a body, or '' when there is none. */
    private function firstSentence(string $text): string
    {
        return $this->sentences($this->plain($text))[0] ?? '';
    }

    /** True when a candidate sentence opens with known filler. */
    private function isGenericTail(string $sentence): bool
    {
        $needle = mb_strtolower(ltrim($sentence));
        foreach (self::GENERIC_TAIL_PREFIXES as $prefix) {
            if (str_starts_with($needle, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /** @return array<int, string> */
    private function sentences(string $text): array
    {
        if ($text === '') {
            return [];
        }

        return array_values(array_filter(
            array_map('trim', preg_split('/(?<=[.!?])\s+/u', $text) ?: []),
            static fn (string $s): bool => $s !== '',
        ));
    }

    /** @param array<int, string> $tags */
    private function tagPhrase(array $tags): string
    {
        $labels = array_map($this->topicLabel(...), array_slice($this->plainAll($tags), 0, 3));
        $labels = array_values(array_filter($labels, static fn (string $l): bool => $l !== ''));

        return $labels === [] ? '' : 'Filed under '.$this->list($labels).'.';
    }

    /**
     * Join parts, keeping the whole at or under the ceiling.
     * A part that would overflow is itself cut to the remaining room.
     *
     * @param  array<int, string>  $parts
     */
    private function compose(array $parts): string
    {
        $text = '';
        foreach ($parts as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            if ($text === '') {
                $text = $part;

                continue;
            }
            $room = self::LIMIT - mb_strlen($text) - 1;
            if ($room < 24) {
                break;
            }
            $text .= ' '.$this->cut($part, $room);
        }

        return $text;
    }

    /** Hard cut at a word boundary, tidied of dangling punctuation. */
    private function cut(string $text, int $limit): string
    {
        $text = trim($text);
        if ($text === '' || mb_strlen($text) <= $limit) {
            return rtrim($text, " ,;:-");
        }
        $slice = mb_substr($text, 0, $limit);
        if (! preg_match('/\s/u', $slice)) {
            return rtrim($slice, " ,;:-");
        }
        $slice = mb_substr($slice, 0, mb_strrpos($slice, ' '));

        return rtrim($slice, " ,;:-");
    }

    /** Join fragments, hard-cut the whole to the budget, ensure terminal punctuation. */
    private function finish(string $text, int $limit): string
    {
        $text = $this->cut($text, $limit);
        if ($text === '') {
            return '';
        }
        $text = rtrim($text, " ,;:-");
        $text = $this->dropDanglingStopword($text);

        return preg_match('/[.!?]$/u', $text) === 1 ? $text : $text.'.';
    }

    /** A cut can land on a bare connector ("... in a normal The"). Drop it. */
    private function dropDanglingStopword(string $text): string
    {
        $stop = ['the', 'a', 'an', 'and', 'or', 'but', 'in', 'on', 'of', 'to', 'for', 'with', 'at',
            'by', 'from', 'that', 'which', 'is', 'are', 'was', 'were', 'as', 'when', 'where', 'its'];

        $words = preg_split('/\s+/u', $text) ?: [];
        if (count($words) < 6) {
            return $text;
        }
        $last = mb_strtolower(rtrim((string) end($words), ".,;:!?"));
        if (! in_array($last, $stop, true)) {
            return $text;
        }
        array_pop($words);

        return rtrim(implode(' ', $words), " ,;:-");
    }

    /** @param array<int, string> $parts */
    private function join(array $parts): string
    {
        $parts = array_values(array_filter($parts, static fn (string $p): bool => trim($p) !== ''));

        return implode(' ', $parts);
    }

    /** @param array<int, string> $items */
    private function list(array $items): string
    {
        $items = array_values(array_filter($items, static fn (string $i): bool => trim($i) !== ''));
        if ($items === []) {
            return '';
        }
        if (count($items) === 1) {
            return $items[0];
        }
        $last = array_pop($items);

        return implode(', ', $items).' and '.$last;
    }
}
