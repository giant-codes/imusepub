<?php

namespace App\Services\Realism;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Remembers the exact strings the realism layer has written so a duplicate answer
 * or reply cannot appear inside the rolling window of the last N published items.
 */
class PhraseLog
{
    /** @var array<string,bool> in-request memo of hashes already claimed */
    private array $claimed = [];

    public function isDuplicate(string $kind, string $body): bool
    {
        $hash = self::hash($body);
        if (isset($this->claimed[$kind.':'.$hash])) {
            return true;
        }
        if (! Schema::hasTable('realism_phrase_log')) {
            return false;
        }

        $window = max(1, (int) config('realism.duplicate_window_items', 50));
        $floor = (int) DB::table('realism_phrase_log')->max('id') - ($window * 3);
        // Compare against the most recent window of rows for this kind.
        $recent = DB::table('realism_phrase_log')
            ->where('kind', $kind)
            ->where('id', '>', max(0, $floor))
            ->orderByDesc('id')
            ->limit(max(50, $window * 4))
            ->pluck('hash')
            ->all();

        return in_array($hash, $recent, true);
    }

    public function remember(string $kind, string $body, ?int $contentId = null): void
    {
        $hash = self::hash($body);
        $this->claimed[$kind.':'.$hash] = true;
        if (! Schema::hasTable('realism_phrase_log')) {
            return;
        }
        DB::table('realism_phrase_log')->insertOrIgnore([
            'kind' => $kind,
            'hash' => $hash,
            'content_id' => $contentId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public static function hash(string $body): string
    {
        return hash('sha256', mb_strtolower(trim(preg_replace('/\s+/', ' ', $body) ?? $body)));
    }

    /** Drop rows older than the retention floor. Returns rows deleted. */
    public function prune(?int $keep = null): int
    {
        if (! Schema::hasTable('realism_phrase_log')) {
            return 0;
        }
        $keep = max(1, $keep ?? (int) config('realism.phrase_log_keep', 2000));
        $max = (int) DB::table('realism_phrase_log')->max('id');
        if ($max <= $keep) {
            return 0;
        }

        return DB::table('realism_phrase_log')->where('id', '<=', $max - $keep)->delete();
    }
}
