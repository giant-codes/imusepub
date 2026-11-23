<?php

namespace App\Jobs;

use App\Services\BingIndexNow;
use App\Services\QuesviEmailNotifications;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * All post-publish side effects (follower emails + IndexNow) for one published
 * item. Queued so SMTP latency never sits on the publish path; a failure is
 * logged and swallowed so it can never un-publish a committed item.
 */
class SendScheduledDiscussionNotifications implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    /** @param array<string,mixed> $published */
    public function __construct(public array $published) {}

    public function handle(): void
    {
        try {
            $this->sendEmails();
            $this->sendIndexNow();
        } catch (Throwable $exception) {
            Log::warning('Scheduled discussion notification failed.', [
                'question_id' => $this->published['question_id'] ?? null,
                'exception' => $exception,
            ]);
        }
    }

    private function sendEmails(): void
    {
        $emails = app(QuesviEmailNotifications::class);
        $questionId = (int) ($this->published['question_id'] ?? 0);
        $title = (string) ($this->published['title'] ?? '');

        if (! empty($this->published['question_user_id'])) {
            $topicNames = DB::table('topics as t')->join('question_topics as qt', 'qt.topic_id', '=', 't.id')
                ->where('qt.question_id', $questionId)->orderBy('t.name')->pluck('t.name')->all();
            $topicLabel = $topicNames ? implode(', ', $topicNames) : 'General';
            $emails->followersOfUser(
                (int) $this->published['question_user_id'],
                'followed_user_question',
                'A user you follow asked a question',
                'A user you follow asked a new question about '.$topicLabel.': '.$title,
                app_url('q/'.$questionId),
                $questionId
            );
        }

        foreach ((array) ($this->published['answer_ids'] ?? []) as $answer) {
            $emails->followersOfQuestion(
                $questionId,
                'followed_question_answer',
                'A followed question received an answer',
                'A new answer was posted on: '.$title,
                app_url('answers/'.$answer['id']),
                $answer['id']
            );
            if (! empty($this->published['question_user_id']) && (int) $this->published['question_user_id'] !== (int) ($answer['user_id'] ?? 0)) {
                $emails->sendToUsers(
                    [(int) $this->published['question_user_id']],
                    'own_question_answer',
                    'Someone answered your question',
                    'A new answer was posted on: '.$title,
                    'answer:'.$answer['id'],
                    app_url('answers/'.$answer['id'])
                );
            }
        }
    }

    private function sendIndexNow(): void
    {
        $indexNow = app(BingIndexNow::class);
        $indexNow->question((int) ($this->published['question_id'] ?? 0));
        foreach ((array) ($this->published['answer_ids'] ?? []) as $answer) {
            $indexNow->answer((int) $answer['id']);
        }
    }
}
