<?php

namespace App\Http\Controllers;

use App\Services\ContentAccess;
use App\Services\ManagedMediaService;
use App\Services\QaDraftService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class DraftController extends Controller
{
    public function __construct(private QaDraftService $drafts, private ContentAccess $access, private ManagedMediaService $files) {}

    private function question(int $id, int $owner): object
    {
        $q = DB::table('questions')->where('id', $id)->first();
        abort_unless($q && $this->access->canQuestion($q, $owner), 404, 'Question unavailable.');
        abort_if((int) $q->user_id === $owner, 403, 'You cannot answer your own question.');

        return $q;
    }

    public function ask(Request $request)
    {
        return $this->form($request, null, null);
    }

    public function answer(Request $request, int $question)
    {
        return $this->form($request, null, $this->question($question, (int) $request->user()->id));
    }

    public function index(Request $request)
    {
        $drafts = DB::table('qa_drafts')->where('user_id', $request->user()->id)->whereIn('status', ['draft', 'pending_review', 'changes_requested', 'rejected'])->orderByDesc('updated_at')->orderByDesc('id')->paginate(20);

        return response()->view('drafts.index', compact('drafts'))->header('Cache-Control', 'private, no-store');
    }

    public function edit(Request $request, string $draft)
    {
        $row = $this->drafts->owned($draft, (int) $request->user()->id);
        if ($row->status === 'published') {
            return redirect($this->destination(['type' => $row->published_type, 'id' => $row->published_id]));
        }if ($row->status === 'pending_review') {
            return redirect(app_url('drafts'))->with('status', 'This submission is waiting for verification. You can open it after a moderator requests changes.');
        }abort_unless(in_array($row->status, ['draft', 'changes_requested', 'rejected'], true), 404);
        $question = $row->kind === 'answer' ? $this->question((int) $row->question_id, (int) $request->user()->id) : null;

        return $this->form($request, $row, $question);
    }

    private function form(Request $request, ?object $draft, ?object $question)
    {
        $payload = $draft ? $this->drafts->payload($draft) : ['title' => '', 'content' => '', 'audience' => $question?->audience ?? 'public', 'topic_ids' => [], 'attachment_ids' => [], 'featured_index' => null];
        $kind = $draft?->kind ?? ($question ? 'answer' : 'question');
        $items = $draft ? $this->files->draftItems($draft) : [];
        $topics = DB::table('topics')->orderBy('name')->get();

        return response()->view('drafts.form', compact('draft', 'question', 'payload', 'kind', 'items', 'topics'))->header('Cache-Control', 'private, no-store');
    }

    public function submit(Request $request)
    {
        $data = $request->validate(['intent' => ['required', 'in:save,preview,publish']]);

        return $this->perform($request, $data['intent']);
    }

    private function bound(Request $request, string $id): void
    {
        $draft = $this->drafts->owned($id, (int) $request->user()->id);
        $request->merge(['draft_id' => $id, 'kind' => $draft->kind, 'question_id' => $draft->question_id]);
    }

    public function save(Request $request, string $draft)
    {
        $this->bound($request, $draft);

        return $this->perform($request, 'save');
    }

    public function publish(Request $request, string $draft)
    {
        $this->bound($request, $draft);

        return $this->perform($request, 'publish');
    }

    public function discard(Request $request, string $draft)
    {
        $this->bound($request, $draft);

        return $this->perform($request, 'discard');
    }

    public function upload(Request $request)
    {
        $request->validate(['draft_id' => ['required', 'uuid']]);
        $this->bound($request, $request->input('draft_id'));
        if ($request->hasFile('file')) {
            $request->files->set('media', [$request->file('file')]);
        }

return $this->perform($request, 'save', true);
    }

    private function perform(Request $request, string $action, bool $upload = false)
    {
        try {
            $result = $this->drafts->execute($request, $action);
        } catch (HttpExceptionInterface $error) {
            if ($error->getStatusCode() !== 409) {
                throw $error;
            }$draftUrl = $request->input('draft_id') ? app_url('drafts/'.$request->input('draft_id')) : app_url('drafts');
            if ($request->expectsJson()) {
                return response()->json(['error' => $error->getMessage(), 'message' => $error->getMessage(), 'draft_url' => $draftUrl], 409)->header('Cache-Control', 'private, no-store');
            }

return response()->view('drafts.conflict', ['message' => $error->getMessage(), 'draftUrl' => $draftUrl, 'submitted' => $request->only('title', 'content')], 409)->header('Cache-Control', 'private, no-store');
        } catch (ValidationException $error) {
            throw $error;
        } catch (\Throwable $error) {
            logger()->error('Q&A draft operation failed.', ['exception_class' => get_class($error)]);
            $message = 'We could not complete this operation. Your input is retained; review it and retry with the same operation key.';
            if ($request->expectsJson()) {
                return response()->json(['error' => $message, 'message' => $message], 500)->header('Cache-Control', 'private, no-store');
            }

return back(303)->withErrors(['publication' => $message])->withInput($request->except('_token', 'media', 'featured_image'));
        }
        $result['url'] = $result['status'] === 'published' ? $this->destination($result) : app_url('drafts/'.$result['draft_id']);
        $result['preview_url'] = app_url('drafts/'.$result['draft_id'].'/preview');
        if ($upload) {
            $row = $this->drafts->owned($result['draft_id'], (int) $request->user()->id);
            $result['attachments'] = $this->files->draftItems($row);
        }
        if ($request->expectsJson()) {
            return response()->json($result)->header('Cache-Control', 'private, no-store');
        }
        if ($result['status'] === 'discarded') {
            return redirect(app_url('drafts'))->with('status', 'Draft discarded. Only its unclaimed managed attachments were removed.');
        }
        if ($result['status'] === 'published') {
            return redirect($result['url'])->with('status', ! empty($result['replayed']) ? 'This publication was already completed; the original result is shown.' : 'Your '.$result['type'].' has been published.');
        }
        if ($result['status'] === 'pending_review') {
            return redirect(app_url('drafts'))->with('status', 'Your submission is waiting for verification. It will become visible after moderator approval.');
        }

        return redirect($action === 'preview' ? app_url('drafts/'.$result['draft_id'].'/preview') : $result['url'])->with('status', 'Draft saved privately.');
    }

    public function preview(Request $request, string $draft)
    {
        $row = $this->drafts->owned($draft, (int) $request->user()->id);
        abort_unless($row->status === 'draft', 404);
        $payload = $this->drafts->payload($row);
        $question = $row->kind === 'answer' ? $this->question((int) $row->question_id, (int) $request->user()->id) : null;
        $selected = $payload['attachment_ids'] ?? [];
        $items = array_values(array_filter($this->files->draftItems($row), fn ($item) => in_array($item['id'], $selected, true)));

        return response()->view('drafts.preview', ['draft' => $row, 'payload' => $payload, 'question' => $question, 'items' => $items])->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow');
    }

    private function destination(array $result): string
    {
        if ($result['type'] === 'question') {
            $q = DB::table('questions')->find($result['id']);

            return $q && $q->audience === 'public' ? $this->access->questionUrl($q) : app_url('dashboard?section=question&id='.$result['id']);
        }

return app_url('answers/'.$result['id']);
    }
}
