<?php

namespace App\Http\Controllers;

use App\Services\ContentAccess;
use App\Services\ManagedMediaService;
use App\Services\MediaService;
use App\Services\QaDraftService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class QuestionController extends Controller
{
    public function __construct(private ContentAccess $access, private ManagedMediaService $files, private MediaService $media, private QaDraftService $drafts) {}

    public function index(Request $request)
    {
        return app(QuesviController::class)->memberQuestions($request);
    }

    public function show(Request $request)
    {
        return app(QuesviController::class)->show($request, $request->integer('id'), false);
    }

    private function visibleQuestion(int $id, int $viewer, bool $lock = false): object
    {
        $query = DB::table('questions')->where('id', $id);
        if ($lock) {
            $query->lockForUpdate();
        }$q = $query->first();
        abort_unless($q && $this->access->canQuestion($q, $viewer), 404, 'Question unavailable.');

        return $q;
    }

    private function editable(object $row, int $owner): void
    {
        abort_unless((int) $row->user_id === $owner, 403, 'You can edit only your own content.');
        abort_if((int) $row->edited_once === 1, 403, 'This content has already used its one published edit.');
    }

    private function immutable(Request $request, object $row): void
    {
        foreach (['audience', 'published_at', 'hidden_at'] as $field) {
            if ($request->exists($field) && $request->input($field) !== null && (! is_scalar($request->input($field)) || (string) $request->input($field) !== (string) $row->$field)) {
                throw ValidationException::withMessages([$field => 'Published audience and publication/moderation state cannot be changed by an edit.']);
            }
        }
        foreach (['publication_state', 'moderation_state', 'status'] as $field) {
            if ($request->exists($field)) {
                throw ValidationException::withMessages([$field => 'This state is controlled by publication and moderation.']);
            }
        }
    }

    private function audience(Request $request): string
    {
        $request->validate(['audience' => ['nullable', 'in:public,members']]);
        return 'public';
    }

    private function rules(string $kind): array
    {
        return ['media' => ['nullable', 'array', 'max:8'], 'media.*' => ['file', 'mimetypes:image/jpeg,image/png,image/gif,image/webp'.($kind === 'question' ? ',video/mp4,video/webm,video/ogg' : ''), 'max:51200'], 'featured_image' => ['nullable', 'file', 'mimetypes:image/jpeg,image/png,image/gif,image/webp', 'max:10240'], 'featured_url' => ['nullable', 'string', 'max:2000'], 'remove_media' => ['nullable', 'array', 'max:8'], 'remove_media.*' => ['string', 'max:2000'], 'featured_index' => ['nullable', 'integer', 'min:0', 'max:7']];
    }

    private function body(array $data, string $title, ?object $current = null): string
    {
        if (! array_key_exists('body', $data)) {
            return $current ? ($current->body === '0' ? '0' : ($current->body === $current->title ? $title : $current->body)) : $title;
        }
        $value = trim((string) $data['body']);

        return $value === '' ? $title : $value;
    }

    public function edit(Request $request)
    {
        $q = $this->visibleQuestion($request->integer('id'), (int) $request->user()->id);
        $this->editable($q, (int) $request->user()->id);

        return view('questions.edit', ['question' => $q, 'user' => $request->user(), 'section' => 'questions', 'topics' => DB::table('topics')->orderBy('name')->get(), 'selectedTopics' => DB::table('question_topics')->where('question_id', $q->id)->pluck('topic_id')->all()]);
    }

    public function answerEdit(Request $request)
    {
        $a = DB::table('answers')->where('id', $request->integer('id'))->first();
        abort_unless($a && $this->access->canAnswer($a, (int) $request->user()->id), 404, 'Answer unavailable.');
        $this->editable($a, (int) $request->user()->id);

        return view('questions.answer-edit', ['answer' => $a, 'user' => $request->user(), 'section' => 'questions']);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['title' => ['required', 'string', 'max:180'], 'body' => ['nullable', 'string', 'max:15000'], 'topics_present' => ['nullable', 'boolean'], 'topic_ids' => ['nullable', 'array', 'max:3'], 'topic_ids.*' => ['integer', 'exists:topics,id']] + $this->rules('question'));
        $audience = $this->audience($request);
        $this->drafts->submitForReview($request, 'question', $data + ['audience' => $audience, 'content' => $this->body($data, trim($data['title']))]);

        return redirect(app_url('drafts'))->with('status', 'Your question is waiting for verification. It will be published after moderator approval.');
    }

    public function update(Request $request)
    {
        $data = $request->validate(['question_id' => ['required', 'integer', 'min:1'], 'title' => ['required', 'string', 'max:180'], 'body' => ['nullable', 'string', 'max:15000'], 'topics_present' => ['nullable', 'boolean'], 'topic_ids' => ['nullable', 'array', 'max:3'], 'topic_ids.*' => ['integer', 'exists:topics,id']] + $this->rules('question'));
        $paths = [];
        try {
            DB::transaction(function () use ($request, $data, &$paths) {
                $q = $this->visibleQuestion($data['question_id'], (int) $request->user()->id, true);
                $this->editable($q, (int) $request->user()->id);
                $this->immutable($request, $q);
                $items = $this->files->publishedGallery($q->media_json, $data['remove_media'] ?? []);
                $upload = $request->file('media', []);
                if ($request->hasFile('featured_image')) {
                    array_unshift($upload, $request->file('featured_image'));
                }$new = $this->files->uploadMany($upload, (int) $request->user()->id, 'question', null, 'question', (int) $q->id, $paths);
                $items = array_merge($items, $new);
                if (count($items) > 8) {
                    throw ValidationException::withMessages(['media' => 'Keep at most eight attachments.']);
                }$featured = array_key_exists('featured_index', $data) ? $data['featured_index'] : $q->featured_index;
                if ($request->exists('featured_url')) {
                    $featured = -1;
                    foreach ($items as $position => $item) {
                        if ($item['url'] === $request->input('featured_url')) {
                            $featured = $position;
                        }
                    }
                }if ($request->hasFile('featured_image')) {
                    $featured = count($items) - count($new);
                }if ($featured !== null && $featured >= 0 && (! isset($items[$featured]) || $items[$featured]['type'] !== 'image')) {
                    throw ValidationException::withMessages(['featured_index' => 'Choose a gallery image.']);
                }DB::table('questions')->where('id', $q->id)->update(['title' => trim($data['title']), 'body' => $this->body($data, trim($data['title']), $q), 'media_json' => $this->media->encode($items), 'featured_index' => $featured, 'edited_once' => 1]);
                if (array_key_exists('topic_ids', $data) || $request->boolean('topics_present')) {
                    DB::table('question_topics')->where('question_id', $q->id)->delete();
                    $this->drafts->topics($q->id, $data['topic_ids'] ?? []);
                }
            });
        } catch (Throwable $e) {
            $this->files->rollback($paths);
            throw $e;
        }

        return redirect(app_url('dashboard?section=question&id='.$data['question_id']))->with('status', 'Your question has been updated.');
    }

    public function answer(Request $request)
    {
        $data = $request->validate(['question_id' => ['required', 'integer', 'min:1'], 'body' => ['required', 'string', 'max:15000']] + $this->rules('answer'));
        $audience = $this->audience($request);
        $body = $this->drafts->validateText($data['body'], 'body');
        $this->files->validateReferences($body, (int) $request->user()->id, $audience);
        $q = $this->visibleQuestion((int) $data['question_id'], (int) $request->user()->id);
        abort_if((int) $q->user_id === (int) $request->user()->id, 403, 'You cannot answer your own question.');
        $this->drafts->submitForReview($request, 'answer', $data + ['body' => $body, 'audience' => $audience], (int) $q->id);

        return redirect(app_url('drafts'))->with('status', 'Your answer is waiting for verification. It will be published after moderator approval.');
    }

    public function updateAnswer(Request $request)
    {
        $data = $request->validate(['answer_id' => ['required', 'integer', 'min:1'], 'question_id' => ['nullable', 'integer', 'min:1'], 'body' => ['required', 'string', 'max:15000']] + $this->rules('answer'));
        $body = $this->drafts->validateText($data['body'], 'body');
        $paths = [];
        $questionId = 0;
        try {
            DB::transaction(function () use ($request, $data, $body, &$paths, &$questionId) {
                $a = DB::table('answers')->where('id', $data['answer_id'])->lockForUpdate()->first();
                abort_unless($a && $this->access->canAnswer($a, (int) $request->user()->id), 404, 'Answer unavailable.');
                $this->editable($a, (int) $request->user()->id);
                $this->immutable($request, $a);
                if (isset($data['question_id'])) {
                    abort_unless((int) $data['question_id'] === (int) $a->question_id, 422);
                }$this->files->validateReferences($body, (int) $request->user()->id, $a->audience);
                $questionId = $a->question_id;
                $items = $this->files->publishedGallery($a->media_json, $data['remove_media'] ?? []);
                $items = array_merge($items, $this->files->uploadMany($request->file('media', []), (int) $request->user()->id, 'answer', null, 'answer', (int) $a->id, $paths));
                if (count($items) > 8) {
                    throw ValidationException::withMessages(['media' => 'Keep at most eight images.']);
                }DB::table('answers')->where('id', $a->id)->update(['body' => $body, 'media_json' => $this->media->encode($items), 'edited_once' => 1]);
            });
        } catch (Throwable $e) {
            $this->files->rollback($paths);
            throw $e;
        }

        return redirect(app_url('dashboard?section=question&id='.$questionId))->with('status', 'Your answer has been updated.');
    }

    public function follow(Request $request)
    {
        return $this->setFollowing($request, true);
    }

    public function unfollow(Request $request)
    {
        return $this->setFollowing($request, false);
    }

    private function setFollowing(Request $request, bool $follow)
    {
        $data = $request->validate(['question_id' => ['required', 'integer', 'min:1']]);
        $question = $this->visibleQuestion($data['question_id'], (int) $request->user()->id);
        $where = ['question_id' => $data['question_id'], 'user_id' => $request->user()->id];
        if ($follow) {
            DB::table('question_followers')->insertOrIgnore($where + ['created_at' => now()]);
            if ($question->user_id && (int) $question->user_id !== (int) $request->user()->id) {
                DB::table('user_followers')->insertOrIgnore(['user_id' => $question->user_id, 'follower_user_id' => $request->user()->id, 'created_at' => now()]);
            }
        } else {
            DB::table('question_followers')->where($where)->delete();
        }

return redirect(app_url('dashboard?section=question&id='.$data['question_id']))->with('status', $follow ? 'Question followed. You also follow its Dark Quora asker.' : 'Question unfollowed. Your author follow remains unchanged.');
    }

    public function suggestions(Request $request)
    {
        $query = $this->access->scopeQuestions(DB::table('questions as q'), (int) $request->user()->id);
        $questions = $query->join('users as u', 'u.id', '=', 'q.user_id')->select('q.id','q.title','q.user_id','u.username')->orderByDesc('q.published_at')->orderByDesc('q.id')->limit(4)->get();
        $html = $questions->isEmpty() ? '<li>No questions yet.</li>' : '';
        foreach ($questions as $q) {
            $userIdentity = view('components.user-identity', ['username' => $q->username, 'userId' => $q->user_id])->render();
            $html .= '<li><a href="'.e(app_url('dashboard?section=question&id='.$q->id)).'">'.e($q->title).'</a><span class="suggested-meta">Asked by '.$userIdentity.'</span></li>';
        }

return response()->json(['html' => $html])->header('Cache-Control','private, no-store');
    }
}
