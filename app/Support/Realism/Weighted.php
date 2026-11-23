<?php

namespace App\Support\Realism;

/**
 * Weighted random helpers. Every config "rate" is a `weight => value` table so the
 * shape of a distribution is editable without touching code.
 */
final class Weighted
{
    /**
     * Pick a value from a `weight => value` table. Values may be scalars or arrays.
     *
     * @param  array<int|string, mixed>  $table
     */
    public static function pick(array $table, mixed $fallback = null): mixed
    {
        // Keys are the weights, values are the outcomes.
        $total = array_sum(array_map('intval', array_keys($table)));
        if ($total <= 0) {
            return $fallback;
        }

        $roll = random_int(1, $total);
        $running = 0;
        foreach ($table as $weight => $value) {
            $running += (int) $weight;
            if ($roll <= $running) {
                return $value;
            }
        }

        return array_last($table) ?? $fallback;
    }

    /** True with probability $chance (0..1). */
    public static function chance(float $chance): bool
    {
        if ($chance <= 0.0) {
            return false;
        }
        if ($chance >= 1.0) {
            return true;
        }

        return (random_int(0, 999) / 1000) < $chance;
    }

    /** Uniform float in [0,1). */
    public static function fraction(): float
    {
        return random_int(0, 9999) / 10000;
    }

    /** Uniform int in [$min,$max] inclusive. */
    public static function int(int $min, int $max): int
    {
        return $max <= $min ? $min : random_int($min, $max);
    }

    /**
     * Pick an index from a plain list of [weight, value] pairs, returning the value.
     *
     * @param  list<array{0:int|float, 1:mixed}>  $pairs
     */
    public static function pickPairs(array $pairs): mixed
    {
        $table = [];
        foreach ($pairs as [$weight, $value]) {
            $table[(int) round($weight * 1000)] = $value;
        }

        return self::pick($table);
    }
}
