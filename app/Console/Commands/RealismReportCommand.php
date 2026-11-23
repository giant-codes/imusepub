<?php

namespace App\Console\Commands;

use App\Services\Realism\RosterService;
use App\Support\Realism\Weighted;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RealismReportCommand extends Command
{
    protected $signature = 'realism:report {--days=7 : Window in days}';

    protected $description = 'Report realism health metrics for the window';

    public function handle(RosterService $roster): int
    {
        $days = max(1, (int) $this->option('days'));
        $from = now()->subDays($days);

        $questions = DB::table('questions')->where('audience', 'public')->whereNull('hidden_at')
            ->whereNotNull('published_at')->where('published_at', '>=', $from)->pluck('id')->all();
        $total = max(1, count($questions));

        $answers = DB::table('answers')->whereIn('question_id', $questions)->whereNull('hidden_at')->whereNull('removed_at')->whereNotNull('published_at')->get(['id', 'question_id', 'user_id', 'created_at']);
        $comments = DB::table('answer_comments as c')->join('answers as a', 'a.id', '=', 'c.answer_id')
            ->whereIn('a.question_id', $questions)->whereNull('c.hidden_at')->whereNull('c.removed_at')->count();

        $singles = 0;
        $gaps = [];
        foreach ($questions as $qid) {
            $childs = $answers->where('question_id', $qid)->sortBy('created_at');
            if ($childs->count() === 1) {
                $singles++;
            }
            $first = $childs->first();
            $published = DB::table('questions')->where('id', $qid)->value('published_at');
            if ($first && $published) {
                $gaps[] = strtotime((string) $first->created_at) - strtotime((string) $published);
            }
        }
        sort($gaps);
        $medianGap = $gaps ? $gaps[intdiv(count($gaps), 2)] : 0;

        $authorCounts = $answers->groupBy('user_id')->map->count();
        $returning = $authorCounts->filter(fn ($c) => $c >= 2)->count();
        $perAuthor = $authorCounts->count() ? $answers->count() / $authorCounts->count() : 0;
        $atCap = $roster->eligibleCount(); // placeholder refined below

        $dupes = DB::table('realism_phrase_log')
            ->select('kind', 'hash', DB::raw('COUNT(*) AS c'))->groupBy('kind', 'hash')->havingRaw('COUNT(*) > 1')->get()->count();

        $rows = [
            ['Single-answer rate', sprintf('%.0f%%', ($singles / $total) * 100), sprintf('%d of %d items', $singles, $total)],
            ['Returning-author rate', $authorCounts->count() ? sprintf('%.0f%%', ($returning / $authorCounts->count()) * 100) : '0%', "{$returning} of {$authorCounts->count()} authors"],
            ['Seeded answers per active author', sprintf('%.2f', $perAuthor), "{$answers->count()} answers"],
            ['Answers vs replies', "{$answers->count()} / {$comments}", 'reply ratio '.($answers->count() ? sprintf('%.2f', $comments / $answers->count()) : '0')],
            ['Median time-to-first-answer', $this->human($medianGap), sprintf('%d items', $total)],
            ['Duplicate strings (log)', (string) $dupes, 'same hash, same kind'],
            ['Eligible pool size', (string) $roster->eligibleCount(), 'users'],
            ['Authors at 3-per-week cap', (string) $this->atCap($days), 'seeded in window'],
        ];

        $this->table(['Metric', 'Value', 'Detail'], $rows);

        return self::SUCCESS;
    }

    private function atCap(int $days): int
    {
        $cap = (int) config('realism.roster.max_seeded_answers_per_window', 3);
        $from = now()->subDays($days);

        return DB::table('answers as a')->join('realism_authors as ra', 'ra.user_id', '=', 'a.user_id')
            ->where('a.created_at', '>=', $from)->whereNull('a.hidden_at')
            ->select('a.user_id', DB::raw('COUNT(*) AS c'))->groupBy('a.user_id')->havingRaw('COUNT(*) >= ?', [$cap])->get()->count();
    }

    private function human(int $seconds): string
    {
        if ($seconds >= 86400) {
            return sprintf('%.1fd', $seconds / 86400);
        }
        if ($seconds >= 3600) {
            return sprintf('%.1fh', $seconds / 3600);
        }

        return Weighted::int(0, 1) ? sprintf('%dm', intdiv($seconds, 60)) : intdiv($seconds, 60).'m';
    }
}
