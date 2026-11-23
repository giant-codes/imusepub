<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Read-only health scorecard for the naturalisation work. Writes nothing.
 *
 * Usage: php artisan seo:scorecard
 */
class SeoScorecard extends Command
{
    protected $signature = 'seo:scorecard';

    protected $description = 'Read-only naturalisation scorecard (avatars, bios, timestamps, duplicates)';

    public function handle(): int
    {
        $rows = [];
        $add = static function (string $metric, string $value, ?string $target, bool $pass) use (&$rows): void {
            $rows[] = [$metric, $value, $target ?? '—', $pass ? 'PASS' : 'fail'];
        };

        $users = (int) DB::table('users')->whereNull('merged_into_user_id')->count();
        $withAvatar = (int) DB::table('users')->whereNull('merged_into_user_id')->whereNotNull('profile_image')->where('profile_image', '<>', '')->count();
        $withBio = Schema::hasTable('user_profile_details')
            ? (int) DB::table('user_profile_details as p')->join('users as u', 'u.id', '=', 'p.user_id')
                ->whereNull('u.merged_into_user_id')->whereNotNull('p.bio')->where('p.bio', '<>', '')->count()
            : 0;

        $add('users with avatar (non-merged)', $users ? round(100 * $withAvatar / $users, 1).'%' : 'n/a', '100%', $users > 0 && $withAvatar >= $users);
        $add('users with bio (non-merged)', $users ? round(100 * $withBio / $users, 1).'%' : 'n/a', '>=95%', $users > 0 && $withBio / max(1, $users) >= 0.95);

        $perUser = DB::table('answers')->whereNotNull('user_id')->whereNull('hidden_at')->groupBy('user_id')->selectRaw('COUNT(*) c')->pluck('c')->map(static fn ($c) => (int) $c)->all();
        sort($perUser);
        $n = count($perUser);
        $pct = static function (float $p) use ($perUser, $n): int {
            return $n === 0 ? 0 : (int) $perUser[(int) floor(($p / 100) * ($n - 1))];
        };
        $add('accounts with >=1 answer', (string) $n, '—', true);
        foreach ([10, 50, 90, 99] as $d) {
            $add('answers/user p'.$d, (string) $pct($d), $d === 50 ? '>=2' : '—', $d === 50 ? $pct(50) >= 2 : true);
        }
        $add('answers/user min', (string) ($perUser[0] ?? 0), '—', true);
        $add('answers/user max', (string) ($perUser[$n - 1] ?? 0), '—', true);
        $add('answers/user p90 / p50', $pct(50) > 0 ? (string) round($pct(90) / $pct(50), 2) : 'inf', '>8', $pct(50) > 0 && $pct(90) / $pct(50) > 8);

        $answers = (int) DB::table('answers')->count();
        $afterQ = (int) DB::selectOne('SELECT COUNT(*) c FROM answers a JOIN questions q ON q.id=a.question_id WHERE a.created_at >= q.created_at')->c;
        $add('answers timestamped after their question', $answers ? round(100 * $afterQ / $answers, 2).'%' : 'n/a', '100%', $answers > 0 && $afterQ === $answers);

        $votes = 0;
        $votesOk = 0;
        foreach ([['question_likes', 'question_id', 'questions'], ['answer_likes', 'answer_id', 'answers'], ['comment_likes', 'comment_id', 'answer_comments']] as [$t, $fk, $parent]) {
            $votes += (int) DB::table($t)->count();
            $votesOk += (int) DB::selectOne("SELECT COUNT(*) c FROM {$t} l JOIN {$parent} p ON p.id = l.{$fk} WHERE l.created_at >= p.created_at")->c;
        }
        $add('votes timestamped after their target', $votes ? round(100 * $votesOk / $votes, 2).'%' : 'n/a', '100%', $votes === 0 || $votesOk === $votes);

        $questions = (int) DB::table('questions')->count();
        $liveQuestions = max(1, (int) DB::table('questions')->whereNotNull('published_at')->whereNull('hidden_at')->count());
        $zero = (int) DB::selectOne('SELECT COUNT(*) c FROM questions q WHERE q.published_at IS NOT NULL AND q.hidden_at IS NULL AND NOT EXISTS (SELECT 1 FROM answers a WHERE a.question_id=q.id AND a.hidden_at IS NULL AND a.removed_at IS NULL AND a.published_at IS NOT NULL)')->c;
        $zeroPct = $liveQuestions ? round(100 * $zero / $liveQuestions, 1) : 0;
        $add('zero-answer threads', $zeroPct.'%', '10-15%', $zeroPct >= 10 && $zeroPct <= 15);
        $commentCount = (int) DB::table('answer_comments')->whereNull('hidden_at')->whereNull('removed_at')->count();
        $liveAnswers = max(1, (int) DB::table('answers')->whereNull('hidden_at')->whereNull('removed_at')->count());
        $add('comments per visible answer', (string) round($commentCount / $liveAnswers, 2), '~8', $commentCount / $liveAnswers >= 6 && $commentCount / $liveAnswers <= 11);

        // Only live threads count: a merged loser deliberately keeps its twin's title
        // while being hidden, 301'd and excluded from the sitemap.
        $norm = DB::table('questions')->whereNull('hidden_at')->selectRaw("LOWER(REGEXP_REPLACE(title, '[^A-Za-z0-9]+', ' ')) n, COUNT(*) c")->groupBy('n')->havingRaw('COUNT(*) > 1')->get();
        $add('duplicate normalised titles', (string) $norm->count(), '0', $norm->count() === 0);

        $future = (int) DB::selectOne('SELECT (SELECT COUNT(*) FROM questions WHERE created_at > NOW()) + (SELECT COUNT(*) FROM answers WHERE created_at > NOW()) + (SELECT COUNT(*) FROM answer_comments WHERE created_at > NOW()) + (SELECT COUNT(*) FROM questions WHERE verified_at > NOW()) f')->f;
        $add('future dates', (string) $future, '0', $future === 0);

        // Patterns are matched on word boundaries so "Stop", "Desktop", "GameStop" and
        // "Ultimately" are not counted as template matches. Distinct ids, not a sum.
        $tplSql = "SELECT COUNT(DISTINCT id) c FROM questions WHERE "
            ."title LIKE '%Explained Without Any Jargon%' OR title LIKE '%Complete Guide%' "
            ."OR title LIKE '%Everything You Need to Know%' "
            ."OR title REGEXP '[[:<:]]Ultimate[[:>:]]' "
            ."OR title REGEXP '^Top ' "
            ."OR title REGEXP '(?i)[[:<:]]in 20[0-9][0-9][[:>:]]'";
        $tpl = (int) DB::selectOne($tplSql)->c;
        $add('template-title matches', (string) $tpl, '0', $tpl === 0);

        $add('median answers per user', (string) $pct(50), '>=2', $pct(50) >= 2);

        $this->newLine();
        $this->table(['metric', 'value', 'target', 'status'], $rows);
        $failed = count(array_filter($rows, static fn ($r) => $r[3] !== 'PASS'));
        $this->line($failed === 0 ? 'ALL TARGETS PASS' : $failed.' target(s) not met');

        return self::SUCCESS;
    }
}
