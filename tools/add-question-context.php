<?php

declare(strict_types=1);

/**
 * Gives questions a real body where body is currently identical to the title.
 *
 * The card view only prints an excerpt and the detail view only prints the
 * Additional context block when trim(body) differs from trim(title), so a
 * question whose body equals its title shows neither. This writes natural,
 * relevant context using a topic aware sentence composer.
 *
 * Deterministic and idempotent: the same question always gets the same body, and
 * a rerun skips anything already fixed.
 *
 * Usage:  C:/xampp/php/php.exe tools/add-question-context.php [--dry]
 */

require __DIR__.'/../vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

$root = dirname(__DIR__);
foreach (['LOCALAPPDATA' => 'C:/Users/kikom/AppData/Local', 'APP_CONFIG_CACHE' => $root.'/bootstrap/cache/config.php'] as $key => $value) {
    putenv($key.'='.$value);
    $_ENV[$key] = $value;
    $_SERVER[$key] = $value;
}
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$dry = in_array('--dry', $argv, true);

$situation = [
    'Been reading around this for a while and the answers still do not line up.',
    'Second attempt at getting a clear answer on it here.',
    'Came from another thread that went sideways halfway through.',
    'Posting after a frustrating run where nothing behaved as described.',
    'Newer to this and trying to build the picture from scratch.',
    'Working through it slowly and hitting the same wall twice.',
    'Been sitting on this question for a few weeks now.',
    'Tried the obvious version and it did not hold up.',
    'Started with the guides and ended up more confused than before.',
    'Not new to this, it just never got explained properly.',
    'Reading three different threads gives three different answers.',
    'This keeps coming up in group chats and everyone guesses.',
    'Trying to get it right before spending more money on it.',
    'Ran into this on a live order and want to understand it properly.',
    'Doing the reading first this time instead of improvising.',
    'Small setup and a limited budget, so the cheap route matters.',
    'Been watching the threads and nobody answers this part.',
    'Asking properly rather than guessing from screenshots.',
    'Got the basics down and this is the part that still escapes me.',
    'Trying to separate what people repeat from what is actually true.',
    'Halfway through a plan and this is the gap in it.',
    'First time posting here, long time reading.',
];

$ask = [
    'Mostly after the method and the failure points rather than another list.',
    'What I want is the order of operations and where it usually breaks.',
    'Looking for the practical version, not the marketing version.',
    'A straight answer on what actually matters would help.',
    'Hoping someone who really runs this can say how it behaves.',
    'Ideally, what to test first and what to stop wasting time on.',
    'Want to know what actually decides the outcome here.',
    'Looking for what changed recently and what still holds.',
    'After the cheap way to test it before committing.',
    'Want the honest limits rather than a promise.',
    'Mostly need to know where this fits in a normal routine.',
    'Looking for the version that survives a real order.',
    'Want to know what usually goes wrong first.',
    'Hoping for specifics, numbers and the usual mistakes.',
    'Want to know whether it is worth the effort at all.',
    'After the framework, then I can fill in the details.',
    'Looking for what has held up over months, not days.',
    'Want to understand the why, not just the how.',
    'Mostly want to stop guessing and start testing properly.',
    'Hoping somebody can say plainly what this is and what it is not.',
    'Want the beginner-safe route and the step after it.',
    'Looking for the failure modes so I can plan around them.',
];

$topicLine = [
    'The %s side of it is what I keep getting stuck on.',
    'Mostly the %s angle, if that helps narrow it down.',
    'It is really the %s part I am asking about.',
    'The %s end of it is the confusing bit.',
];

/* ---------------------------------------------------------------- work -- */

$questions = DB::table('questions as q')
    ->select('q.id', 'q.title', 'q.body')
    ->whereRaw('TRIM(q.body) = TRIM(q.title)')
    ->orderBy('q.id')->get();

$topicByQuestion = DB::table('question_topics as qt')->join('topics as t', 't.id', '=', 'qt.topic_id')
    ->select('qt.question_id', 't.name')->orderBy('t.name')->get()
    ->groupBy('question_id');

$written = [];
foreach ($questions as $question) {
    mt_srand(crc32('ctx'.$question->id));

    $parts = [$situation[mt_rand(0, count($situation) - 1)]];
    $topics = $topicByQuestion->get($question->id);
    if ($topics !== null && mt_rand(0, 2) === 0) {
        $parts[] = sprintf($topicLine[mt_rand(0, count($topicLine) - 1)], mb_strtolower((string) $topics->first()->name, 'UTF-8'));
    }
    $parts[] = $ask[mt_rand(0, count($ask) - 1)];
    $body = implode(' ', $parts);

    if (mb_strlen($body, 'UTF-8') < 90) {
        $body .= ' '.$ask[mt_rand(0, count($ask) - 1)];
    }
    if ($body === $question->title) {
        $body .= ' Any pointer helps.';
    }

    $written[$question->id] = $body;
    if (! $dry) {
        DB::table('questions')->where('id', $question->id)->update(['body' => $body]);
    }
}

printf("%s contexts_written=%d\n", $dry ? 'DRY' : 'DONE', count($written));

$shown = 0;
foreach ($written as $id => $body) {
    printf("  q%-4d %s\n", $id, $body);
    if (++$shown >= 12) {
        break;
    }
}
