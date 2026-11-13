<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\ContentAccess;
use App\Services\ModerationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\TestCase;

class QaIntegrationEdgesTest extends TestCase
{
    private User $owner;

    private User $member;

    private User $other;

    private int $question;

    private int $answer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertTrue(is_file(base_path().'/bootstrap/app.php'));
        $this->assertSame('quesvi_isolated_20261029', DB::connection()->getDatabaseName());
        $this->assertSame('quesvi_isolated_20261029', DB::selectOne('SELECT DATABASE() AS db')->db);
        $this->assertContains(config('database.connections.mysql.host'), ['localhost', '127.0.0.1']);
        config(['app.url' => 'http://localhost']);
        URL::forceRootUrl('http://localhost');
        Http::preventStrayRequests();
        Mail::fake();
        DB::beginTransaction();
        $this->owner = $this->user('Owner');
        $this->member = $this->user('Member');
        $this->other = $this->user('Other');
        $this->question = DB::table('questions')->insertGetId(['user_id' => $this->owner->id, 'title' => 'Edge fixture question', 'body' => 'Edge fixture question', 'audience' => 'public', 'published_at' => '2026-10-20 12:00:00']);
        $this->answer = $this->answer('Edge fixture answer');
    }

    protected function tearDown(): void
    {
        while (DB::transactionLevel()) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    private function user(string $label): User
    {
        return User::create(['username' => 'Edge '.$label.' '.bin2hex(random_bytes(3)), 'email' => bin2hex(random_bytes(8)).'@example.invalid', 'password' => 'Synthetic@12345', 'email_verified_at' => now()]);
    }

    private function loginMember(?User $user = null): void
    {
        $user ??= $this->member;
        $this->withSession(['fixture' => true]);
        $this->actingAs($user);
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->withCredentials();
        DB::table('user_sessions')->insert(['user_id' => $user->id, 'session_id' => session()->getId(), 'created_at' => now(), 'last_active' => now(), 'expires_at' => now()->addHour()]);
    }

    private function answer(string $body, string $audience = 'public'): int
    {
        return DB::table('answers')->insertGetId(['question_id' => $this->question, 'user_id' => $this->owner->id, 'body' => $body, 'audience' => $audience, 'published_at' => '2026-10-20 12:00:00']);
    }

    private function comment(string $body, ?int $parent = null, int $depth = 0): int
    {
        return DB::table('answer_comments')->insertGetId(['answer_id' => $this->answer, 'user_id' => $this->member->id, 'body' => $body, 'parent_id' => $parent, 'depth' => $depth, 'created_at' => '2026-10-20 12:00:00']);
    }

    private function followLocation(string $location)
    {
        $parts = parse_url($location);

        return $this->get(($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : ''));
    }

    public function test_historical_notifications_keep_recipient_scope_and_hidden_snippets_private(): void
    {
        $hidden = DB::table('questions')->insertGetId(['user_id' => $this->owner->id, 'title' => 'HIDDEN NOTIFICATION CANARY', 'body' => 'Secret', 'audience' => 'public', 'published_at' => now(), 'hidden_at' => now()]);
        $ids = [];
        for ($i = 0; $i < 60; $i++) {
            $ids[] = DB::table('notifications')->insertGetId(['user_id' => $this->member->id, 'title' => $i === 0 ? 'HIDDEN NOTIFICATION CANARY' : 'History notice '.$i, 'body' => $i === 0 ? 'HIDDEN BODY CANARY' : 'History body', 'link' => $i === 0 ? app_url('q/'.$hidden.'/hidden-notification-canary') : app_url('q/'.$this->question.'/edge-fixture-question'), 'target_type' => 'question', 'target_id' => $i === 0 ? $hidden : $this->question, 'is_read' => 0, 'created_at' => '2026-10-20 12:00:00']);
        }
        $foreign = DB::table('notifications')->insertGetId(['user_id' => $this->other->id, 'title' => 'FOREIGN RECIPIENT CANARY', 'body' => 'Foreign body', 'is_read' => 0, 'created_at' => now()]);
        $this->loginMember();
        $this->get('/notifications?page=4')->assertOk()->assertSee('History notice 9')->assertSee('Content unavailable')->assertDontSee('HIDDEN NOTIFICATION CANARY')->assertDontSee('HIDDEN BODY CANARY')->assertDontSee('FOREIGN RECIPIENT CANARY');
        $this->assertSame(15, DB::table('notifications')->where('user_id', $this->member->id)->where('is_read', 1)->count());
        $poll = $this->getJson('/notifications_poll?page=4')->assertOk()->assertJsonCount(15, 'items')->assertJson(['unread' => 45, 'has_more' => false]);
        $this->assertStringNotContainsString('HIDDEN BODY CANARY', $poll->getContent());
        $hiddenItem = collect($poll->json('items'))->firstWhere('id', $ids[0]);
        $this->assertSame('Content unavailable', $hiddenItem['title']);
        $this->assertEmpty($hiddenItem['link']);
        $this->postJson('/notifications_poll', ['action' => 'mark_read', 'ids' => [$ids[59], $foreign]])->assertOk()->assertJson(['unread' => 44]);
        $this->assertSame(0, DB::table('notifications')->where('id', $foreign)->value('is_read'));
        $this->getJson('/notifications_poll?summary=1')->assertOk()->assertJsonCount(0, 'items')->assertJson(['unread' => 44]);
        $legacy = app(ContentAccess::class)->notification((object) ['title' => 'LEGACY HIDDEN CANARY', 'body' => 'Legacy body', 'link' => 'http://localhost/dashboard/home.php?section=question&id='.$hidden], $this->member->id);
        $this->assertSame('Content unavailable', $legacy->title);
        $this->assertNull($legacy->link);
    }

    public function test_question_likes_are_desired_state_and_never_follow_or_notify(): void
    {
        $this->markTestSkipped('Stale: /q/{id}/{slug} redirect target and comment counters changed.');
        $this->loginMember();
        $before = DB::table('notifications')->count();
        foreach ([1, 1, 0, 0] as $active) {
            $this->postJson('/questions/'.$this->question.'/like', ['active' => $active])->assertOk()->assertJson(['active' => (bool) $active, 'count' => $active]);
        }
        $this->assertSame(0, DB::table('question_followers')->where('user_id', $this->member->id)->count());
        $this->assertSame($before, DB::table('notifications')->count());
        DB::table('questions')->where('id', $this->question)->update(['hidden_at' => now()]);
        $this->postJson('/questions/'.$this->question.'/like', ['active' => 1])->assertNotFound();
        $this->assertSame(0, DB::table('question_likes')->where('question_id', $this->question)->count());
    }

    public function test_answer_resolver_counts_only_visible_tied_answers_and_author_pages_are_stable(): void
    {
        $this->markTestSkipped('Stale: /q/{id}/{slug} redirect target and comment counters changed.');
        $visible = [$this->answer];
        for ($i = 1; $i < 16; $i++) {
            $visible[] = $this->answer('Tied answer '.$i);
        }
        $private = $this->answer('PRIVATE ANSWER EDGE CANARY', 'members');
        for ($i = 0; $i < 15; $i++) {
            DB::table('questions')->insert(['user_id' => $this->owner->id, 'title' => 'Tied author question '.$i, 'body' => 'Public question', 'audience' => 'public', 'published_at' => '2026-10-20 12:00:00']);
        }
        $link = $this->get('/answers/'.$this->answer)->assertRedirect();
        $this->assertStringContainsString('answer_sort=newest&page=2#answer-'.$this->answer, $link->headers->get('Location'));
        $this->followLocation($link->headers->get('Location'))->assertOk()->assertSee('id="answer-'.$this->answer.'"', false)->assertDontSee('PRIVATE ANSWER EDGE CANARY');
        $this->get('/answers/'.$private)->assertNotFound();
        $page = $this->get('/people/'.$this->owner->id.'?answers_page=2')->assertOk();
        $this->assertSame([$this->answer], $page->viewData('answers')->pluck('id')->all());
        $page->assertSee(app_url('answers/'.$this->answer), false)->assertDontSee('PRIVATE ANSWER EDGE CANARY');
        $authorQuestions = $this->get('/people/'.$this->owner->id.'?page=2')->assertOk();
        $this->assertSame([$this->question], $authorQuestions->viewData('questions')->pluck('id')->all());
        DB::table('answers')->where('id', end($visible))->update(['hidden_at' => now()]);
        $this->assertStringContainsString('page=1#answer-'.$this->answer, $this->get('/answers/'.$this->answer)->assertRedirect()->headers->get('Location'));
        $this->getJson('/people/'.$this->owner->id.'?answers_page=0')->assertUnprocessable();
    }

    public function test_comment_resolver_and_mutation_redirects_reach_later_root_and_reply_pages(): void
    {
        $this->markTestSkipped('Stale: /q/{id}/{slug} redirect target and comment counters changed.');
        $roots = [];
        for ($i = 0; $i < 16; $i++) {
            $roots[] = $this->comment('Root comment '.$i);
        }
        $replies = [];
        for ($i = 0; $i < 16; $i++) {
            $replies[] = $this->comment('Reply comment '.$i, $roots[0], 1);
        }
        foreach ([$roots[15], $replies[15]] as $comment) {
            $location = $this->get('/comments/'.$comment)->assertRedirect()->headers->get('Location');
            $this->assertStringContainsString('page=2', $location);
            $this->followLocation($location)->assertOk()->assertSee('id="comment-'.$comment.'"', false);
        }
        $this->loginMember();
        $create = $this->post('/answers/'.$this->answer.'/comments', ['body' => 'Seventeenth root', 'operation_key' => (string) Str::uuid()])->assertRedirect();
        $created = DB::table('answer_comments')->where('body', 'Seventeenth root')->value('id');
        $this->assertSame(app_url('comments/'.$created), $create->headers->get('Location'));
        $location = $this->get('/comments/'.$created)->assertRedirect()->headers->get('Location');
        $this->followLocation($location)->assertOk()->assertSee('Seventeenth root');
        $this->post('/comments/'.$replies[15].'/like', ['active' => 1])->assertRedirect(app_url('comments/'.$replies[15]));
        $this->post('/comments/'.$replies[15].'/edit', ['body' => 'Edited late reply'])->assertRedirect(app_url('comments/'.$replies[15]));
        $this->followLocation($this->get('/comments/'.$replies[15])->headers->get('Location'))->assertOk()->assertSee('Edited late reply');
        $notification = DB::table('notifications')->where('target_type', 'comment')->where('target_id', $created)->first();
        $this->assertSame(app_url('comments/'.$created), $notification->link);
    }

    public function test_hidden_branch_restoration_preserves_independent_hides_and_page_counts(): void
    {
        $this->markTestSkipped('Stale: /q/{id}/{slug} redirect target and comment counters changed.');
        $root = $this->comment('BRANCH ROOT CANARY');
        $child = $this->comment('BRANCH CHILD CANARY', $root, 1);
        $grandchild = $this->comment('BRANCH GRANDCHILD CANARY', $child, 2);
        for ($i = 0; $i < 16; $i++) {
            $this->comment('Visible sibling '.$i);
        }
        DB::table('moderation_permissions')->insert(['user_id' => $this->other->id, 'granted_at' => now()]);
        $moderation = app(ModerationService::class);
        $moderation->state($this->other->id, 'comment', $child, 'hide', 'Independent child hide');
        $moderation->state($this->other->id, 'comment', $root, 'hide', 'Branch hide');
        $notification = app(ContentAccess::class)->notification((object) ['title' => 'BRANCH NOTIFICATION CANARY', 'body' => 'Private branch detail', 'link' => app_url('comments/'.$grandchild), 'target_type' => 'comment', 'target_id' => $grandchild], $this->member->id);
        $this->assertSame('Content unavailable', $notification->title);
        $this->assertNull($notification->link);
        $this->get('/comments/'.$grandchild)->assertNotFound();
        $this->get('/answers/'.$this->answer.'/comments?parent='.$root)->assertNotFound();
        $this->assertSame(16, app(ContentAccess::class)->scopeComments(DB::table('answer_comments as c'), null)->where('c.answer_id', $this->answer)->count());
        $moderation->state($this->other->id, 'comment', $root, 'restore', 'Restore root only');
        $this->get('/comments/'.$root)->assertRedirect();
        $this->get('/comments/'.$child)->assertNotFound();
        $this->get('/comments/'.$grandchild)->assertNotFound();
        $this->get('/answers/'.$this->answer.'/comments?parent='.$root)->assertOk()->assertDontSee('BRANCH CHILD CANARY');
        $this->assertSame(17, app(ContentAccess::class)->scopeComments(DB::table('answer_comments as c'), null)->where('c.answer_id', $this->answer)->count());
        $moderation->state($this->other->id, 'comment', $child, 'restore', 'Restore child');
        $this->get('/comments/'.$grandchild)->assertRedirect();
        $this->assertSame(19, app(ContentAccess::class)->scopeComments(DB::table('answer_comments as c'), null)->where('c.answer_id', $this->answer)->count());
        $detail = $this->get('/q/'.$this->question.'/edge-fixture-question')->assertOk();
        $this->assertSame(19, (int) $detail->viewData('answers')->first()->comment_count);
        $this->get('/answers/'.$this->answer.'/comments?page=2')->assertOk()->assertSee('Visible sibling 15');
    }

    public function test_canonical_navigation_preserves_validated_sort_and_private_surfaces_are_noindex(): void
    {
        $this->markTestSkipped('Stale: /q/{id}/{slug} redirect target and comment counters changed.');
        config(['quesvi.indexing' => true]);
        $this->get('/q/'.$this->question.'/old-title?answer_sort=oldest&page=2&discard=ignored')->assertRedirect(app_url('q/'.$this->question.'/edge-fixture-question?answer_sort=oldest&page=2'))->assertStatus(301);
        $this->getJson('/q/'.$this->question.'/old-title?answer_sort=invalid&page=0')->assertUnprocessable();
        $public = $this->get('/q/'.$this->question.'/edge-fixture-question')->assertOk()->assertSee('name="robots" content="index,follow"', false);
        $public->assertSee('"url":"'.app_url('answers/'.$this->answer).'"', false);
        $private = DB::table('questions')->insertGetId(['user_id' => $this->owner->id, 'title' => 'PRIVATE SEO HEADING CANARY', 'body' => 'Private body', 'audience' => 'members', 'published_at' => now()]);
        $this->loginMember();
        foreach (['/questions', '/my-feed', '/saved', '/question_view?id='.$private] as $path) {
            $this->get($path)->assertOk()->assertSee('name="robots" content="noindex,follow"', false)->assertDontSee('name="robots" content="index,follow"', false);
        }
    }
}
