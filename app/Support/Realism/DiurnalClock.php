<?php

namespace App\Support\Realism;

use Illuminate\Support\Carbon;

/**
 * Produces a plausible "when did this activity happen" timestamp honouring the
 * configured diurnal curve and weekend factor, in the application timezone.
 */
final class DiurnalClock
{
    /**
     * A random moment inside the current local hour, weighted loosely by the hour's
     * activity level so a batch does not publish every child on the same minute.
     */
    public static function scatterWithinHour(Carbon $anchor): Carbon
    {
        $scale = self::hourWeight((int) $anchor->format('G'));
        // Busier hours cluster toward the middle of the hour, quiet hours scatter widely.
        $spread = $scale >= 70 ? Weighted::int(10, 50) : Weighted::int(2, 58);

        return $anchor->copy()->startOfHour()->addMinutes($spread)->addSeconds(Weighted::int(0, 59));
    }

    /**
     * Shift a timestamp forward onto a plausible local hour, applying the weekday
     * factor when the target lands on a weekend.
     */
    public static function applyCurve(Carbon $anchor): Carbon
    {
        $at = $anchor->copy();
        if ($at->isWeekend() && Weighted::chance(1 - (float) config('realism.weekend_factor', 0.55))) {
            $at = $at->addHours(Weighted::int(1, 4));
        }

        return $at;
    }

    public static function hourWeight(int $hour): int
    {
        $curve = (array) config('realism.diurnal', []);

        return (int) ($curve[$hour] ?? 60);
    }

    /** Split a total number of items across hours in proportion to the diurnal curve. */
    public static function batchSpreadMinutes(int $remaining): int
    {
        // Sibling gaps widen as the batch grows, so a fleet of items does not land together.
        return Weighted::int(2, 9) + (int) round($remaining * Weighted::fraction() * 1.5);
    }
}
