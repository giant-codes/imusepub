<?php

namespace App\Http\Controllers;

use App\Services\AdminAudit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AdminTopicsController extends Controller
{
    public function index()
    {
        $topics = DB::table('topics as t')->leftJoin('topic_admin_metadata as m', 'm.topic_id', '=', 't.id')->select('t.*', 'm.description', 'm.icon', 'm.featured', 'm.hidden', 'm.seo_title', 'm.meta_description')
            ->selectSub(DB::table('question_topics as qt')->join('questions as q', 'q.id', '=', 'qt.question_id')->whereColumn('qt.topic_id', 't.id')->whereNotNull('q.published_at')->whereNull('q.hidden_at')->selectRaw('COUNT(DISTINCT q.id)'), 'question_count')
            ->selectSub(DB::table('topic_follows as tf')->whereColumn('tf.topic_id', 't.id')->selectRaw('COUNT(*)'), 'follower_count')
            ->orderBy('t.name')->paginate(40);

        return view('admin.topics.index', compact('topics'));
    }

    public function store(Request $request, AdminAudit $audit)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:80'], 'slug' => ['nullable', 'string', 'max:90', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', 'unique:topics,slug'], 'description' => ['nullable', 'string', 'max:2000'], 'icon' => ['nullable', 'string', 'max:80'], 'seo_title' => ['nullable', 'string', 'max:200'], 'meta_description' => ['nullable', 'string', 'max:320']]);
        $slug = $data['slug'] ?: Str::slug($data['name']);
        abort_if($slug === '' || DB::table('topics')->where('slug', $slug)->exists(), 422, 'Topic slug must be unique.');
        $id = DB::table('topics')->insertGetId(['name' => trim($data['name']), 'slug' => $slug]);
        DB::table('topic_admin_metadata')->insert(['topic_id' => $id, 'description' => $data['description'] ?? null, 'icon' => $data['icon'] ?? null, 'seo_title' => $data['seo_title'] ?? null, 'meta_description' => $data['meta_description'] ?? null, 'featured' => false, 'hidden' => false, 'updated_at' => now()]);
        $audit->record((int) Auth::guard('admin')->id(), 'topic.created', 'topic', $id, null, ['name' => $data['name'], 'slug' => $slug]);

        return redirect(app_url('admin/topics'))->with('status', 'Topic created.');
    }

    public function update(Request $request, int $topic, AdminAudit $audit)
    {
        $current = DB::table('topics')->find($topic);
        abort_unless($current, 404);
        $data = $request->validate(['name' => ['required', 'string', 'max:80'], 'slug' => ['required', 'string', 'max:90', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('topics', 'slug')->ignore($topic)], 'description' => ['nullable', 'string', 'max:2000'], 'icon' => ['nullable', 'string', 'max:80'], 'seo_title' => ['nullable', 'string', 'max:200'], 'meta_description' => ['nullable', 'string', 'max:320'], 'featured' => ['nullable', 'boolean'], 'hidden' => ['nullable', 'boolean']]);
        $before = ['topic' => (array) $current, 'metadata' => (array) DB::table('topic_admin_metadata')->where('topic_id', $topic)->first()];
        DB::transaction(function () use ($topic, $data, $request, $audit, $before) {
            DB::table('topics')->where('id', $topic)->update(['name' => trim($data['name']), 'slug' => $data['slug']]);
            DB::table('topic_admin_metadata')->updateOrInsert(['topic_id' => $topic], ['description' => $data['description'] ?? null, 'icon' => $data['icon'] ?? null, 'seo_title' => $data['seo_title'] ?? null, 'meta_description' => $data['meta_description'] ?? null, 'featured' => $request->boolean('featured'), 'hidden' => $request->boolean('hidden'), 'updated_at' => now()]);
            $after = ['topic' => (array) DB::table('topics')->find($topic), 'metadata' => (array) DB::table('topic_admin_metadata')->where('topic_id', $topic)->first()];
            $audit->record((int) Auth::guard('admin')->id(), 'topic.updated', 'topic', $topic, $before, $after);
        });

        return redirect(app_url('admin/topics'))->with('status', 'Topic settings updated.');
    }
}
