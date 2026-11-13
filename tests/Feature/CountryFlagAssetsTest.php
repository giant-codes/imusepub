<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Country codes displayed for members must resolve to bundled flag artwork. */
final class CountryFlagAssetsTest extends TestCase
{
    /** Codes intentionally stored for legacy or genuinely unknown locations. */
    private const UNKNOWN_COUNTRY_CODES = ['XX'];

    public function test_every_distinct_member_country_has_a_local_flag_asset(): void
    {
        $codes = DB::table('users as u')
            ->join('user_profile_details as p', 'p.user_id', '=', 'u.id')
            ->whereNotNull('p.country_code')
            ->where('p.country_code', '<>', '')
            ->distinct()
            ->orderBy('p.country_code')
            ->pluck('p.country_code');

        $missing = [];

        foreach ($codes as $rawCode) {
            $code = strtoupper(trim((string) $rawCode));

            if (in_array($code, self::UNKNOWN_COUNTRY_CODES, true)) {
                continue;
            }

            if (! is_file(public_path('assets/img/country-flags/'.strtolower($code).'.svg'))) {
                $missing[] = $code;
            }
        }

        $this->assertSame([], $missing, 'Every member country code must have a bundled SVG flag.');
    }
}
