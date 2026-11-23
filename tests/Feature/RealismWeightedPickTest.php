<?php

namespace Tests\Feature;

use App\Support\Realism\Weighted;
use Tests\TestCase;

/**
 * 10k draws must land within +/-25% relative of the configured band weights.
 */
final class RealismWeightedPickTest extends TestCase
{
    public function test_configured_bands_are_honoured_within_tolerance(): void
    {
        foreach (['answers_per_item', 'replies_per_answer', 'question_likes', 'answer_likes_band', 'orphan_likes'] as $key) {
            $band = (array) config('realism.'.$key);
            $this->assertNotEmpty($band, $key.' band missing');

            $total = array_sum(array_map('intval', array_keys($band)));
            $observed = [];
            $draws = 10000;

            for ($i = 0; $i < $draws; $i++) {
                $value = Weighted::pick($band);
                $observed[$value] = ($observed[$value] ?? 0) + 1;
            }

            foreach ($band as $weight => $value) {
                $expected = (int) $weight / $total;
                $actual = ($observed[$value] ?? 0) / $draws;
                $ratio = $expected > 0 ? $actual / $expected : 1;

                $this->assertGreaterThanOrEqual(
                    0.75,
                    $ratio,
                    sprintf('%s: value %s under-represented (expected %.3f, got %.3f)', $key, (string) $value, $expected, $actual)
                );
                $this->assertLessThanOrEqual(
                    1.25,
                    $ratio,
                    sprintf('%s: value %s over-represented (expected %.3f, got %.3f)', $key, (string) $value, $expected, $actual)
                );
            }
        }
    }
}
