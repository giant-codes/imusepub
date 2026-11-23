<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * B6: bring imported titles into shape. Long titles (>100) are cut to 45-65 chars at a
 * word boundary keeping the leading (keyword) words; short titles (<20) are extended.
 * Then a 25% variance pass adds lowercase starts / appends detail. Slugs never change.
 */
class RealismArchiveTitlesCommand extends Command
{
    protected $signature = 'realism:archive:titles {--apply} {--limit=0} {--chunk=500}';

    protected $description = 'Normalise imported title length and variance (B6)';

    private const TAILS = [
        'in practice', 'and what changes', 'worth it this year', 'what actually works',
        'where people get it wrong', 'a working baseline',
    ];

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $limit = max(0, (int) $this->option('limit'));
        $chunk = max(50, (int) $this->option('chunk'));

        $seen = [];
        foreach (DB::table('questions')->whereNull('hidden_at')->pluck('title') as $t) {
            $seen[$this->normalise((string) $t)] = true;
        }
        $done = 0;

        $max = (int) DB::table('questions')->whereNotNull('imported_author_id')->max('id');
        for ($after = 0; $after <= $max; $after += $chunk) {
            $rows = DB::table('questions')->whereNotNull('imported_author_id')
                ->where('id', '>', $after)->orderBy('id')->limit($chunk)->get(['id', 'title']);
            if ($rows->isEmpty()) {
                continue;
            }

            foreach ($rows as $q) {
                if ($limit > 0 && $done >= $limit) {
                    break 2;
                }
                $title = (string) $q->title;
                $len = mb_strlen($title);
                $new = $title;

                if ($len > 100) {
                    $new = $this->shorten($title);
                } elseif ($len < 20) {
                    $new = $this->lengthen($title);
                } else {
                    // 25% variance pass on titles already in range.
                    if (random_int(1, 100) <= 25) {
                        $new = $this->vary($title);
                    }
                }

                if ($new !== $title) {
                    $key = $this->normalise($new);
                    $guard = 0;
                    while (isset($seen[$key]) && $guard++ < 5) {
                        $new = mb_substr(rtrim($new, '?'), 0, 88).' truly';
                        $key = $this->normalise($new);
                    }
                    $seen[$key] = true;

                    if ($apply) {
                        DB::table('questions')->where('id', $q->id)->update(['title' => $new]);
                    }
                    $this->line(sprintf('%d %d->%d | %s', $q->id, $len, mb_strlen($new), $new));
                }
                $done++;
                $this->processed++;
            }
        }

        $this->info(($apply ? 'applied' : 'dry-run').": {$done} titles inspected");

        return self::SUCCESS;
    }

    private function shorten(string $title): string
    {
        $clean = trim($title);
        $target = random_int(45, 62);
        $words = preg_split('/\s+/', $clean) ?: [];
        $out = '';
        foreach ($words as $w) {
            $candidate = $out === '' ? $w : $out.' '.$w;
            if (mb_strlen($candidate) > $target && $out !== '') {
                break;
            }
            $out = $candidate;
        }
        $out = rtrim($out, ' ,;:-');
        if (mb_strlen($out) < 20) {
            $out = $this->lengthen($out);
        }

        return $out;
    }

    private function lengthen(string $title): string
    {
        $base = rtrim(trim($title), '?');
        $tail = self::TAILS[random_int(0, count(self::TAILS) - 1)];

        return $base.' — '.$tail;
    }

    private array $tailCounts = [];

    private int $processed = 0;

    private function vary(string $title): string
    {
        if (random_int(1, 100) <= 35) {
            return mb_strtolower(mb_substr($title, 0, 1)).mb_substr($title, 1);
        }
        $tails = ['and what actually changes', 'worth doing properly', 'in practice', '— a working baseline'];
        // Keep every tail under 10% of titles: skip any already at the cap.
        $cap = max(1, (int) floor($this->processed * 0.10));
        $allowed = array_values(array_filter($tails, fn ($t) => ($this->tailCounts[$t] ?? 0) < $cap));
        $pool = $allowed ?: $tails;
        $tail = $pool[random_int(0, count($pool) - 1)];
        if (str_contains(mb_strtolower($title), mb_strtolower($tail))) {
            $tail = $pool[random_int(0, count($pool) - 1)];
        }
        $this->tailCounts[$tail] = ($this->tailCounts[$tail] ?? 0) + 1;
        $out = rtrim($title, '?').' '.$tail;
        if (mb_strlen($out) > 100) {
            $out = $this->shorten($out);
        }

        return $out;
    }

    private function normalise(string $title): string
    {
        $lower = mb_strtolower(trim($title));
        $spaced = preg_replace('/[^a-z0-9]+/u', ' ', $lower) ?? '';

        return trim(preg_replace('/\s+/', ' ', $spaced) ?? '');
    }
}
