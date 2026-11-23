<?php

namespace App\Services\Realism;

/**
 * Sentence pools the voice renderer draws from. Placeholders:
 *   {t} => the item's topic word, lowercased
 *   {T} => the item's topic word, capitalised
 */
final class VoiceLibrary
{
    /** @return list<string> */
    public static function oneLiners(string $topic, string $title): array
    {
        return self::fill([
            'Same experience here with {t}.',
            'It depends entirely on {t}, honestly.',
            '{T} is the only part that matters here.',
            'Yeah, {t} changes everything on this.',
            'I would not overthink {t}.',
            'Short answer: no, not with {t} like that.',
            'This matches what I see with {t}.',
            'Bit of a stretch, but close.',
            'Two attempts and you are done with {t}.',
            'Works fine, but {t} has to be right first.',
        ], $topic);
    }

    /** @return list<string> */
    public static function hedges(): array
    {
        return [
            'Not sure but',
            'Could be wrong here,',
            'From memory,',
            'Take this with a pinch of salt,',
            'Dunno about everyone else,',
            'Might be off,',
        ];
    }

    /** @return list<string> */
    public static function openers(string $topic): array
    {
        return self::fill([
            'This comes up a lot with {t}.',
            'I have run into {t} enough times to have a routine for it.',
            'Most of what people say about {t} is out of date.',
            'The {t} side is where this usually goes wrong.',
            'Honestly, {t} is less of a problem than the process around it.',
            'First thing to say about {t}: it is situational.',
            'There is a clean way to handle {t} and a messy one.',
        ], $topic);
    }

    /** @return list<string> */
    public static function cores(string $topic, string $title): array
    {
        return self::fill([
            'What actually decides it is {t}, not whatever the listing claims.',
            'If {t} is wrong you are just guessing and burning attempts.',
            'The people who get burned skip {t} and hope for the best.',
            'Treat {t} as a property that changes, not a fixed fact.',
            'Nine times out of ten the issue is {t} being stale.',
            'Good result here needs {t} checked in the right order.',
        ], $topic);
    }

    /** @return list<string> */
    public static function details(string $topic): array
    {
        return self::fill([
            'Old notes still have value if you recheck rather than trust them.',
            'Do one clean run, log the result, then stop.',
            'Keep a baseline setup you can rebuild in an hour.',
            'The merchant side changes quietly, so date your notes.',
            'Cross-border makes {t} worse, so plan for that.',
            'Nothing exotic, just {t} done in a sensible order.',
            'If it feels fiddly you are overcomplicating it.',
            'Small batches beat one huge run every time.',
            'Two weeks of patience saves a lot of guessing.',
        ], $topic);
    }

    /** @return list<string> */
    public static function closers(string $topic): array
    {
        return self::fill([
            'That has held for me so far.',
            'Caveat: it stops working the moment the logic changes.',
            'Beyond that there is not much to it.',
            'YMMV depending on where it is being used.',
            'Worth doing properly the first time.',
        ], $topic);
    }

    /** @return list<string> */
    public static function questions(string $topic): array
    {
        return self::fill([
            'What does {t} look like on your side?',
            'How are you handling {t} currently?',
            'Anyone else seeing {t} drift lately?',
            'Is {t} even worth it where you are?',
        ], $topic);
    }

    /** @return list<string> */
    public static function replies(string $topic): array
    {
        return self::fill([
            'This is right.',
            'Yeah, matches my notes.',
            'Sort of, but {t} is the part people skip.',
            'Not quite what I meant, but close.',
            'Fair, had not thought about {t} that way.',
            'Good point on {t}.',
            'Confirmed here too.',
            'Small fix, you mean {t} rather than the other bit.',
            'That is the short version of what I was trying to say.',
            'Agreed, and it compounds over a batch.',
        ], $topic);
    }

    /** @return list<string> */
    public static function replyTails(string $topic): array
    {
        return self::fill([
            'Plan for {t} or you will re-do it.',
            'Keep a clean baseline and you are fine.',
            'Two attempts is enough, past that you are scoring yourself out.',
            'Date your results or they blur together.',
            'Cross-border just amplifies it.',
        ], $topic);
    }

    /** @return list<string> */
    public static function corrections(string $topic): array
    {
        return self::fill([
            'Careful, that is not quite right. {T} is the deciding factor, not the other part.',
            'Almost, but you have the order backwards. Check {t} first, then the rest.',
            'Minor correction: {t} applies here but not the way most people assume.',
        ], $topic);
    }

    /**
     * @param  list<string>  $lines
     * @return list<string>
     */
    private static function fill(array $lines, string $topic): array
    {
        return array_map(
            fn (string $line): string => str_replace(['{t}', '{T}'], [$topic, ucfirst($topic)], $line),
            $lines,
        );
    }
}
