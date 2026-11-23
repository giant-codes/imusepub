<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Sends eligible public URLs to Bing through the IndexNow protocol. */
class BingIndexNow
{
    public function __construct(
        private ContentAccess $access,
        private AdminSettings $settings,
    ) {}

    public function question(int $questionId): void
    {
        if (! $this->ready()) {
            return;
        }

        $question = DB::table('questions as q')
            ->where('q.id', $questionId)->where('q.audience', 'public')
            ->whereNotNull('q.published_at')->whereNull('q.hidden_at')
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('question_seo as qs')->whereColumn('qs.question_id', 'q.id')->where('qs.noindex', true))
            ->whereRaw('NOT ((SELECT COUNT(*) FROM answers a WHERE a.question_id = q.id AND a.hidden_at IS NULL AND a.removed_at IS NULL AND a.published_at IS NOT NULL) = 0 AND CHAR_LENGTH(TRIM(COALESCE(q.body, \'\'))) < 120)')
            ->first(['q.id', 'q.title', 'q.slug']);

        if (! $question) {
            return;
        }

        $urls = [$this->access->questionUrl($question)];

        // A question can make an already-visible topic hub meet its sitemap threshold.
        DB::table('topics as t')->join('question_topics as qt', 'qt.topic_id', '=', 't.id')
            ->leftJoin('topic_admin_metadata as m', 'm.topic_id', '=', 't.id')
            ->where('qt.question_id', $questionId)->where(fn ($query) => $query->whereNull('m.hidden')->orWhere('m.hidden', false))
            ->whereRaw('(SELECT COUNT(*) FROM question_topics qt2 JOIN questions q2 ON q2.id = qt2.question_id WHERE qt2.topic_id = t.id AND q2.hidden_at IS NULL AND q2.published_at IS NOT NULL AND q2.audience = \'public\') >= '.SitemapBuilder::TAG_MIN)
            ->get(['t.slug'])->each(fn ($topic) => $urls[] = app_url('topics/'.$topic->slug));

        $this->submit($urls);
    }

    public function answer(int $answerId): void
    {
        if (! $this->ready()) {
            return;
        }

        $answer = DB::table('answers as a')->join('questions as q', 'q.id', '=', 'a.question_id')
            ->where('a.id', $answerId)->where('a.audience', 'public')->whereNotNull('a.published_at')->whereNull('a.hidden_at')
            ->where('q.audience', 'public')->whereNotNull('q.published_at')->whereNull('q.hidden_at')
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('question_seo as qs')->whereColumn('qs.question_id', 'q.id')->where('qs.noindex', true))
            ->whereRaw('(SELECT COUNT(*) FROM answer_comments c WHERE c.answer_id = a.id AND c.hidden_at IS NULL AND c.removed_at IS NULL) >= '.SitemapBuilder::REPLY_MIN)
            ->first(['a.id']);

        if ($answer) {
            $this->submit([app_url('answers/'.$answer->id.'/comments')]);
        }
    }

    public function comment(int $commentId): void
    {
        $answerId = (int) DB::table('answer_comments')->where('id', $commentId)->value('answer_id');
        if ($answerId > 0) {
            $this->answer($answerId);
        }
    }

    private function ready(): bool
    {
        $host = strtolower((string) (parse_url(config('app.url'), PHP_URL_HOST) ?: ''));

        return $this->settings->publicIndexingAllowed()
            && app(SitemapBuilder::class)->enabled()
            && str_starts_with((string) config('app.url'), 'https://')
            && str_contains($host, '.')
            && ! str_ends_with($host, '.local')
            && ! str_ends_with($host, '.localhost')
            && (string) config('services.indexnow.key') !== '';
    }

    /** @param list<string> $urls */
    private function submit(array $urls): void
    {
        $urls = array_values(array_unique(array_filter($urls, fn ($url) => is_string($url) && str_starts_with($url, 'https://'))));
        if ($urls === []) {
            return;
        }

        try {
            $key = (string) config('services.indexnow.key');
            $host = (string) parse_url(config('app.url'), PHP_URL_HOST);
            $response = Http::acceptJson()->asJson()->timeout(3)->post('https://www.bing.com/indexnow', [
                'host' => $host,
                'key' => $key,
                'keyLocation' => 'https://'.$host.'/'.$key.'.txt',
                'urlList' => $urls,
            ]);

            if (! $response->successful() && $response->status() !== 202) {
                Log::notice('Bing IndexNow rejected a URL notification.', ['status' => $response->status(), 'count' => count($urls)]);
            }
        } catch (Throwable $error) {
            Log::notice('Bing IndexNow notification failed.', ['message' => $error->getMessage(), 'count' => count($urls)]);
        }
    }
}
