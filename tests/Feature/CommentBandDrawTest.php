<?php

namespace Tests\Feature;

use App\Services\Realism\ArchiveRetrofit;
use Tests\TestCase;

/**
 * 1.3: the comment band must average 1.3-1.8 over 1,000 draws, and target() must refuse a
 * table whose rows lack min/max rather than silently resolving to the count.
 */
final class CommentBandDrawTest extends TestCase
{
    public function test_comment_band_averages_in_range(): void
    {
        $svc = app(ArchiveRetrofit::class);
        $band = (array) config('realism.archive.comment_target_distribution');

        $sum = 0;
        $n = 1000;
        for ($i = 0; $i < $n; $i++) {
            $sum += $svc->target(30, $band);
        }
        $mean = $sum / $n;

        $this->assertGreaterThanOrEqual(1.3, $mean, 'comment band mean too low: '.$mean);
        $this->assertLessThanOrEqual(1.8, $mean, 'comment band mean too high: '.$mean);
    }

    public function test_target_rejects_a_band_without_min_max(): void
    {
        $svc = app(ArchiveRetrofit::class);
        $this->expectException(\InvalidArgumentException::class);
        $svc->target(10, [['<120' => 8]]);
    }
}
