<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CommunityController extends Controller
{
    public function index(Request $request)
    {
        $userId = $request->user()->id;
        $owned = DB::table('telegram_channels')->where('owner_user_id', $userId)->orderByDesc('created_at')->get();
        $followed = DB::table('telegram_channels as tc')->join('channel_followers as cf', 'cf.channel_id', '=', 'tc.id')->where('cf.user_id', $userId)->orderByDesc('cf.followed_at')->select('tc.*')->get();
        $counts = DB::table('channel_followers')->selectRaw('channel_id, COUNT(*) AS total')->groupBy('channel_id')->pluck('total', 'channel_id');
        $communities = DB::table('communities as c')->select('c.*')->selectSub(DB::table('community_members')->selectRaw('COUNT(*)')->whereColumn('community_id', 'c.id'), 'member_count')->orderBy('name')->get();

        return view('communities.index', compact('owned', 'followed', 'counts', 'communities'));
    }

    public function create(Request $request)
    {
        return view('communities.create');
    }

    public function store(Request $request)
    {
        $data = $request->validate(['name' => 'required|string|max:120|unique:communities,name', 'description' => 'nullable|string|max:10000']);
        $slug = Str::slug($data['name']);
        if ($slug === '') {
            $slug = 'community';
        }
        $base = $slug;
        for ($suffix = 2; DB::table('communities')->where('slug', $slug)->exists(); $suffix++) {
            $slug = $base.'-'.$suffix;
        }
        DB::transaction(function () use ($request, $data, $slug) {
            $id = DB::table('communities')->insertGetId(['name' => $data['name'], 'slug' => $slug, 'description' => $data['description'] ?? null, 'creator_user_id' => $request->user()->id, 'created_at' => now()]);
            DB::table('community_members')->insert(['community_id' => $id, 'user_id' => $request->user()->id, 'role' => 'owner', 'joined_at' => now()]);
        });

        return redirect(app_url('communities/view?slug='.rawurlencode($slug)))->with('status', 'Community created.');
    }

    public function show(Request $request)
    {
        $data = $request->validate(['slug' => 'required|string|max:140']);
        $community = DB::table('communities')->where('slug', $data['slug'])->first();
        abort_unless($community, 404, 'Community not found.');
        $role = DB::table('community_members')->where('community_id', $community->id)->where('user_id', $request->user()->id)->value('role');
        $memberCount = DB::table('community_members')->where('community_id', $community->id)->count();
        $moderators = DB::table('community_members as cm')->join('users as u', 'u.id', '=', 'cm.user_id')->where('cm.community_id', $community->id)->whereIn('cm.role', ['owner', 'moderator'])->select('u.id as user_id', 'u.username', 'cm.role')->get();

        return view('communities.show', compact('community', 'role', 'memberCount', 'moderators'));
    }

    public function join(Request $request)
    {
        return $this->membership($request, true);
    }

    public function leave(Request $request)
    {
        return $this->membership($request, false);
    }

    private function membership(Request $request, bool $joining)
    {
        $data = $request->validate(['community_id' => 'required|integer|min:1']);
        $community = DB::table('communities')->where('id', $data['community_id'])->first();
        abort_unless($community, 404, 'Community not found.');
        $membership = ['community_id' => $community->id, 'user_id' => $request->user()->id];
        if ($joining) {
            DB::table('community_members')->insertOrIgnore($membership + ['role' => 'member', 'joined_at' => now()]);
        } else {
            DB::table('community_members')->where($membership)->where('role', '!=', 'owner')->delete();
        }
        if ($request->expectsJson()) {
            $role = DB::table('community_members')->where($membership)->value('role');

            return response()->json(['joined' => $role !== null, 'role' => $role, 'owner_preserved' => ! $joining && $role === 'owner']);
        }

        return redirect(app_url('communities/view?slug='.rawurlencode($community->slug)));
    }
}
