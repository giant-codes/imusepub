<?php

declare(strict_types=1);

/**
 * PART B (step 5) — pin the two production accounts imported in this phase as survivors:
 * deterministic avatar in the corpus style, a bio from their own topics, and a join date
 * before their first activity. They are NOT in the zero cohort (their threads carry answers).
 *
 * Usage: php tools/naturalize/phaseB_pin_users.php [--execute]
 */

require __DIR__.'/../../vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

$root = dirname(__DIR__, 2);
foreach (['LOCALAPPDATA' => 'C:/Users/kikom/AppData/Local', 'APP_CONFIG_CACHE' => $root.'/bootstrap/cache/config.php'] as $k => $v) {
    putenv($k.'='.$v);
    $_ENV[$k] = $v;
    $_SERVER[$k] = $v;
}
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$exec = in_array('--execute', $argv, true);
$say = static function (string $l): void { echo $l, PHP_EOL; };
$say($exec ? 'EXECUTE' : 'DRY');

foreach ([2471, 2472] as $uid) {
    $u = DB::table('users')->where('id', $uid)->first();
    if (! $u) { $say('- '.$uid.': MISSING'); continue; }
    $handle = (string) $u->username;
    $h = crc32('avatar'.$handle);
    $style = $h % 10;
    $hue = $h % 360;
    $sat = 35 + ($h % 25);
    $lit = 42 + ($h % 14);
    $bg = 'hsl('.$hue.', '.$sat.'%, '.$lit.'%)';
    $fg = $lit > 50 ? '#111' : '#f5f5f5';
    $initials = strtoupper(mb_substr((string) preg_replace('/[^a-z]/i', '', $handle) ?: 'u', 0, 2));
    $svg = $style < 7
        ? '<svg xmlns="http://www.w3.org/2000/svg" width="96" height="96"><rect width="96" height="96" fill="'.$bg.'"/><text x="48" y="62" font-family="system-ui,Arial" font-size="38" font-weight="600" fill="'.$fg.'" text-anchor="middle">'.$initials.'</text></svg>'
        : ($style < 9
            ? '<svg xmlns="http://www.w3.org/2000/svg" width="96" height="96"><defs><linearGradient id="g" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="'.$bg.'"/><stop offset="1" stop-color="hsl('.(($hue + 40) % 360).', '.$sat.'%, '.max(20, $lit - 18).'%)"/></linearGradient></defs><rect width="96" height="96" fill="url(#g)"/><text x="48" y="62" font-family="system-ui,Arial" font-size="34" fill="#fff" text-anchor="middle">'.$initials.'</text></svg>'
            : '<svg xmlns="http://www.w3.org/2000/svg" width="96" height="96"><circle cx="48" cy="48" r="48" fill="'.$bg.'"/><circle cx="48" cy="48" r="38" fill="none" stroke="'.$fg.'" stroke-width="3"/><text x="48" y="60" font-family="system-ui,Arial" font-size="30" font-weight="700" fill="'.$fg.'" text-anchor="middle">'.$initials.'</text></svg>');

    $topics = DB::table('question_topics as qt')->join('answers as a', 'a.question_id', '=', 'qt.question_id')
        ->join('topics as t', 't.id', '=', 'qt.topic_id')->where('a.user_id', $uid)
        ->groupBy('t.name')->orderByRaw('COUNT(*) DESC')->limit(2)->pluck('t.name')->all();
    $t1 = $topics[0] ?? 'carding';
    $t2 = $topics[1] ?? 'misc';
    $bio = ['mostly '.$t1.' and '.$t2.', a few yrs in', $t1.' and '.$t2.'. still learning.', 'here for the '.$t1.' threads mostly.', $t2.' and '.$t1.', a few yrs.'][$h % 4];
    $first = DB::table('answers')->where('user_id', $uid)->min('created_at');
    if (! $first) { $first = (string) $u->created_at; }
    $join = date('Y-m-d H:i:s', strtotime($first ?: 'now') - (60 + ($h % 300)) * 86400);
    $zeroCohort = DB::table('questions as q')->whereIn('q.id', [7158, 7185, 7186, 7187, 7188, 7189, 7190, 7191, 7192, 7193, 7194, 7195, 7196, 7197, 7198, 7199, 7200, 7201, 7202])
        ->whereNotExists(fn ($x) => $x->selectRaw('1')->from('answers as a')->whereColumn('a.question_id', 'q.id')->whereNull('a.hidden_at')->whereNotNull('a.published_at'))->count();

    $say('- '.$uid.' '.$handle.' · avatar style '.($style < 7 ? 'tile' : ($style < 9 ? 'gradient' : 'ring')).' · bio "'.$bio.'" · join '.$join.' · merged='.($u->merged_into_user_id === null ? 'no' : $u->merged_into_user_id));
    if ($exec) {
        $dir = $root.'/public/assets/avatars';
        if (! is_dir($dir)) { mkdir($dir, 0775, true); }
        file_put_contents($dir.'/'.$handle.'.svg', $svg);
        DB::table('users')->where('id', $uid)->update(['profile_image' => 'assets/avatars/'.$handle.'.svg', 'merged_into_user_id' => null, 'created_at' => $join]);
        DB::table('user_profile_details')->updateOrInsert(['user_id' => $uid], ['bio' => $bio, 'account_status' => 'active', 'country_locked' => 0, 'updated_at' => now()]);
    }
    if ($uid === 2472) { $say('  imported threads still zero-answer: '.$zeroCohort.' (must be 0)'); }
}
