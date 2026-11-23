<?php

namespace App\Http\Controllers;

use App\Services\AdminAudit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class AdminScheduledDiscussionController extends Controller
{
    public function index()
    {
        $items = DB::table('scheduled_discussions as s')
            ->leftJoin('questions as q', 'q.id', '=', 's.published_question_id')
            ->select('s.*', 'q.title as published_title')
            ->orderByRaw("CASE s.status WHEN 'scheduled' THEN 0 WHEN 'failed' THEN 1 ELSE 2 END")
            ->orderBy('s.scheduled_at')
            ->paginate(25);
        $items->through(function ($item) {
            $content = json_decode($item->payload, true) ?: [];
            $item->thread_title = $item->published_title ?: ($content['question']['title'] ?? 'Untitled discussion');
            $item->answer_count = count($content['answers'] ?? []);
            $item->reply_count = array_sum(array_map(static fn ($answer) => count($answer['replies'] ?? []), $content['answers'] ?? []));

            return $item;
        });

        return view('admin.scheduled-discussions.index', compact('items'));
    }

    public function create()
    {
        return view('admin.scheduled-discussions.form', $this->formData());
    }

    public function store(Request $request, AdminAudit $audit)
    {
        $payload = $this->validatedPayload($request);
        $id = DB::table('scheduled_discussions')->insertGetId([
            'scheduled_at' => $payload['scheduled_at'],
            'status' => 'scheduled',
            'payload' => json_encode($payload['content'], JSON_THROW_ON_ERROR),
            'created_by_admin_id' => Auth::guard('admin')->id(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $audit->record((int) Auth::guard('admin')->id(), 'discussion.scheduled', 'scheduled_discussion', $id, null, [
            'scheduled_at' => $payload['scheduled_at'],
            'title' => $payload['content']['question']['title'],
        ], 'Administrator scheduled a discussion thread.');

        return redirect(app_url('admin/scheduled-discussions'))->with('status', 'Discussion scheduled. It will publish automatically when due.');
    }

    public function edit(int $scheduledDiscussion)
    {
        $item = DB::table('scheduled_discussions')->where('id', $scheduledDiscussion)->first();
        abort_unless($item, 404);
        abort_if($item->status === 'published', 409, 'Published discussions cannot be edited as scheduled items.');

        $content = json_decode($item->payload, true, flags: JSON_THROW_ON_ERROR);
        $defaults = [
            'question' => $content['question'],
            'answers' => $content['answers'],
            'topic_ids' => $content['topic_ids'] ?? [],
        ];

        return view('admin.scheduled-discussions.form', array_merge($this->formData(), [
            'item' => $item,
            'defaults' => $defaults,
            'scheduledValue' => \Illuminate\Support\Carbon::parse($item->scheduled_at)->format('Y-m-d\TH:i'),
        ]));
    }

    public function update(int $scheduledDiscussion, Request $request, AdminAudit $audit)
    {
        $item = DB::table('scheduled_discussions')->where('id', $scheduledDiscussion)->first();
        abort_unless($item, 404);
        abort_if($item->status === 'published', 409, 'Published discussions cannot be changed.');

        $payload = $this->validatedPayload($request);
        DB::table('scheduled_discussions')->where('id', $item->id)->whereIn('status', ['scheduled', 'failed'])->update([
            'scheduled_at' => $payload['scheduled_at'],
            'status' => 'scheduled',
            'payload' => json_encode($payload['content'], JSON_THROW_ON_ERROR),
            'last_error' => null,
            'updated_at' => now(),
        ]);

        $audit->record((int) Auth::guard('admin')->id(), 'discussion.rescheduled', 'scheduled_discussion', $item->id, [
            'scheduled_at' => $item->scheduled_at,
            'status' => $item->status,
        ], [
            'scheduled_at' => $payload['scheduled_at'],
            'title' => $payload['content']['question']['title'],
            'status' => 'scheduled',
        ], 'Administrator edited or retried a scheduled discussion.');

        return redirect(app_url('admin/scheduled-discussions'))->with('status', 'Scheduled discussion saved.');
    }

    public function destroy(int $scheduledDiscussion, AdminAudit $audit)
    {
        $item = DB::transaction(function () use ($scheduledDiscussion) {
            $row = DB::table('scheduled_discussions')->where('id', $scheduledDiscussion)->lockForUpdate()->first();
            abort_unless($row, 404);
            abort_if($row->status === 'published', 409, 'Published discussions cannot be cancelled.');
            DB::table('scheduled_discussions')->where('id', $row->id)->delete();

            return $row;
        });

        $audit->record((int) Auth::guard('admin')->id(), 'discussion.cancelled', 'scheduled_discussion', $item->id, [
            'scheduled_at' => $item->scheduled_at,
            'status' => $item->status,
        ], null, 'Administrator cancelled a scheduled discussion.');

        return redirect(app_url('admin/scheduled-discussions'))->with('status', 'Scheduled discussion cancelled.');
    }

    private function formData(): array
    {
        $users = DB::table('users as u')->leftJoin('user_profile_details as p', 'p.user_id', '=', 'u.id')
            ->orderBy('u.username')->get(['u.id', 'u.username', 'p.country_code']);
        $topics = DB::table('topics')->orderBy('name')->get();

        return [
            'users' => $users,
            'topics' => $topics,
            'defaults' => [
                'question' => ['title' => '', 'body' => '', 'user_id' => '', 'author_name' => ''],
                'answers' => [['body' => '', 'user_id' => '', 'author_name' => '', 'replies' => []]],
                'topic_ids' => [],
            ],
            'scheduledValue' => now()->addHour()->format('Y-m-d\TH:i'),
        ];
    }

    /** @return array{scheduled_at:string,content:array<string,mixed>} */
    private function validatedPayload(Request $request): array
    {
        $data = $request->validate([
            'scheduled_at' => ['required', 'date_format:Y-m-d\TH:i', 'after:now'],
            'question' => ['required', 'array'],
            'question.title' => ['required', 'string', 'max:180'],
            'question.body' => ['required', 'string', 'max:15000'],
            'question.user_id' => ['nullable', 'integer', 'exists:users,id'],
            'question.author_name' => ['nullable', 'string', 'max:255'],
            'topic_ids' => ['nullable', 'array', 'max:8'],
            'topic_ids.*' => ['integer', 'exists:topics,id'],
            'answers' => ['required', 'array', 'min:1', 'max:20'],
            'answers.*.body' => ['required', 'string', 'max:15000'],
            'answers.*.user_id' => ['nullable', 'integer', 'exists:users,id'],
            'answers.*.author_name' => ['nullable', 'string', 'max:255'],
            'answers.*.replies' => ['nullable', 'array', 'max:30'],
            'answers.*.replies.*.body' => ['required', 'string', 'max:15000'],
            'answers.*.replies.*.user_id' => ['nullable', 'integer', 'exists:users,id'],
            'answers.*.replies.*.author_name' => ['nullable', 'string', 'max:255'],
        ]);

        $question = $data['question'];
        $this->requireAuthor($question, 'Question author', 'question.author_name');
        $answers = array_values($data['answers']);
        foreach ($answers as $answerIndex => &$answer) {
            $this->requireAuthor($answer, 'Answer '.($answerIndex + 1).' author', "answers.{$answerIndex}.author_name");
            $answer['replies'] = array_values($answer['replies'] ?? []);
            foreach ($answer['replies'] as $replyIndex => &$reply) {
                $this->requireAuthor($reply, 'Answer '.($answerIndex + 1).' reply '.($replyIndex + 1).' author', "answers.{$answerIndex}.replies.{$replyIndex}.author_name");
                $reply['body'] = trim(strip_tags($reply['body']));
            }
            unset($reply);
            $answer['body'] = trim(strip_tags($answer['body']));
        }
        unset($answer);

        $question['title'] = trim(strip_tags($question['title']));
        $question['body'] = trim(strip_tags($question['body']));
        foreach (['question.title' => $question['title'], 'question.body' => $question['body']] as $key => $value) {
            if ($value === '') {
                throw \Illuminate\Validation\ValidationException::withMessages([$key => ['This field cannot be empty.']]);
            }
        }
        foreach ($answers as $answerIndex => $answer) {
            if ($answer['body'] === '') {
                throw \Illuminate\Validation\ValidationException::withMessages(["answers.{$answerIndex}.body" => ['Answer body cannot be empty.']]);
            }
            foreach ($answer['replies'] as $replyIndex => $reply) {
                if ($reply['body'] === '') {
                    throw \Illuminate\Validation\ValidationException::withMessages(["answers.{$answerIndex}.replies.{$replyIndex}.body" => ['Reply body cannot be empty.']]);
                }
            }
        }

        return [
            'scheduled_at' => \Illuminate\Support\Carbon::createFromFormat('Y-m-d\TH:i', $data['scheduled_at'], config('app.timezone'))->format('Y-m-d H:i:s'),
            'content' => [
                'question' => $question,
                'answers' => $answers,
                'topic_ids' => array_values(array_unique(array_map('intval', $data['topic_ids'] ?? []))),
            ],
        ];
    }

    private function requireAuthor(array $entry, string $label, string $key): void
    {
        $authorName = ltrim(trim((string) ($entry['author_name'] ?? '')), '@');
        if (empty($entry['user_id']) && trim($authorName) === '') {
            throw \Illuminate\Validation\ValidationException::withMessages([
                $key => [$label.' must be an existing member or a named attribution.'],
            ]);
        }
    }
}
