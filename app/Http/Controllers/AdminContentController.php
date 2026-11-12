<?php

namespace App\Http\Controllers;

use App\Services\AdminAudit;
use App\Services\BingIndexNow;
use App\Support\LikeCount;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class AdminContentController extends Controller
{
    private function table(string $type): string
    {
        return match ($type) {'question' => 'questions', 'answer' => 'answers', 'comment' => 'answer_comments', default => abort(404)};
    }

    public function index(Request $request)
    {
        $filters = $request->validate(['type' => ['nullable', 'in:question,answer,comment'], 'q' => ['nullable', 'string', 'max:120']]);
        $type = $filters['type'] ?? 'question';
        $table = $this->table($type);
        $query = DB::table($table.' as c')->leftJoin('users as u', 'u.id', '=', 'c.user_id')->leftJoin('imported_discussion_authors as ia', 'ia.id', '=', 'c.imported_author_id')->select('c.id', 'c.user_id', 'c.imported_author_id', 'c.created_at', 'c.hidden_at', 'u.username', 'ia.display_name as imported_username');
        if ($type === 'question') {
            $query->addSelect('c.title as content')->when($filters['q'] ?? null, fn ($q, $term) => $q->where('c.title', 'like', '%'.$term.'%'));
        } elseif ($type === 'answer') {
            $query->join('questions as p', 'p.id', '=', 'c.question_id')->addSelect('c.body as content', 'p.title as parent_title')->when($filters['q'] ?? null, fn ($q, $term) => $q->where('c.body', 'like', '%'.$term.'%')->orWhere('p.title', 'like', '%'.$term.'%'));
        } else {
            $query->join('answers as a', 'a.id', '=', 'c.answer_id')->join('questions as p', 'p.id', '=', 'a.question_id')->addSelect('c.body as content', 'p.title as parent_title')->when($filters['q'] ?? null, fn ($q, $term) => $q->where('c.body', 'like', '%'.$term.'%')->orWhere('p.title', 'like', '%'.$term.'%'));
        }
        $items = $query->orderByDesc('c.id')->paginate(30)->withQueryString();

        return view('admin.content.index', compact('items', 'type', 'filters'));
    }

    public function create()
    {
        $users = DB::table('users as u')->leftJoin('user_profile_details as p', 'p.user_id', '=', 'u.id')->orderBy('u.username')->get(['u.id', 'u.username', 'p.country_code']);
        $questions = DB::table('questions')->whereNotNull('published_at')->whereNull('hidden_at')->orderByDesc('id')->limit(1000)->get(['id','title']);
        $answers = DB::table('answers as a')->join('questions as q','q.id','=','a.question_id')->whereNotNull('a.published_at')->whereNull('a.hidden_at')->orderByDesc('a.id')->limit(1000)->get(['a.id','a.body','q.title as question_title']);
        $topics = DB::table('topics')->orderBy('name')->get();
        return view('admin.content.create', compact('users','questions','answers','topics'));
    }

    public function store(Request $request, AdminAudit $audit)
    {
        $data = $request->validate([
            'kind' => ['required','in:question,answer,comment'], 'user_id' => ['nullable','integer','exists:users,id'],
            'author_name' => ['nullable','string','max:255'], 'question_id' => ['nullable','integer','exists:questions,id'],
            'answer_id' => ['nullable','integer','exists:answers,id'], 'parent_id' => ['nullable','integer','exists:answer_comments,id'],
            'title' => ['nullable','string','max:180'], 'body' => ['required','string','max:15000'],
            'topic_ids' => ['nullable','array','max:8'], 'topic_ids.*' => ['integer','exists:topics,id'],
        ]);
        abort_if(empty($data['user_id']) && trim((string)($data['author_name'] ?? '')) === '', 422, 'Choose an existing member or enter an attribution name.');
        $type = $data['kind'];
        if ($type !== 'question') abort_if(empty($data['question_id']), 422, 'Choose the parent question.');
        if ($type === 'comment') abort_if(empty($data['answer_id']), 422, 'Choose the parent answer.');
        $identityId = null;
        $identityStatus = null;
        if (empty($data['user_id'])) {
            $name = ltrim(trim($data['author_name']), '@');
            abort_if($name === '', 422, 'Enter a username or attribution name.');
            $scopeHash = hash('sha256', 'quesvi-admin-authored');
            $authorKey = hash('sha256', mb_strtolower($name));
            DB::table('imported_discussion_authors')->insertOrIgnore(['source_scope_hash' => $scopeHash, 'source_author_key' => $authorKey, 'display_name' => '@'.$name, 'created_at' => now()]);
            $identityId = DB::table('imported_discussion_authors')->where('source_scope_hash', $scopeHash)->where('source_author_key', $authorKey)->value('id');
            $identityStatus = 'recognized';
        }
        $body = trim(strip_tags($data['body']));
        $row = ['user_id'=>$data['user_id'] ?? null,'imported_author_id'=>$identityId,'imported_author_status'=>$identityStatus,'body'=>$body,'created_at'=>now(),'hidden_at'=>null];
        if ($type === 'question') {
            abort_if(trim((string)($data['title'] ?? '')) === '', 422, 'Question title is required.');
            $id = DB::table('questions')->insertGetId($row + ['title'=>unique_question_title(trim($data['title'])),'media_json'=>null,'edited_once'=>0,'audience'=>'public','published_at'=>now(),'featured_index'=>null]);
            foreach (array_unique($data['topic_ids'] ?? []) as $topicId) DB::table('question_topics')->insertOrIgnore(['question_id'=>$id,'topic_id'=>$topicId]);
        } elseif ($type === 'answer') {
            $parent = DB::table('questions')->where('id',$data['question_id'])->whereNotNull('published_at')->whereNull('hidden_at')->first();
            abort_unless($parent,404);
            $id = DB::table('answers')->insertGetId($row + ['question_id'=>$parent->id,'media_json'=>null,'edited_once'=>0,'audience'=>'public','published_at'=>now()]);
        } else {
            $answer = DB::table('answers')->where('id',$data['answer_id'])->where('question_id',$data['question_id'])->whereNotNull('published_at')->whereNull('hidden_at')->first();
            abort_unless($answer,404);
            $depth = 0;
            if (!empty($data['parent_id'])) { $parent=DB::table('answer_comments')->where('id',$data['parent_id'])->where('answer_id',$answer->id)->whereNull('hidden_at')->first(); abort_unless($parent,404); $depth=(int)$parent->depth+1; abort_if($depth>3,422,'Reply nesting limit reached.'); }
            $id = DB::table('answer_comments')->insertGetId($row + ['answer_id'=>$answer->id,'parent_id'=>$data['parent_id'] ?? null,'depth'=>$depth,'edited_once'=>0]);
        }
        $emails = app(\App\Services\QuesviEmailNotifications::class);
        if ($type === 'question' && ! empty($data['user_id'])) {
            $topics = DB::table('topics as t')->join('question_topics as qt', 'qt.topic_id', '=', 't.id')->where('qt.question_id', $id)->orderBy('t.name')->pluck('t.name')->all();
            $topicLabel = $topics ? implode(', ', $topics) : 'General';
            $emails->followersOfUser((int) $data['user_id'], 'followed_user_question', 'A user you follow asked a question', 'A user you follow asked a new question about '.$topicLabel.': '.trim($data['title']), app_url('q/'.$id), $id);
        } elseif ($type === 'answer') {
            $question = DB::table('questions')->where('id', $data['question_id'])->first();
            if ($question) {
                $url = app_url('answers/'.$id);
                $emails->followersOfQuestion((int) $question->id, 'followed_question_answer', 'A followed question received an answer', 'A new answer was posted on: '.$question->title, $url, $id);
                if ($question->user_id && (int) $question->user_id !== (int) ($data['user_id'] ?? 0)) {
                    $emails->sendToUsers([(int) $question->user_id], 'own_question_answer', 'Someone answered your question', 'A new answer was posted on: '.$question->title, 'answer:'.$id, $url);
                }
            }
        }
        $audit->record((int)Auth::guard('admin')->id(),'content.admin_created',$type,$id,null,['user_id'=>$data['user_id'] ?? null,'imported_author_id'=>$identityId,'title'=>$data['title'] ?? null,'parent_question_id'=>$data['question_id'] ?? null],'Administrator created and published content.');
        $indexNow = app(BingIndexNow::class);
        if ($type === 'question') {
            $indexNow->question((int) $id);
        } elseif ($type === 'answer') {
            $indexNow->question((int) $data['question_id']);
            $indexNow->answer((int) $id);
        } else {
            $indexNow->comment((int) $id);
        }
        return redirect(app_url('admin/content/'.$type.'/'.$id))->with('status','Discussion created and published by administrator.');
    }

    public function edit(string $type, int $id)
    {
        $table = $this->table($type);
        $item = DB::table($table)->where('id', $id)->first();
        abort_unless($item, 404);
        $topics = DB::table('topics')->orderBy('name')->get();
        $selectedTopics = $type === 'question' ? DB::table('question_topics')->where('question_id', $id)->pluck('topic_id')->all() : [];
        $seo = $type === 'question' ? DB::table('question_seo')->where('question_id', $id)->first() : null;
        $likes = $this->likeParts($type, $id);
        $revisions = DB::table('content_revisions')->where('content_type', $type)->where('content_id', (string) $id)->orderByDesc('id')->limit(20)->get();

        return view('admin.content.edit', compact('item', 'type', 'id', 'topics', 'selectedTopics', 'seo', 'likes', 'revisions'));
    }

    public function update(Request $request, string $type, int $id, AdminAudit $audit)
    {
        $table = $this->table($type);
        $current = DB::table($table)->where('id', $id)->first();
        abort_unless($current, 404);
        $rules = ['hidden' => ['nullable', 'boolean']];
        if ($type === 'question') {
            $rules += ['title' => ['required', 'string', 'max:180'], 'body' => ['nullable', 'string', 'max:15000'], 'topic_ids' => ['nullable', 'array', 'max:8'], 'topic_ids.*' => ['integer', 'exists:topics,id'], 'seo_title' => ['nullable', 'string', 'max:200'], 'meta_description' => ['nullable', 'string', 'max:320'], 'seo_slug' => ['nullable', 'string', 'max:220', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'], 'canonical_url' => ['nullable', 'url', 'max:500'], 'seo_noindex' => ['nullable', 'boolean'], 'social_title' => ['nullable', 'string', 'max:200'], 'social_description' => ['nullable', 'string', 'max:320'], 'social_image' => ['nullable', 'url', 'max:500']];
        } else {
            $rules['body'] = ['required', 'string', 'max:15000'];
        }
        $data = $request->validate($rules);
        $before = (array) $current;
        if ($type === 'question') {
            $before['seo'] = (array) DB::table('question_seo')->where('question_id', $id)->first();
        }
        $updates = ['hidden_at' => $request->boolean('hidden') ? ($current->hidden_at ?: now()) : null];
        if ($type === 'question') {
            $updates += ['title' => unique_question_title(trim($data['title']), $id), 'body' => $data['body'] ?? $current->body];
        } else {
            $updates['body'] = trim($data['body']);
        }
        DB::transaction(function () use ($type, $id, $table, $updates, $data, $before, $audit, $request) {
            DB::table($table)->where('id', $id)->update($updates);
            if ($type === 'question' && array_key_exists('topic_ids', $data)) {
                DB::table('question_topics')->where('question_id', $id)->delete();
                foreach (array_unique($data['topic_ids'] ?? []) as $topicId) {
                    DB::table('question_topics')->insertOrIgnore(['question_id' => $id, 'topic_id' => $topicId]);
                }
            }
            if ($type === 'question') {
                DB::table('question_seo')->updateOrInsert(['question_id' => $id], ['seo_title' => $data['seo_title'] ?? null, 'meta_description' => $data['meta_description'] ?? null, 'slug' => $data['seo_slug'] ?? null, 'canonical_url' => $data['canonical_url'] ?? null, 'noindex' => $request->boolean('seo_noindex'), 'social_title' => $data['social_title'] ?? null, 'social_description' => $data['social_description'] ?? null, 'social_image' => $data['social_image'] ?? null, 'updated_at' => now()]);
            }
            $after = (array) DB::table($table)->where('id', $id)->first();
            if ($type === 'question') {
                $after['seo'] = (array) DB::table('question_seo')->where('question_id', $id)->first();
            }
            DB::table('content_revisions')->insert(['content_type' => $type, 'content_id' => (string) $id, 'before_json' => json_encode($before, JSON_THROW_ON_ERROR), 'after_json' => json_encode($after, JSON_THROW_ON_ERROR), 'admin_id' => Auth::guard('admin')->id(), 'reason' => 'Administrator edited content.', 'created_at' => now()]);
            $audit->record((int) Auth::guard('admin')->id(), 'content.edited', $type, $id, $before, $after, 'Administrator edited content.');
        });

        $indexNow = app(BingIndexNow::class);
        if ($type === 'question') {
            $indexNow->question($id);
        } elseif ($type === 'answer') {
            $indexNow->answer($id);
        } else {
            $indexNow->comment($id);
        }

        return redirect(app_url('admin/content/'.$type.'/'.$id))->with('status', 'Content saved; a revision was recorded.');
    }

    public function adjustLikes(Request $request, string $type, int $id, AdminAudit $audit)
    {
        $table = $this->table($type);
        abort_unless(DB::table($table)->where('id', $id)->exists(), 404);
        $data = $request->validate(['adjustment' => ['required', 'integer', 'between:-1000000,1000000']]);
        $parts = $this->likeParts($type, $id);
        abort_if($parts['native'] + $parts['historical'] + $parts['adjustment'] + $data['adjustment'] < 0, 422, 'Displayed likes cannot be less than zero.');
        DB::table('content_like_adjustments')->insert(['content_type' => $type, 'content_id' => $id, 'adjustment' => $data['adjustment'], 'admin_id' => Auth::guard('admin')->id(), 'reason' => 'Administrator adjusted likes.', 'created_at' => now()]);
        $audit->record((int) Auth::guard('admin')->id(), 'likes.adjusted', $type, $id, $parts, ['adjustment_delta' => $data['adjustment']], 'Administrator adjusted likes.');

        return back()->with('status', 'Like adjustment recorded separately from native and historical likes.');
    }

    private function likeParts(string $type, int $id): array
    {
        $config = match ($type) {
            'question' => ['question_likes', 'question_id', 'historical_question_like_baselines'],
            'answer' => ['answer_likes', 'answer_id', 'historical_answer_like_baselines'],
            'comment' => ['comment_likes', 'comment_id', 'historical_comment_like_baselines'],
        };
        $native = DB::table($config[0])->where($config[1], $id)->count();
        $historical = DB::table($config[2])->where($config[1], $id)->sum('like_count');
        $adjustment = DB::table('content_like_adjustments')->where(['content_type' => $type, 'content_id' => $id])->sum('adjustment');

        return ['native' => (int) $native, 'historical' => (int) $historical, 'adjustment' => (int) $adjustment, 'displayed' => match ($type) {
            'question' => LikeCount::question($id),
            'answer' => LikeCount::answer($id),
            'comment' => LikeCount::comment($id),
        }];
    }
}
