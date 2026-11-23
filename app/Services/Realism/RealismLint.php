<?php

namespace App\Services\Realism;

use Illuminate\Support\Facades\DB;

/**
 * Audits published items against the realism rules.
 *
 * ABSOLUTE rules are judged on the batch itself. VARIANCE rules describe a
 * distribution, so they are judged against the last N published items (the corpus,
 * which includes the batch) — a single publish is therefore checked against the
 * archive rather than passing trivially. VARIANCE rules are skipped entirely when
 * the corpus is still smaller than variance_min_batch.
 */
class RealismLint
{
    private const ABSOLUTE = 'absolute';

    private const VARIANCE = 'variance';

    /** @var array<string,array{ok:bool,detail:string,group:string,skipped:bool}> */
    private array $checks = [];

    /**
     * @param  list<int>  $questionIds
     * @return array{ok:bool,checks:array<string,array{ok:bool,detail:string,group:string,skipped:bool}>,failed:list<string>}
     */
    public function lintBatch(array $questionIds): array
    {
        $cfg = config('realism.lint');
        $minBatch = (int) $cfg['variance_min_batch'];
        $window = max(1, (int) $cfg['variance_window']);

        $batchIds = array_values(array_unique(array_map('intval', $questionIds)));
        $corpusIds = $this->corpus($batchIds, $window);
        $corpusSize = count($corpusIds);

        $batch = $this->load($batchIds);
        $corpus = $this->load($corpusIds);

        $this->checks = [];
        $checks = &$this->checks;
        $add = function (string $name, string $group, bool $ok, string $detail) use (&$checks, $minBatch, $corpusSize): void {
            $skipped = $group === self::VARIANCE && $corpusSize < $minBatch;
            $checks[$name] = [
                'group' => $group,
                'skipped' => $skipped,
                'ok' => $skipped ? true : $ok,
                'detail' => $skipped ? $detail.' (skipped: corpus '.$corpusSize.' < '.$minBatch.')' : $detail,
            ];
        };

        // -- ABSOLUTE (batch only) -----------------------------------------
        $batch['authors'] = $batch['answers']->pluck('user_id')->unique()->filter()->values()->all();

        $dupeReplies = $batch['comments']->groupBy(fn ($c) => mb_strtolower(trim((string) $c->body)))
            ->filter(fn ($g) => $g->count() > 1)->count();
        $add('duplicate_replies', self::ABSOLUTE, $dupeReplies === 0, "{$dupeReplies} duplicate reply string(s).");

        $perAuthor = $batch['answers']->groupBy('user_id')->map->count()->sortDesc()->first() ?? 0;
        $add('author_batch_cap', self::ABSOLUTE, $perAuthor <= (int) $cfg['max_author_items_in_batch'],
            "max {$perAuthor} items by one author (cap {$cfg['max_author_items_in_batch']}).");

        $url = (string) config('realism.marketplace_link.url');
        $linkShare = $batch['answers']->count() ? $batch['answers']->filter(fn ($a) => str_contains((string) $a->body, $url))->count() / $batch['answers']->count() : 0;
        $add('marketplace_link_share', self::ABSOLUTE, $linkShare <= (float) $cfg['max_marketplace_link_share'] + 0.0001,
            sprintf('%.0f%% of answers carry the link (max %.0f%%).', $linkShare * 100, $cfg['max_marketplace_link_share'] * 100));

        $badJoin = 0;
        foreach ($batch['items'] as $item) {
            $joined = DB::table('users')->where('id', $item->user_id)->value('created_at');
            if ($joined && $item->published_at && strtotime((string) $joined) > strtotime((string) $item->published_at)) {
                $badJoin++;
            }
        }
        $add('author_join_order', self::ABSOLUTE, $badJoin === 0, "{$badJoin} author(s) joined after item time.");

        $ineligible = DB::table('users as u')->whereIn('u.id', $batch['authors'])->whereNull('u.email_verified_at')->count();
        $add('authors_eligible', self::ABSOLUTE, $ineligible === 0, "{$ineligible} ineligible author(s).");

        // Every question must have at least one answer — no zero-answer questions anywhere.
        $batchZero = $batch['items']->filter(fn ($i) => (int) ($batch['byQuestion']->get($i->id)?->count() ?? 0) === 0)->count();
        $add('no_zero_answers', self::ABSOLUTE, $batchZero === 0, "{$batchZero} answer-less item(s).");

        return $this->varianceChecks($add, $cfg, $corpus, $corpusIds, $corpusSize);
    }

    /**
     * The corpus: the batch plus the most recent other published items up to the window.
     *
     * @param  list<int>  $batchIds
     * @return list<int>
     */
    private function corpus(array $batchIds, int $window): array
    {
        if (count($batchIds) >= $window) {
            return $batchIds;
        }

        $recent = DB::table('questions')
            ->whereNotNull('published_at')->where('published_at', '<=', now())
            ->whereNotIn('id', $batchIds)
            ->orderByDesc('published_at')->limit($window - count($batchIds))
            ->pluck('id')->map(fn ($id) => (int) $id)->all();

        return array_values(array_unique(array_merge($batchIds, $recent)));
    }

    /**
     * @param  list<int>  $ids
     * @return array{items:\Illuminate\Support\Collection,answers:\Illuminate\Support\Collection,byQuestion:\Illuminate\Support\Collection,comments:\Illuminate\Support\Collection,authors:list<int>}
     */
    private function load(array $ids): array
    {
        $items = DB::table('questions')->whereIn('id', $ids)
            ->select('id', 'title', 'user_id', 'published_at', 'created_at')->get();
        $answers = DB::table('answers')->whereIn('question_id', $ids)
            ->select('id', 'question_id', 'user_id', 'body', 'created_at')
            ->whereNull('hidden_at')->whereNull('removed_at')->whereNotNull('published_at')->get();

        $comments = DB::table('answer_comments as c')->join('answers as a', 'a.id', '=', 'c.answer_id')
            ->whereIn('a.question_id', $ids)->whereNull('c.hidden_at')
            ->select('c.id', 'c.body', 'c.created_at')->get();

        return [
            'items' => $items,
            'answers' => $answers,
            'byQuestion' => $answers->groupBy('question_id'),
            'comments' => $comments,
            'authors' => $answers->pluck('user_id')->unique()->filter()->values()->all(),
        ];
    }

    /**
     * @param  callable(string,string,bool,string):void  $add
     * @param  array<string,mixed>  $cfg
     * @param  array<string,\Illuminate\Support\Collection|list<int>>  $corpus
     * @param  list<int>  $corpusIds
     * @return array{ok:bool,checks:array<string,array{ok:bool,detail:string,group:string,skipped:bool}>,failed:list<string>}
     */
    private function varianceChecks(callable $add, array $cfg, array $corpus, array $corpusIds, int $corpusSize): array
    {
        $items = $corpus['items'];
        $byQuestion = $corpus['byQuestion'];

        $counts = $items->map(fn ($i) => (int) ($byQuestion->get($i->id)?->count() ?? 0));
        $modalShare = $corpusSize > 0 ? ($counts->countBy()->sortDesc()->first() ?? 0) / max(1, $corpusSize) : 0;
        $add('answer_count_variance', self::VARIANCE, $modalShare <= (float) $cfg['max_same_answer_count_share'],
            sprintf('%.0f%% share one answer count over last %d (max %.0f%%).', $modalShare * 100, $corpusSize, $cfg['max_same_answer_count_share'] * 100));

        $firstTime = 0;
        foreach ($corpus['authors'] as $uid) {
            if (DB::table('answers')->where('user_id', $uid)->whereNotIn('question_id', $corpusIds)->count() === 0) {
                $firstTime++;
            }
        }
        $firstShare = count($corpus['authors']) ? $firstTime / count($corpus['authors']) : 0;
        $add('first_time_author_share', self::VARIANCE, $firstShare <= (float) $cfg['max_first_time_author_share'],
            sprintf('%.0f%% first-time authors in corpus (max %.0f%%).', $firstShare * 100, $cfg['max_first_time_author_share'] * 100));

        $singles = $counts->filter(fn ($c) => $c === 1)->count();
        $add('single_answer_presence', self::VARIANCE, $singles > 0, "{$singles} single-answer item(s) in corpus.");

        $gaps = [];
        foreach ($items as $item) {
            $first = $byQuestion->get($item->id)?->sortBy('created_at')->first();
            if ($first && $item->published_at) {
                $gaps[] = strtotime((string) $first->created_at) - strtotime((string) $item->published_at);
            }
        }
        $add('first_answer_gap_variance', self::VARIANCE, count(array_unique($gaps)) >= (int) $cfg['min_distinct_gaps'],
            count(array_unique($gaps)).' distinct first-answer gaps in corpus.');

        $titleLengths = $items->map(fn ($i) => mb_strlen((string) $i->title))->unique()->count();
        $add('title_length_variance', self::VARIANCE, $titleLengths >= (int) $cfg['min_distinct_title_lengths'],
            "{$titleLengths} distinct title lengths in corpus.");

        $failed = [];
        foreach ($this->checks as $name => $check) {
            if (! $check['ok']) {
                $failed[] = $name;
            }
        }

        return ['ok' => $failed === [], 'checks' => $this->checks, 'failed' => $failed];
    }
}
