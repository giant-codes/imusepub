<?php

namespace App\Support;

class CountryCatalog
{
    /** ISO 3166-1 alpha-2 country and territory codes, rendered through ICU. */
    private const CODES = 'AD AE AF AG AI AL AM AO AQ AR AS AT AU AW AX AZ BA BB BD BE BF BG BH BI BJ BL BM BN BO BQ BR BS BT BV BW BY BZ CA CC CD CF CG CH CI CK CL CM CN CO CR CU CV CW CX CY CZ DE DJ DK DM DO DZ EC EE EG EH ER ES ET FI FJ FK FM FO FR GA GB GD GE GF GG GH GI GL GM GN GP GQ GR GS GT GU GW GY HK HM HN HR HT HU ID IE IL IM IN IO IQ IR IS IT JE JM JO JP KE KG KH KI KM KN KP KR KW KY KZ LA LB LC LI LK LR LS LT LU LV LY MA MC MD ME MF MG MH MK ML MM MN MO MP MQ MR MS MT MU MV MW MX MY MZ NA NC NE NF NG NI NL NO NP NR NU NZ OM PA PE PF PG PH PK PL PM PN PR PS PT PW PY QA RE RO RS RU RW SA SB SC SD SE SG SH SI SJ SK SL SM SN SO SR SS ST SV SX SY SZ TC TD TF TG TH TJ TK TL TM TN TO TR TT TV TW TZ UA UG UM US UY UZ VA VC VE VG VI VN VU WF WS XK YE YT ZA ZM ZW';

    public static function all(): array
    {
        $countries = [];
        foreach (explode(' ', self::CODES) as $code) {
            $name = class_exists(\Locale::class) ? \Locale::getDisplayRegion('en_'.$code, 'en') : $code;
            $countries[$code] = $name && $name !== $code ? $name : $code;
        }
        asort($countries, SORT_NATURAL | SORT_FLAG_CASE);

        return $countries;
    }

    public static function valid(string $code): bool
    {
        return array_key_exists(strtoupper($code), self::all());
    }

    public static function name(?string $code): ?string
    {
        if (! $code) {
            return null;
        }

        return self::all()[strtoupper($code)] ?? null;
    }

    public static function flag(?string $code): string
    {
        $code = strtoupper((string) $code);
        if (strlen($code) !== 2 || ! self::valid($code)) return '';
        return mb_chr(0x1F1E6 + ord($code[0]) - 65, 'UTF-8').mb_chr(0x1F1E6 + ord($code[1]) - 65, 'UTF-8');
    }
}
