<?php

namespace App\Support;

/**
 * Hub priority weight for a question, derived from its title.
 *
 * Higher wins. Used only to float specific kinds of thread to the top of a topic hub
 * (e.g. the "how do you card X" how-tos and the "... carding method" threads that were
 * re-filed out of `tools`), before the usual rank_score ordering applies.
 *
 *   3  "how do you card ..." / "how to card ..." how-tos
 *   2  "... carding method" method threads
 *   1  reserved
 *   0  everything else
 *
 * Above those sits the most recent authored batch, which is meant to open the landing feed:
 *
 *   5  the newest batch (see tools/promote-activity-batch.php)
 *   4  any other recently promoted batch
 */
final class HubPriority
{
    public const HOW_TO_CARD = 3;
    public const METHOD = 2;
    /** A deliberately promoted fresh batch (see tools/promote-activity-batch.php). */
    public const BATCH = 4;
    /** The newest batch, which leads the landing feed outright while it is current. */
    public const PRIORITY = 5;

    public static function forTitle(?string $title): int
    {
        $t = trim((string) $title);
        if ($t === '') {
            return 0;
        }

        // "how do you card ..." / "how to card ..." / "how do i card ..." — the literal ask.
        if (preg_match('/^how\s+(?:do|to|can)\s+(?:i|you|we|u|one)\s+(?:actually\s+|really\s+|safely\s+|easily\s+)?card\b/i', $t) === 1) {
            return self::HOW_TO_CARD;
        }
        // Any other how-to that is about cards ("How do you check a card before using it?").
        if (preg_match('/^how\b.*\bcard\b/i', $t) === 1) {
            return self::HOW_TO_CARD;
        }
        if (stripos($t, 'carding method') !== false || stripos($t, 'cc to btc') !== false) {
            return self::METHOD;
        }

        return 0;
    }
}
