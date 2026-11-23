<?php

namespace App\Services\Realism;

use Illuminate\Support\Facades\DB;

/**
 * Tiny key/value store backing the sitemap dirty flag and lightweight realism
 * bookkeeping. Safe to call before the table exists.
 */
class RealismState
{
    public function get(string $key, mixed $default = null): mixed
    {
        if (! $this->ready()) {
            return $default;
        }
        $row = DB::table('realism_state')->where('state_key', $key)->first();
        if (! $row || $row->state_value === null) {
            return $default;
        }

        return json_decode($row->state_value, true) ?? $default;
    }

    public function set(string $key, mixed $value): void
    {
        if (! $this->ready()) {
            return;
        }
        DB::table('realism_state')->updateOrInsert(
            ['state_key' => $key],
            ['state_value' => json_encode($value, JSON_THROW_ON_ERROR), 'updated_at' => now()],
        );
    }

    public function forget(string $key): void
    {
        if ($this->ready()) {
            DB::table('realism_state')->where('state_key', $key)->delete();
        }
    }

    /** Mark a sitemap child group as needing regeneration. */
    public function dirtySitemap(string $group = 'main'): void
    {
        $groups = (array) $this->get('sitemap_dirty', []);
        $groups[$group] = now()->toIso8601String();
        $this->set('sitemap_dirty', $groups);
    }

    /** @return array<string,string> group => marked-at */
    public function dirtySitemapGroups(): array
    {
        return (array) $this->get('sitemap_dirty', []);
    }

    public function clearSitemap(string $group): void
    {
        $groups = (array) $this->get('sitemap_dirty', []);
        unset($groups[$group]);
        $this->set('sitemap_dirty', $groups);
    }

    private function ready(): bool
    {
        static $ready = null;

        return $ready ??= \Illuminate\Support\Facades\Schema::hasTable('realism_state');
    }

    /** Record a seeded-answer authorship so rolling-window caps can be enforced. */
    public function recordSeed(int $userId, \Illuminate\Support\Carbon $at): void
    {
        if (! $this->ready()) {
            return;
        }
        $times = (array) $this->get('seed_times', []);
        $key = (string) $userId;
        $times[$key][] = $at->toIso8601String();
        $cut = now()->copy()->subDays(30);
        foreach ($times as $k => $list) {
            $kept = array_values(array_filter((array) $list, fn ($iso) => \Illuminate\Support\Carbon::parse($iso)->greaterThan($cut)));
            if ($kept === []) {
                unset($times[$k]);
            } else {
                $times[$k] = $kept;
            }
        }
        $this->set('seed_times', $times);
    }

    /**
     * Seeds received by each author inside the window ending at $at.
     *
     * @param  list<int>  $userIds
     * @return array<int,int>
     */
    public function seedCounts(array $userIds, \Illuminate\Support\Carbon $at, int $days): array
    {
        $times = (array) $this->get('seed_times', []);
        $from = $at->copy()->subDays($days);
        $out = [];
        foreach ($userIds as $id) {
            $list = (array) ($times[(string) $id] ?? []);
            $out[(int) $id] = count(array_filter($list, fn ($iso) => \Illuminate\Support\Carbon::parse($iso)->greaterThanOrEqualTo($from)));
        }

        return $out;
    }
}
