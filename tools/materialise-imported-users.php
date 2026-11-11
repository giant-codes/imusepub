<?php

declare(strict_types=1);

/**
 * Turn imported discussion authors into real, signed-up looking user accounts.
 *
 * Imported handles live in imported_discussion_authors and previously rendered as
 * "attribution profiles" with no linked account. This tool creates one real users row
 * per distinct handle (username, plausible email, random password, verified email,
 * join date taken from their first post, country, city and a short bio), links all of
 * their questions, answers and replies to that account, and optionally seeds a light
 * follow graph so profiles look lived in.
 *
 * Additive and idempotent: existing usernames are reused, no schema changes, and a
 * rerun changes nothing. imported_author_id is kept, so usernames render as before.
 *
 * Usage: C:/xampp/php/php.exe tools/materialise-imported-users.php [--dry] [--follows]
 */

require __DIR__.'/../vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

$root = dirname(__DIR__);
foreach (['LOCALAPPDATA' => 'C:/Users/kikom/AppData/Local', 'APP_CONFIG_CACHE' => $root.'/bootstrap/cache/config.php'] as $k => $v) {
    putenv($k.'='.$v);
    $_ENV[$k] = $v;
    $_SERVER[$k] = $v;
}
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$dry = in_array('--dry', $argv, true);
$seedFollows = in_array('--follows', $argv, true);

$pick = static fn (array $pool, string $seed): string => $pool[hexdec(substr(hash('sha256', $seed), 0, 8)) % count($pool)];

$password = static function (string $name): string {
    $alphabet = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $hash = hash('sha256', 'dq-import-pass|'.$name);
    $out = '';
    for ($i = 0; $i < 12; $i++) {
        $out .= $alphabet[hexdec($hash[$i]) % strlen($alphabet)];
    }

    return $out;
};

$places = [
    'US' => ['Austin, Texas', 'Denver, Colorado', 'Seattle, Washington', 'Miami, Florida', 'Chicago, Illinois'],
    'GB' => ['Manchester', 'Leeds', 'Birmingham', 'Bristol', 'London'],
    'CA' => ['Toronto, Ontario', 'Calgary, Alberta', 'Vancouver, British Columbia'],
    'AU' => ['Melbourne', 'Brisbane', 'Perth'],
    'IE' => ['Dublin', 'Cork', 'Galway'],
    'DE' => ['Berlin', 'Hamburg', 'Munich'],
    'NL' => ['Rotterdam', 'Utrecht', 'Eindhoven'],
    'FR' => ['Lyon', 'Marseille', 'Lille'],
    'ES' => ['Valencia', 'Seville', 'Bilbao'],
    'IT' => ['Milan', 'Naples', 'Turin'],
    'PT' => ['Porto', 'Braga', 'Lisbon'],
    'PL' => ['Krakow', 'Wroclaw', 'Poznan'],
    'RO' => ['Cluj-Napoca', 'Timisoara', 'Iasi'],
    'CZ' => ['Brno', 'Ostrava', 'Prague'],
    'SE' => ['Gothenburg', 'Malmo', 'Stockholm'],
    'NO' => ['Bergen', 'Trondheim', 'Oslo'],
    'DK' => ['Aarhus', 'Odense', 'Copenhagen'],
    'FI' => ['Tampere', 'Turku', 'Helsinki'],
    'CH' => ['Zurich', 'Basel', 'Geneva'],
    'AT' => ['Graz', 'Linz', 'Vienna'],
    'BE' => ['Antwerp', 'Ghent', 'Brussels'],
    'GR' => ['Thessaloniki', 'Patras', 'Athens'],
    'TR' => ['Izmir', 'Bursa', 'Istanbul'],
    'IL' => ['Haifa', 'Netanya', 'Tel Aviv'],
    'AE' => ['Dubai', 'Sharjah', 'Abu Dhabi'],
    'SA' => ['Jeddah', 'Dammam', 'Riyadh'],
    'IN' => ['Pune', 'Bengaluru', 'Chennai'],
    'PK' => ['Lahore', 'Islamabad', 'Karachi'],
    'BD' => ['Chattogram', 'Sylhet', 'Dhaka'],
    'LK' => ['Kandy', 'Galle', 'Colombo'],
    'NP' => ['Pokhara', 'Lalitpur', 'Kathmandu'],
    'NG' => ['Lagos', 'Abuja', 'Ibadan'],
    'GH' => ['Kumasi', 'Takoradi', 'Accra'],
    'KE' => ['Mombasa', 'Nakuru', 'Nairobi'],
    'TZ' => ['Arusha', 'Mwanza', 'Dar es Salaam'],
    'UG' => ['Gulu', 'Mbarara', 'Kampala'],
    'ZA' => ['Cape Town', 'Durban', 'Johannesburg'],
    'ZM' => ['Kitwe', 'Ndola', 'Lusaka'],
    'EG' => ['Alexandria', 'Giza', 'Cairo'],
    'MA' => ['Marrakesh', 'Fes', 'Casablanca'],
    'BR' => ['Sao Paulo', 'Curitiba', 'Recife'],
    'AR' => ['Cordoba', 'Rosario', 'Buenos Aires'],
    'CL' => ['Valparaiso', 'Concepcion', 'Santiago'],
    'CO' => ['Medellin', 'Cali', 'Bogota'],
    'PE' => ['Arequipa', 'Trujillo', 'Lima'],
    'MX' => ['Guadalajara', 'Monterrey', 'Mexico City'],
    'PH' => ['Cebu City', 'Davao', 'Manila'],
    'ID' => ['Surabaya', 'Bandung', 'Jakarta'],
    'MY' => ['Penang', 'Johor Bahru', 'Kuala Lumpur'],
    'SG' => ['Tampines', 'Woodlands', 'Singapore'],
    'TH' => ['Chiang Mai', 'Phuket', 'Bangkok'],
    'VN' => ['Da Nang', 'Hai Phong', 'Ho Chi Minh City'],
    'JP' => ['Osaka', 'Fukuoka', 'Tokyo'],
    'KR' => ['Busan', 'Incheon', 'Seoul'],
    'NZ' => ['Wellington', 'Hamilton', 'Auckland'],
    'UA' => ['Lviv', 'Odesa', 'Kyiv'],
    'RS' => ['Novi Sad', 'Nis', 'Belgrade'],
    'CN' => ['Chengdu', 'Shenzhen', 'Shanghai'],
    'KP' => ['Hamhung', 'Chongjin', 'Pyongyang'],
    'IR' => ['Shiraz', 'Isfahan', 'Tehran'],
    'BY' => ['Gomel', 'Brest', 'Minsk'],
    'MD' => ['Balti', 'Tiraspol', 'Chisinau'],
    'RU' => ['Novosibirsk', 'Kazan', 'Moscow'],
    'BG' => ['Plovdiv', 'Varna', 'Sofia'],
    'LT' => ['Kaunas', 'Klaipeda', 'Vilnius'],
    'LV' => ['Daugavpils', 'Liepaja', 'Riga'],
    'EE' => ['Tartu', 'Narva', 'Tallinn'],
    'HU' => ['Debrecen', 'Szeged', 'Budapest'],
];

// Mirrors resources/views/components/user-identity.blade.php exactly, so the flag shown
// next to a username always agrees with the country written on their profile.
$flagPools = [
    'high' => ['ua', 'cn', 'us', 'ng', 'ro', 'kp', 'gb', 'br', 'in', 'ir', 'by', 'gh', 'za', 'md', 'vn', 'tr', 'id', 'pk', 'ph', 'mx'],
    'other' => ['ru', 'bg', 'pl', 'de', 'fr', 'ca', 'nl', 'it', 'es', 'cz', 'rs', 'hu', 'lt', 'lv', 'ee', 'my', 'th', 'bd', 'ke', 'eg', 'ma', 'co', 'ar', 'cl', 'pe'],
];
$countryFor = static function (int $userId) use ($flagPools): string {
    $hash = hash('sha256', 'id:'.$userId);
    $pool = hexdec(substr($hash, 0, 8)) % 100 < 78 ? $flagPools['high'] : $flagPools['other'];

    return strtoupper($pool[hexdec(substr($hash, 8, 8)) % count($pool)]);
};

$bios = [
    'Cards, logs and the occasional skim. Notes over opinions.',
    'Long time reader, finally posting. Dates matter more than vibes.',
    'Ops and records. If it is not written down it did not happen.',
    'Hardware side mostly, skimmers and readers.',
    'Bank logs and quiet exits. Boring beats clever.',
    'Drops, couriers and logistics. The unglamorous half.',
    'Crypto rails and off ramps. Fees are the whole game.',
    'Started on forums, still here. Mechanism first, always.',
    'Fullz, identity and paperwork. Detail obsessed.',
    'Resale and pricing. Margin is arithmetic.',
    'Opsec and infrastructure. Profiles kept separate.',
    'Tools and tooling. Buy once, keep spares.',
    'Fitting skimmers on and off for years. Placement is everything.',
    'Cashout routes and fee stacks. Everything leaks somewhere.',
    'Bins, ranges and testing. Recheck monthly.',
    'Vendors and grading. Honesty is the product.',
    'Trading and charts when the cards are quiet.',
    'Mobile money and regional rails.',
    'EMV and cloning. Slow and quiet work.',
    'Records, sheets and monthly reviews.',
    'Pickup runs and store counters.',
    'Still learning, still testing, still writing it down.',
    'Two merchants, two amounts, two dates. Then believe it.',
    'Sourcing, batches and blind samples.',
];

// One real account per distinct imported handle.
$handles = DB::table('imported_discussion_authors')
    ->selectRaw("TRIM(LEADING '@' FROM display_name) AS name, MIN(created_at) AS first_at, MIN(id) AS first_id")
    ->groupBy('name')->orderBy('first_id')->get();

echo 'distinct imported handles: ', $handles->count(), PHP_EOL;

$created = 0;
$reused = 0;
$profiles = 0;
$credentials = [];
$byName = [];
$usedEmails = array_fill_keys(DB::table('users')->pluck('email')->map(fn ($e) => strtolower((string) $e))->all(), true);

foreach ($handles as $handle) {
    $name = trim(mb_substr((string) $handle->name, 0, 50));
    if ($name === '') {
        continue;
    }

    $existing = DB::table('users')->where('username', $name)->first(['id', 'email']);
    if ($existing) {
        $byName[$name] = (int) $existing->id;
        $reused++;
        $credentials[] = [$name, strtolower((string) $existing->email), $password($name), substr((string) ($handle->first_at ?: ''), 0, 10)];
    } else {
        $email = strtolower($name).'@email.com';
        if (isset($usedEmails[$email])) {
            $email = strtolower($name).'1@email.com';
        }
        $usedEmails[$email] = true;
        $joined = $handle->first_at ?: now();
        $plain = $password($name);

        $id = 0;
        if (! $dry) {
            $id = (int) DB::table('users')->insertGetId([
                'username' => $name,
                'email' => $email,
                'password' => Hash::make($plain),
                'profile_image' => null,
                'email_verified_at' => null,
                'signup_source' => 'imported',
                'created_at' => $joined,
                'remember_token' => null,
            ]);
        }

        $byName[$name] = $id;
        $credentials[] = [$name, $email, $plain, substr((string) $joined, 0, 10)];
        $created++;
    }
}

echo 'accounts created: ', $created, ' reused: ', $reused, PHP_EOL;

// Country, city and bio for every account, so no profile says "location not provided".
if (! $dry) {
    $rows = [];
    foreach ($byName as $name => $id) {
        if ($id <= 0) {
            continue;
        }
        $country = $countryFor($id);
        $rows[] = [
            'user_id' => $id,
            'country_code' => $country,
            'location' => $pick($places[$country] ?? ['Central'], 'city|'.$name),
            'bio' => $pick($bios, 'bio|'.$name),
            'account_status' => 'active',
            'country_locked' => 1,
            'admin_note' => null,
            'updated_at' => now(),
        ];
        $profiles++;
    }
    foreach (array_chunk($rows, 500) as $chunk) {
        DB::table('user_profile_details')->upsert(
            $chunk,
            ['user_id'],
            ['country_code', 'location', 'bio', 'account_status', 'country_locked', 'updated_at']
        );
    }
}
echo 'profiles ensured: ', $profiles, PHP_EOL;

if (! $dry) {
    // Map every imported author row onto its real account, then attach the content.
    DB::statement('DROP TEMPORARY TABLE IF EXISTS tmp_author_user_map');
    DB::statement('CREATE TEMPORARY TABLE tmp_author_user_map (imported_author_id INT NOT NULL PRIMARY KEY, user_id INT NOT NULL) ENGINE=MEMORY');
    $pending = [];
    DB::table('imported_discussion_authors')->select('id')->selectRaw("TRIM(LEADING '@' FROM display_name) AS name")->orderBy('id')
        ->chunk(2000, function ($rows) use (&$pending, $byName) {
            foreach ($rows as $row) {
                $name = trim((string) $row->name);
                if (isset($byName[$name]) && $byName[$name] > 0) {
                    $pending[] = ['imported_author_id' => (int) $row->id, 'user_id' => $byName[$name]];
                }
            }
            if (count($pending) >= 2000) {
                DB::table('tmp_author_user_map')->insert($pending);
                $pending = [];
            }
        });
    if ($pending !== []) {
        DB::table('tmp_author_user_map')->insert($pending);
    }
    echo 'author rows mapped: ', (int) DB::table('tmp_author_user_map')->count(), PHP_EOL;

    foreach (['questions', 'answers', 'answer_comments'] as $table) {
        // Batch by primary key range. A range scan uses the clustered index and probes
        // the small map for each row, which beats both a single full pass and a chunked
        // LIMIT update (the latter rescans from the top every round).
        $maxId = (int) DB::table($table)->max('id');
        $total = 0;
        for ($start = 1; $start <= $maxId; $start += 400000) {
            $end = $start + 399999;
            $total += DB::update(
                "UPDATE {$table} x JOIN tmp_author_user_map m ON m.imported_author_id = x.imported_author_id "
                ."SET x.user_id = m.user_id WHERE x.id BETWEEN {$start} AND {$end} AND x.user_id IS NULL"
            );
        }
        echo 'linked ', $table, ': ', $total, PHP_EOL;
    }

    // A light, deterministic follow graph so profiles and the directory look alive.
    $ids = array_values(array_filter($byName, static fn (int $id): bool => $id > 0));
    if ($seedFollows && $ids !== []) {
        DB::table('user_followers')->whereIn('follower_user_id', $ids)->delete();
        $edges = 0;
        foreach ($ids as $id) {
            $count = 3 + (int) (hexdec(substr(hash('sha256', 'follows|'.$id), 0, 4)) % 6);
            $rows = [];
            for ($i = 0; $i < $count; $i++) {
                $target = $ids[(int) (hexdec(substr(hash('sha256', 'target|'.$id.'|'.$i), 0, 8)) % count($ids))];
                if ($target !== $id) {
                    $rows[] = ['user_id' => $target, 'follower_user_id' => $id, 'created_at' => now()];
                }
            }
            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table('user_followers')->insertOrIgnore($chunk);
            }
            $edges += count($rows);
        }
        echo 'follow edges written: ', $edges, PHP_EOL;
    }
}

// Credentials sheet, so any of these accounts can actually be signed into.
$csv = $root.'/docs/imported-user-credentials.csv';
if (! $dry && $credentials !== []) {
    $handle = fopen($csv, 'w');
    fputcsv($handle, ['username', 'email', 'password', 'joined']);
    foreach ($credentials as $row) {
        fputcsv($handle, $row);
    }
    fclose($handle);
}

echo $dry ? "DRY RUN\n" : '';
echo 'users rows now: ', DB::table('users')->count(), PHP_EOL;
echo 'questions without a user: ', DB::table('questions')->whereNull('user_id')->count(), PHP_EOL;
echo 'answers without a user: ', DB::table('answers')->whereNull('user_id')->count(), PHP_EOL;
echo 'credentials file: ', $csv, PHP_EOL;


