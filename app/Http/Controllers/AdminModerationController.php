<?php

namespace App\Http\Controllers;

use App\Services\AdminAudit;
use App\Services\QaDraftService;
use App\Support\RankScore;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class AdminModerationController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate(['status' => ['nullable', 'in:pending_review,changes_requested,rejected,approved'], 'kind' => ['nullable', 'in:question,answer,comment']]);
        $status = $filters['status'] ?? 'pending_review';
        $items = DB::table('moderation_submissions as s')->leftJoin('users as u', 'u.id', '=', 's.user_id')->leftJoin('questions as q', 'q.id', '=', 's.question_id')
            ->select('s.*', 'u.username', 'q.title as parent_title')->where('s.status', $status)
            ->when($filters['kind'] ?? null, fn ($query, $kind) => $query->where('s.kind', $kind))
            ->orderBy('s.submitted_at')->orderBy('s.id')->paginate(30)->withQueryString();

        return view('admin.moderation.index', compact('items', 'status', 'filters'));
    }

    public function show(int $submission)
    {
        $item = DB::table('moderation_submissions as s')->leftJoin('users as u', 'u.id', '=', 's.user_id')->leftJoin('questions as q', 'q.id', '=', 's.question_id')
            ->select('s.*', 'u.username', 'u.email', 'q.title as parent_title')->where('s.id', $submission)->first();
        abort_unless($item, 404);
        $item->payload = json_decode($item->payload_json, true, 512, JSON_THROW_ON_ERROR);
        $topics = DB::table('topics')->orderBy('name')->get();

        return view('admin.moderation.show', compact('item', 'topics'));
    }

    public function approve(Request $request, int $submission, QaDraftService $drafts, AdminAudit $audit)
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        $item = DB::table('moderation_submissions')->where('id', $submission)->where('status', 'pending_review')->first();
        abort_unless($item, 404);
        if ($item->draft_id) {
            $result = $drafts->approvePendingDraft($submission, (int) Auth::guard('admin')->id());
            $this->notifyAuthor((int) $item->user_id, 'Your submission was approved', 'Your '.$item->kind.' passed review and is now published.', $result['type'], $result['id']);
            $emails = app(\App\Services\QuesviEmailNotifications::class);
            if ($result['type'] === 'question') {
                $question = DB::table('questions')->where('id', $result['id'])->first();
                if ($question) {
                    $topics = DB::table('topics as t')->join('question_topics as qt', 'qt.topic_id', '=', 't.id')->where('qt.question_id', $question->id)->orderBy('t.name')->pluck('t.name')->all();
                    $topicLabel = $topics ? implode(', ', $topics) : 'General';
                    $emails->followersOfUser((int) $question->user_id, 'followed_user_question', 'A user you follow asked a question', 'A user you follow asked a new question about '.$topicLabel.': '.$question->title, app_url('q/'.$question->id), $question->id);
                }
            } elseif ($result['type'] === 'answer') {
                $question = DB::table('questions')->where('id', $item->question_id)->first();
                if ($question) {
                    $url = app_url('answers/'.$result['id']);
                    $emails->followersOfQuestion((int) $question->id, 'followed_question_answer', 'A followed question received an answer', 'A new answer was posted on: '.$question->title, $url, $result['id']);
                }
            }
        } else {
            abort_unless($item->kind === 'comment', 422);
            $payload = json_decode($item->payload_json, true, 512, JSON_THROW_ON_ERROR);
            $created = DB::transaction(function () use ($item, $payload, $request, $audit, $data) {
                $answer = DB::table('answers')->where('id', $item->answer_id)->whereNotNull('published_at')->whereNull('hidden_at')->lockForUpdate()->first();
                abort_unless($answer, 409, 'The parent answer is no longer available.');
                $parent = null;
                if (! empty($payload['parent_id'])) {
                    $parent = DB::table('answer_comments')->where('id', $payload['parent_id'])->where('answer_id', $answer->id)->whereNull('hidden_at')->lockForUpdate()->first();
                    abort_unless($parent, 409, 'The parent reply is no longer available.');
                }
                $body = app(\App\Services\MediaService::class)->sanitizeReplyBody((string) ($payload['body'] ?? ''));
                $id = DB::table('answer_comments')->insertGetId(['answer_id' => $answer->id, 'user_id' => $item->user_id, 'parent_id' => $parent?->id, 'depth' => $parent ? (int) $parent->depth + 1 : 0, 'body' => $body, 'created_at' => now(), 'sanitized_at' => now()]);
                RankScore::forAnswer((int) $answer->id);
                DB::table('moderation_submissions')->where('id', $item->id)->update(['status' => 'approved', 'reviewed_by' => Auth::guard('admin')->id(), 'reviewed_at' => now(), 'updated_at' => now()]);
                foreach (array_unique([$answer->user_id, $parent?->user_id]) as $recipient) {
                    if ($recipient && (int) $recipient !== (int) $item->user_id) {
                        app(\App\Services\QuesviEmailNotifications::class)->recordNotification(['user_id' => $recipient, 'title' => 'New reply in a discussion', 'body' => 'A moderated reply was published in a discussion you participate in.', 'link' => app_url('comments/'.$id), 'target_type' => 'comment', 'target_id' => $id, 'is_read' => 0, 'created_at' => now()]);
                    }
                }
                $audit->record((int) Auth::guard('admin')->id(), 'content.approved', 'comment', $id, ['submission_id' => $item->id], ['status' => 'published'], $data['reason'] ?? null);

                return $id;
            });
            $this->notifyAuthor((int) $item->user_id, 'Your submission was approved', 'Your reply passed review and is now published.', 'comment', $created);
            app(\App\Services\BingIndexNow::class)->comment((int) $created);
        }

        return redirect(app_url('admin/moderation'))->with('status', 'Submission approved and published.');
    }

    public function decline(Request $request, int $submission, AdminAudit $audit)
    {
        $data = $request->validate(['action' => ['required', 'in:reject,request_changes'], 'reason' => ['required', 'string', 'min:3', 'max:1000']]);
        $item = DB::table('moderation_submissions')->where('id', $submission)->where('status', 'pending_review')->first();
        abort_unless($item, 404);
        $status = $data['action'] === 'reject' ? 'rejected' : 'changes_requested';
        DB::transaction(function () use ($item, $data, $status, $audit) {
            DB::table('moderation_submissions')->where('id', $item->id)->update(['status' => $status, 'review_reason' => $data['reason'], 'reviewed_by' => Auth::guard('admin')->id(), 'reviewed_at' => now(), 'updated_at' => now()]);
            if ($item->draft_id) {
                DB::table('qa_drafts')->where('id', $item->draft_id)->update(['status' => $status, 'updated_at' => now()]);
            }
            if ($item->user_id) {
                app(\App\Services\QuesviEmailNotifications::class)->recordNotification(['user_id' => $item->user_id, 'title' => $status === 'rejected' ? 'Your submission needs revision' : 'Changes requested for your submission', 'body' => $data['reason'], 'link' => app_url('drafts'), 'target_type' => 'moderation', 'target_id' => $item->id, 'is_read' => 0, 'created_at' => now()]);
            }
            $audit->record((int) Auth::guard('admin')->id(), 'content.'.$status, $item->kind, $item->id, ['status' => $item->status], ['status' => $status, 'reason' => $data['reason']], $data['reason']);
        });

        return redirect(app_url('admin/moderation'))->with('status', $status === 'rejected' ? 'Submission rejected with a reason for the author.' : 'Changes requested; the author can edit and resubmit.');
    }

    private function notifyAuthor(int $user, string $title, string $body, string $type, int $id): void
    {
        app(\App\Services\QuesviEmailNotifications::class)->recordNotification(['user_id' => $user, 'title' => $title, 'body' => $body, 'link' => $type === 'question' ? app_url('q/'.$id) : app_url($type === 'answer' ? 'answers/'.$id : 'comments/'.$id), 'target_type' => $type, 'target_id' => $id, 'is_read' => 0, 'created_at' => now()]);
    }
}
