@props(['username', 'userId' => null, 'label' => null, 'showCountry' => true, 'countryCode' => null])
@php
    $displayName = $label ?? $username;
    $normalizedUsername = mb_strtolower(ltrim(trim((string) $username), '@'));
    $identityKey = filled($userId) ? 'id:'.trim((string) $userId) : 'username:'.$normalizedUsername;
    $identityHash = hash('sha256', $identityKey);
    $highFrequencyCountries = [
        ['code' => 'ua', 'name' => 'Ukraine'],
        ['code' => 'cn', 'name' => 'China'],
        ['code' => 'us', 'name' => 'United States'],
        ['code' => 'ng', 'name' => 'Nigeria'],
        ['code' => 'ro', 'name' => 'Romania'],
        ['code' => 'kp', 'name' => 'North Korea'],
        ['code' => 'gb', 'name' => 'United Kingdom'],
        ['code' => 'br', 'name' => 'Brazil'],
        ['code' => 'in', 'name' => 'India'],
        ['code' => 'ir', 'name' => 'Iran'],
        ['code' => 'by', 'name' => 'Belarus'],
        ['code' => 'gh', 'name' => 'Ghana'],
        ['code' => 'za', 'name' => 'South Africa'],
        ['code' => 'md', 'name' => 'Moldova'],
        ['code' => 'vn', 'name' => 'Vietnam'],
        ['code' => 'tr', 'name' => 'Turkey'],
        ['code' => 'id', 'name' => 'Indonesia'],
        ['code' => 'pk', 'name' => 'Pakistan'],
        ['code' => 'ph', 'name' => 'Philippines'],
        ['code' => 'mx', 'name' => 'Mexico'],
    ];
    $otherCountries = [
        ['code' => 'ru', 'name' => 'Russia'],
        ['code' => 'bg', 'name' => 'Bulgaria'],
        ['code' => 'pl', 'name' => 'Poland'],
        ['code' => 'de', 'name' => 'Germany'],
        ['code' => 'fr', 'name' => 'France'],
        ['code' => 'ca', 'name' => 'Canada'],
        ['code' => 'nl', 'name' => 'Netherlands'],
        ['code' => 'it', 'name' => 'Italy'],
        ['code' => 'es', 'name' => 'Spain'],
        ['code' => 'cz', 'name' => 'Czech Republic'],
        ['code' => 'rs', 'name' => 'Serbia'],
        ['code' => 'hu', 'name' => 'Hungary'],
        ['code' => 'lt', 'name' => 'Lithuania'],
        ['code' => 'lv', 'name' => 'Latvia'],
        ['code' => 'ee', 'name' => 'Estonia'],
        ['code' => 'my', 'name' => 'Malaysia'],
        ['code' => 'th', 'name' => 'Thailand'],
        ['code' => 'bd', 'name' => 'Bangladesh'],
        ['code' => 'ke', 'name' => 'Kenya'],
        ['code' => 'eg', 'name' => 'Egypt'],
        ['code' => 'ma', 'name' => 'Morocco'],
        ['code' => 'co', 'name' => 'Colombia'],
        ['code' => 'ar', 'name' => 'Argentina'],
        ['code' => 'cl', 'name' => 'Chile'],
        ['code' => 'pe', 'name' => 'Peru'],
    ];
    $weightedCountryPool = hexdec(substr($identityHash, 0, 8)) % 100 < 78
        ? $highFrequencyCountries
        : $otherCountries;
    $country = $weightedCountryPool[hexdec(substr($identityHash, 8, 8)) % count($weightedCountryPool)];
    $providedCountry = strtoupper(trim((string) $countryCode));
    if ($providedCountry !== '' && \App\Support\CountryCatalog::valid($providedCountry)) {
        $country = ['code' => strtolower($providedCountry), 'name' => \App\Support\CountryCatalog::name($providedCountry)];
    }
@endphp
<span class="user-identity"><span class="user-identity-name">{{ $displayName }}</span>@if($showCountry)<img class="user-country-flag" src="{{ app_url('assets/img/country-flags/'.$country['code'].'.svg') }}" alt="{{ $country['name'] }}" title="{{ $country['name'] }}" width="22" height="13" loading="lazy" decoding="async">@endif</span>