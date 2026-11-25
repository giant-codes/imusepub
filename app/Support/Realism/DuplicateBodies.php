<?php

namespace App\Support\Realism;

use Illuminate\Support\Facades\DB;

/**
 * ONE definition of "duplicate body", shared by realism:verify and realism:archive:dedupe.
 *
 * These two commands must never disagree: verify is the contract, dedupe is the repair. They
 * previously diverged three ways — verify grouped on LOWER(TRIM(body)) while dedupe grouped on
 * the stored body_hash (so a NULL/stale hash hid groups), verify filtered on CHAR_LENGTH while
 * dedupe filtered on LENGTH (bytes, so multibyte bodies were included on one side only), and
 * dedupe's resume cursor excluded every group below it. Both now call in here.
 */
final class DuplicateBodies
{
    /** Bodies at or below this length are too templated to read as deliberate duplicates. */
    public const MIN_CHARS = 40;

    /** Canonical key — MySQL's own case-fold, so it matches regardless of client collation. */
    public static function key(): string
    {
        return 'MD5(LOWER(TRIM(body)))';
    }

    /** Scope fragment. Callers pass the SAME visibility flag as the command they serve. */
    public static function scope(bool $visible): string
    {
        return $visible ? 'removed_at IS NULL AND hidden_at IS NULL AND ' : '';
    }

    public static function base(string $table, bool $visible): string
    {
        return 'FROM '.$table.' WHERE '.self::scope($visible)
            .'body IS NOT NULL AND CHAR_LENGTH(TRIM(body)) > '.self::MIN_CHARS;
    }

    /**
     * Duplicate groups, optionally from an inclusive hash cursor.
     *
     * @return list<object{k:string,c:int}>
     */
    public static function groups(string $table, bool $visible, ?int $cursor = null): array
    {
        $key = self::key();
        $sql = 'SELECT '.$key.' k, COUNT(*) c '.self::base($table, $visible);
        $bind = [];
        if ($cursor !== null && $cursor > 0) {
            // The cursor is the first 7 hex chars of the key, as an integer.
            $sql .= ' AND CONV(SUBSTRING('.$key.', 1, 7), 16, 10) >= ?';
            $bind[] = $cursor;
        }
        $sql .= ' GROUP BY k HAVING c > 1 ORDER BY k';

        return DB::select($sql, $bind);
    }

    public static function countGroups(string $table, bool $visible): int
    {
        return count(self::groups($table, $visible));
    }

    /** Rows that must change for every group to collapse to a single row. */
    public static function rowsToChange(string $table, bool $visible, ?int $cursor = null): int
    {
        return (int) array_sum(array_map(fn ($g) => (int) $g->c - 1, self::groups($table, $visible, $cursor)));
    }
}
