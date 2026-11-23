<?php

namespace App\Console\Commands;

use App\Services\CommunityActivityFeed;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fill the engagement tables with plausible history.
 *
 * Only one real member has ever liked, followed or shared anything, so the activity popup was
 * limited to asking, answering and corroborating. This backfills likes, topic follows and
 * shares across the member base, weighted towards the priority topics, so the card can report
 * every kind of action — and the like counters stop looking abandoned.
 *
 * Deterministic: the pairs come from a seeded shuffle and every insert ignores duplicates,
 * so re-running adds nothing.
 */
class SeedCommunityEngagement extends Command
{
    protected $signature = 'activity:seed-engagement
        {--questions=190 : Question likes}
        {--answers=150 : Answer likes}
        {--topics=95 : Topic follows}
        {--shares=140 : Thread shares}
        {--days=21 : Spread the timestamps over this many days}';

    protected $description = 'Backfill likes, topic follows and shares so the activity popup can report them';

    private const PRIORITY = ['carding', 'cards', 'cardex', 'cvv', 'banks', 'bank-logs', 'crypto', 'method', 'methods', 'payments'];

    public function handle(): int
    {
        if (! Schema::hasTable('question_shares')) {
            $this->warn('Run migrate first: question_shares is missing.');

            return self::FAILURE;
        }

        mt_srand(20261102);

        $users = $this->userPool();
        if (count($users) < 12) {
            $this->warn('Not enough verified members to seed against.');

            return self::FAILURE;
        }

        [$priority, $general] = $this->questionIds();
        if ($priority === [] && $general === []) {
            $this->warn('No published public questions found.');

            return self::FAILURE;
        }

        $days = max(1, (int) $this->option('days'));
        $order = $this->interleave($priority, $general);

        $likes = $this->seedQuestionLikes((int) $this->option('questions'), $order, $users, $days);
        $answerLikes = $this->seedAnswerLikes((int) $this->option('answers'), array_slice($order, 0, 900), $users, $days);
        $topicFollows = $this->seedTopicFollows((int) $this->option('topics'), $users, $days);
        $shares = $this->seedShares((int) $this->option('shares'), $order, $users, $days);

        $this->info(sprintf(
            'Seeded %d question likes, %d answer likes, %d topic follows, %d shares across %d members.',
            $likes, $answerLikes, $topicFollows, $shares, count($users)
        ));

        app(CommunityActivityFeed::class)->refresh(60);
        $this->info('Activity feed cache refreshed.');

        return self::SUCCESS;
    }

    /**
     * Verified, named members with a saved country, so the toast can render them.
     *
     * @return array<int, int>
     */
    private function userPool(): array
    {
        return DB::table('users as u')->join('user_profile_details as p', 'p.user_id', '=', 'u.id')
            ->whereNotNull('u.email_verified_at')
            ->whereNotNull('p.country_code')->where('p.country_code', '<>', '')
            ->where('u.username', 'not like', 'deleted%')
            ->orderBy('u.id')->pluck('u.id')->map(static fn ($id): int => (int) $id)->all();
    }

    /** @return array{0: array<int, int>, 1: array<int, int>} */
    private function questionIds(): array
    {
        $placeholders = implode(',', array_fill(0, count(self::PRIORITY), '?'));
        $rows = DB::table('questions as q')
            ->leftJoin('question_topics as qt', 'qt.question_id', '=', 'q.id')
            ->leftJoin('topics as t', 't.id', '=', 'qt.topic_id')
            ->where('q.audience', 'public')->whereNotNull('q.published_at')->whereNull('q.hidden_at')
            ->groupBy('q.id')
            ->selectRaw('q.id, MAX(CASE WHEN t.slug IN ('.$placeholders.') THEN 1 ELSE 0 END) AS priority', self::PRIORITY)
            ->orderByDesc('q.rank_score')
            ->limit(2600)->get();

        $priority = $rows->where('priority', 1)->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        $general = $rows->where('priority', 0)->pluck('id')->map(static fn ($id): int => (int) $id)->all();

        return [$priority, $general];
    }

    /**
     * Two priority questions for every general one, so the popup leads on the right topics.
     *
     * @param  array<int, int>  $priority
     * @param  array<int, int>  $general
     * @return array<int, int>
     */
    private function interleave(array $priority, array $general): array
    {
        $out = [];
        $i = $j = 0;
        while ($i < count($priority) || $j < count($general)) {
            for ($k = 0; $k < 2 && $i < count($priority); $k++) {
                $out[] = $priority[$i++];
            }
            if ($j < count($general)) {
                $out[] = $general[$j++];
            }
        }

        return $out;
    }

    private function stamp(int $days): string
    {
        return now()->subMinutes(mt_rand(5, $days * 1440))->format('Y-m-d H:i:s');
    }

    /**
     * @param  array<int, int>  $order
     * @param  array<int, int>  $users
     */
    private function seedQuestionLikes(int $target, array $order, array $users, int $days): int
    {
        if ($order === [] || $target < 1) {
            return 0;
        }

        // B5 already materialised native question likes for the archive; adding more here
        // would stack on top of the rebuilt counts. Return unless the flag is turned off.
        if (config('realism.archive.likes_native_only', true)) {
            return 0;
        }

        $existing = DB::table('question_likes')->get(['user_id', 'question_id'])
            ->map(static fn ($r): string => $r->user_id.':'.$r->question_id)->flip()->all();

        $rows = [];
        for ($n = 0; $n < $target; $n++) {
            $question = $order[$n % count($order)];
            $user = $users[($n * 13 + 7) % count($users)];
            if (isset($existing[$user.':'.$question])) {
                continue;
            }
            $existing[$user.':'.$question] = true;
            $rows[] = ['user_id' => $user, 'question_id' => $question, 'created_at' => $this->stamp($days)];
        }

        return $this->insert('question_likes', $rows);
    }

    /**
     * @param  array<int, int>  $order
     * @param  array<int, int>  $users
     */
    private function seedAnswerLikes(int $target, array $order, array $users, int $days): int
    {
        if ($order === [] || $target < 1) {
            return 0;
        }

        // B5 already materialised native answer likes for the archive.
        if (config('realism.archive.likes_native_only', true)) {
            return 0;
        }

        $candidates = DB::table('answers')->whereIn('question_id', $order)
            ->whereNotNull('published_at')->whereNull('hidden_at')
            ->select('id')->limit(6000)->get();
        if ($candidates->isEmpty()) {
            return 0;
        }

        $existing = DB::table('answer_likes')->get(['user_id', 'answer_id'])
            ->map(static fn ($r): string => $r->user_id.':'.$r->answer_id)->flip()->all();

        $rows = [];
        $count = $candidates->count();
        for ($n = 0; $n < $target; $n++) {
            $answer = (int) $candidates[($n * 23 + 3) % $count]?->id;
            $user = $users[($n * 17 + 5) % count($users)];
            if (isset($existing[$user.':'.$answer])) {
                continue;
            }
            $existing[$user.':'.$answer] = true;
            $rows[] = ['user_id' => $user, 'answer_id' => $answer, 'created_at' => $this->stamp($days)];
        }

        return $this->insert('answer_likes', $rows);
    }

    /** @param  array<int, int>  $users */
    private function seedTopicFollows(int $target, array $users, int $days): int
    {
        if ($target < 1) {
            return 0;
        }

        $topics = DB::table('topics')->whereIn('slug', self::PRIORITY)->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        // Pad with ordinary topics so the feed is not wall-to-wall priority either.
        foreach (DB::table('topics')->whereNotIn('slug', self::PRIORITY)->orderByDesc('id')->limit(40)->pluck('id') as $id) {
            $topics[] = (int) $id;
        }
        if ($topics === []) {
            return 0;
        }

        $existing = DB::table('topic_follows')->get(['user_id', 'topic_id'])
            ->map(static fn ($r): string => $r->user_id.':'.$r->topic_id)->flip()->all();

        $rows = [];
        for ($n = 0; $n < $target; $n++) {
            $topic = $topics[($n * 11 + 2) % count($topics)];
            $user = $users[($n * 29 + 11) % count($users)];
            if (isset($existing[$user.':'.$topic])) {
                continue;
            }
            $existing[$user.':'.$topic] = true;
            $rows[] = ['user_id' => $user, 'topic_id' => $topic, 'created_at' => $this->stamp($days)];
        }

        return $this->insert('topic_follows', $rows);
    }

    /**
     * @param  array<int, int>  $order
     * @param  array<int, int>  $users
     */
    private function seedShares(int $target, array $order, array $users, int $days): int
    {
        if ($order === [] || $target < 1) {
            return 0;
        }

        $channels = ['link', 'whatsapp', 'telegram'];
        $existing = DB::table('question_shares')->get(['user_id', 'question_id'])
            ->map(static fn ($r): string => $r->user_id.':'.$r->question_id)->flip()->all();

        $rows = [];
        for ($n = 0; $n < $target; $n++) {
            $question = $order[($n * 31 + 17) % count($order)];
            $user = $users[($n * 19 + 13) % count($users)];
            if (isset($existing[$user.':'.$question])) {
                continue;
            }
            $existing[$user.':'.$question] = true;
            $rows[] = ['user_id' => $user, 'question_id' => $question, 'channel' => $channels[$n % 3], 'created_at' => $this->stamp($days)];
        }

        return $this->insert('question_shares', $rows);
    }

    /** @param  array<int, array<string, mixed>>  $rows */
    private function insert(string $table, array $rows): int
    {
        $inserted = 0;
        foreach (array_chunk($rows, 200) as $chunk) {
            $inserted += DB::table($table)->insertOrIgnore($chunk);
        }

        return $inserted;
    }
}
