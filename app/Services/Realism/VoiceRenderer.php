<?php

namespace App\Services\Realism;

use App\Support\Realism\Weighted;

/**
 * Turns a stored voice profile into plausible prose. Deterministic per (voice, seed)
 * yet visibly different between authors: sentence length, capitalization, terseness,
 * filler words, typos, contractions and closing-question habit all vary.
 */
class VoiceRenderer
{
    public function __construct(private PhraseLog $phrases) {}

    /** Build a voice profile once, then store it. */
    public function makeProfile(): array
    {
        $cfg = config('realism.voice');
        [$minWords, $maxWords] = $cfg['sentence_words'];
        $mid = (int) (($minWords + $maxWords) / 2);

        $fillers = (array) $cfg['filler_words'];
        shuffle($fillers);
        $pool = (array) $cfg['openers'];
        shuffle($pool);

        return [
            'sentence_min' => Weighted::int($minWords, $mid),
            'sentence_max' => Weighted::int($mid + 1, $maxWords),
            'caps' => Weighted::pick([70 => 'proper', 18 => 'lowercase', 12 => 'mixed'], 'proper'),
            'terseness' => round(Weighted::fraction(), 2),
            'fillers' => array_slice($fillers, 0, Weighted::int(2, 4)),
            'typo_rate' => round(Weighted::fraction() * (float) $cfg['typo_rate'][1], 4),
            'contractions' => Weighted::chance((float) $cfg['contractions_chance']),
            'closer_question' => Weighted::chance((float) $cfg['closers_question_chance']),
            'openers' => array_slice($pool, 0, Weighted::int(3, 6)),
            'seed' => Weighted::int(1, 999999),
        ];
    }

    /**
     * Render an answer body.
     *
     * @param  array<string,mixed>  $voice
     * @param  array{topic?:string,title?:string}  $ctx
     */
    public function renderAnswer(array $voice, array $ctx): string
    {
        $mix = config('realism.mix');
        $topic = $this->topic($ctx['topic'] ?? 'this');
        $title = $ctx['title'] ?? '';

        if (Weighted::chance($mix['one_liner_chance'])) {
            $text = $this->pickList(VoiceLibrary::oneLiners($topic, $title));
            if (Weighted::chance($mix['hedged_chance'])) {
                $text = $this->pickList(VoiceLibrary::hedges()).' '.$text;
            }

            return $this->applyVoice($this->ensureLength($text, $topic), $voice, 'answer');
        }

        $sentences = [];
        if (Weighted::chance($mix['hedged_chance'])) {
            $sentences[] = $this->pickList(VoiceLibrary::hedges());
        }
        $sentences[] = $this->pickList(VoiceLibrary::openers($topic));
        $sentences[] = $this->pickList(VoiceLibrary::cores($topic, $title));

        $target = Weighted::int(2, 4) + (($voice['terseness'] ?? 0) < 0.5 ? 1 : 0);
        while (count($sentences) < $target) {
            $sentences[] = $this->pickList(VoiceLibrary::details($topic));
        }
        if (Weighted::chance(0.5)) {
            $sentences[] = $this->pickList(VoiceLibrary::closers($topic));
        }
        if ($voice['closer_question'] ?? false) {
            $sentences[] = $this->pickList(VoiceLibrary::questions($topic));
        }

        $text = $this->ensureLength(implode(' ', $sentences), $topic);
        $text = $this->maybeMarketplace($text, $topic);

        return $this->applyVoice($text, $voice, 'answer');
    }

    /**
     * Render a short reply (comment) body.
     *
     * @param  array<string,mixed>  $voice
     */
    public function renderReply(array $voice, array $ctx): string
    {
        $topic = $this->topic($ctx['topic'] ?? 'this');
        $text = $this->pickList(VoiceLibrary::replies($topic));
        if (Weighted::chance(0.4)) {
            $text .= ' '.$this->pickList(VoiceLibrary::replyTails($topic));
        }

        return $this->applyVoice($text, $voice, 'reply');
    }

    /** Re-style an admin-supplied string into an author's voice (caps, typos, fillers). */
    public function soften(string $text, array $voice, string $kind = 'answer'): string
    {
        return $this->applyVoice($text, $voice, $kind);
    }

    /**
     * A reply that corrects an earlier answer.
     *
     * @param  array<string,mixed>  $voice
     */
    public function renderCorrection(array $voice, string $topic): string
    {
        return $this->applyVoice($this->pickList(VoiceLibrary::corrections($this->topic($topic))), $voice, 'reply');
    }

    /**
     * Generate a human-ish profile bio for an author with no stored bio.
     *
     * @param  list<string>  $affinityNames
     */
    public function renderBio(array $voice, array $affinityNames): string
    {
        $topics = array_values(array_filter($affinityNames));
        $focus = $topics === [] ? 'this stuff' : implode(' and ', array_slice($topics, 0, 2));
        $leads = [
            'Mostly lurking around '.$focus.', asking when something breaks.',
            'Runs a small setup, spends too long on '.$focus.'.',
            'Been at '.$focus.' a while, still learning every week.',
            'Careful with '.$focus.', casual about everything else.',
            'Reads more than posts, but '.$focus.' gets a reply out of me.',
        ];

        return $this->applyVoice($this->pickList($leads), $voice, 'bio');
    }

    // -- styling --------------------------------------------------------

    private function applyVoice(string $text, array $voice, string $kind): string
    {
        $text = trim(preg_replace('/\s+/', ' ', $text) ?? $text);

        if (($voice['contractions'] ?? true) === false) {
            $text = str_replace(["don't", "doesn't", "it's", "that's"], ['do not', 'does not', 'it is', 'that is'], $text);
        }

        $sentences = $this->splitSentences($text);
        $styled = [];
        foreach ($sentences as $i => $sentence) {
            if ($i > 0 && Weighted::chance(0.18) && ! empty($voice['fillers'])) {
                $sentence = $this->pickList($voice['fillers']).', '.$this->lowerFirst($sentence);
            }
            $styled[] = $this->capitalize($sentence, (string) ($voice['caps'] ?? 'proper'));
        }
        $text = implode(' ', $styled);
        $text = $this->applyTypos($text, (float) ($voice['typo_rate'] ?? 0.0));

        if ($kind !== 'bio' && ($voice['closer_question'] ?? false) && ! str_ends_with($text, '?') && Weighted::chance(0.5)) {
            $text = rtrim($text, '.').'?';
        }

        return trim($text);
    }

    private function capitalize(string $sentence, string $style): string
    {
        $sentence = trim($sentence, " \t");
        if ($sentence === '') {
            return $sentence;
        }
        if ($style === 'lowercase' || ($style === 'mixed' && Weighted::chance(0.5))) {
            return $this->lowerFirst($sentence);
        }

        return mb_strtoupper(mb_substr($sentence, 0, 1)).mb_substr($sentence, 1);
    }

    private function lowerFirst(string $s): string
    {
        $s = trim($s);
        if ($s === '' || preg_match('/^[A-Z]{2,}/', $s)) {
            return $s;
        }

        return mb_strtolower(mb_substr($s, 0, 1)).mb_substr($s, 1);
    }

    private function applyTypos(string $text, float $rate): string
    {
        if ($rate <= 0.0) {
            return $text;
        }
        $words = explode(' ', $text);
        foreach ($words as $i => $word) {
            $clean = preg_replace('/[^A-Za-z]/', '', $word) ?? '';
            if (strlen($clean) < 4 || ! Weighted::chance($rate)) {
                continue;
            }
            $words[$i] = $this->typo($word);
        }

        return implode(' ', $words);
    }

    private function typo(string $word): string
    {
        $mode = Weighted::int(0, 2);
        if ($mode === 0 && strlen($word) > 4) {
            $pos = Weighted::int(1, strlen($word) - 2);

            return substr($word, 0, $pos).$word[$pos].substr($word, $pos);
        }
        if ($mode === 1 && strlen($word) > 4) {
            $pos = Weighted::int(1, strlen($word) - 3);
            $chars = str_split($word);
            [$chars[$pos], $chars[$pos + 1]] = [$chars[$pos + 1], $chars[$pos]];

            return implode('', $chars);
        }

        return $word;
    }

    // -- helpers --------------------------------------------------------

    private function ensureLength(string $text, string $topic): string
    {
        $min = (int) config('realism.body.min_length', 120);
        $guard = 0;
        while (mb_strlen($text) < $min && $guard++ < 6) {
            $text .= ' '.$this->pickList(VoiceLibrary::details($topic));
        }

        return $text;
    }

    private function maybeMarketplace(string $text, string $topic): string
    {
        $cfg = config('realism.marketplace_link');
        $chance = (float) ($cfg['chance_per_answer'] ?? (1 / max(1, (int) $cfg['max_per_answers'])));
        if (! Weighted::chance($chance)) {
            return $text;
        }
        $anchor = $this->pickList((array) $cfg['anchors']);
        $sentences = $this->splitSentences($text);
        if (count($sentences) < 2) {
            return $text.' '.$anchor.' '.$cfg['url'];
        }
        $at = Weighted::int(1, count($sentences) - 1);
        $sentences[$at] = rtrim($sentences[$at], '. ').'. '.$anchor.' '.$cfg['url'];

        return implode(' ', $sentences);
    }

    private function topic(string $topic): string
    {
        $topic = trim($topic);

        return $topic === '' ? 'this' : mb_strtolower($topic);
    }

    /** @return list<string> */
    private function splitSentences(string $text): array
    {
        $parts = preg_split('/(?<=[.!?])\s+/', trim($text)) ?: [];

        return array_values(array_filter(array_map('trim', $parts), fn ($s) => $s !== ''));
    }

    private function pickList(array $list): string
    {
        return (string) ($list[Weighted::int(0, count($list) - 1)] ?? '');
    }
}
