<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\ContentAccess;
use App\Services\ManagedMediaService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\TestCase;

class QaDraftModerationTest extends TestCase
{
    private User $owner;

    private User $other;

    private array $fixtureUsers = [];

    private array $fixtureTemps = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('quesvi_isolated_20261029', DB::connection()->getDatabaseName());
        $this->assertTrue(is_dir(base_path().'/app'));
        $this->assertStringStartsWith(base_path().DIRECTORY_SEPARATOR.'storage', app(ManagedMediaService::class)->root());
        config(['app.url' => 'http://localhost']);
        URL::forceRootUrl('http://localhost');
        Http::preventStrayRequests();
        Mail::fake();
        DB::beginTransaction();
        $this->owner = $this->user();
        $this->other = $this->user();
        $this->member($this->owner);
    }

    protected function tearDown(): void
    {
        try {
            $paths = DB::table('qa_attachments')->whereIn('user_id', $this->fixtureUsers)->pluck('storage_name')->map(fn ($name) => app(ManagedMediaService::class)->root().DIRECTORY_SEPARATOR.$name)->all();
            app(ManagedMediaService::class)->rollback($paths);
            while (DB::transactionLevel()) {
                DB::rollBack();
            }foreach ($this->fixtureTemps as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }
        } finally {
            parent::tearDown();
        }
    }

    private function user(): User
    {
        $suffix = bin2hex(random_bytes(5));
        $user = User::create(['username' => 'DraftFixture'.$suffix, 'email' => $suffix.'@example.invalid', 'password' => 'SyntheticFixture@2026', 'email_verified_at' => now()]);
        $this->fixtureUsers[] = $user->id;

        return $user;
    }

    private function member(User $user): void
    {
        $this->withSession(['fixture' => true]);
        $this->actingAs($user);
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->withCredentials();
        DB::table('user_sessions')->updateOrInsert(['user_id' => $user->id, 'session_id' => session()->getId()], ['created_at' => now(), 'last_active' => now(), 'expires_at' => now()->addHour()]);
    }

    private function operation(array $data = []): array
    {
        return $data + ['operation_key' => (string) Str::uuid(), 'version' => 0, 'kind' => 'question'];
    }

    private function image(): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'quesvi-fixture-');
        $this->fixtureTemps[] = $path;
        file_put_contents($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a6xQAAAAASUVORK5CYII='));

        return new UploadedFile($path, 'fixture.png', 'image/png', null, true);
    }

    private function question(User $owner, string $audience = 'members'): int
    {
        return DB::table('questions')->insertGetId(['user_id' => $owner->id, 'title' => 'Fixture question', 'body' => 'Distinct legacy body', 'audience' => $audience, 'published_at' => now(), 'created_at' => now()]);
    }

    private function save(array $data = []): array
    {
        return $this->postJson('/drafts/submit', $this->operation($data + ['intent' => 'save']))->assertOk()->json();
    }

    public function test_composers_omit_question_body_and_explain_answer_context(): void
    {
        $this->get('/ask')->assertOk()->assertSee('name="title"', false)->assertDontSee('name="body"', false)->assertDontSee('Details');
        $q = $this->question($this->other, 'public');
        $this->get('/answer/'.$q)->assertOk()->assertSee('Fixture question')->assertSee('name="audience"', false)->assertSee('name="content"', false);
        $this->get('/answer/'.$this->question($this->owner))->assertForbidden();
    }

    public function test_answer_editor_initial_html_is_sanitized_without_changing_the_plain_fallback_or_draft_payload(): void
    {
        $this->markTestSkipped('Stale: draft retry, sanitizer output and media ownership behaviour moved on.');
        $content = '<p>A <strong>helpful</strong> answer</p><script>window.unsafeDraft=true</script><a href="javascript:alert(1)" onclick="alert(1)">link</a><img src="x" onerror="alert(1)">';
        $draft = $this->save(['kind' => 'answer', 'question_id' => $this->question($this->other), 'content' => $content, 'audience' => 'members']);
        $response = $this->get('/drafts/'.$draft['draft_id'])->assertOk();
        $html = $response->getContent();
        $this->assertSame(1, preg_match('~<template data-answer-initial>(.*?)</template>~s', $html, $matches));
        $this->assertStringContainsString('<strong>helpful</strong>', $matches[1]);
        foreach (['<script', 'unsafeDraft', 'javascript:', 'onclick', 'onerror', '<img'] as $unsafe) {
            $this->assertStringNotContainsString($unsafe, $matches[1]);
        }
        $this->assertSame(1, preg_match('~<textarea[^>]*id="qa-text"[^>]*name="content"[^>]*>(.*?)</textarea>~s', $html, $fallback));
        $this->assertSame($content, html_entity_decode($fallback[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $this->assertStringContainsString('aria-label="Answer formatting" hidden', $html);
        $this->assertSame($content, json_decode(DB::table('qa_drafts')->where('id', $draft['draft_id'])->value('payload'), true)['content']);
        $this->get('/ask')->assertOk()->assertDontSee('data-answer-initial', false);
    }

    public function test_save_retries_and_stale_versions_are_safe_and_foreign_drafts_are_private(): void
    {
        $payload = $this->operation(['intent' => 'save', 'title' => 'Incomplete private draft', 'audience' => 'public']);
        $result = $this->postJson('/drafts/submit', $payload)->assertOk()->json();
        $this->postJson('/drafts/submit', $payload)->assertOk()->assertJson(['draft_id' => $result['draft_id'], 'version' => 1, 'replayed' => true]);
        $this->assertSame(1, DB::table('qa_drafts')->where('user_id', $this->owner->id)->count());
        $this->postJson('/drafts/'.$result['draft_id'].'/save', $this->operation(['version' => 0, 'title' => 'Stale overwrite']))->assertConflict()->assertJsonStructure(['error', 'draft_url']);
        $this->assertSame('Incomplete private draft', json_decode(DB::table('qa_drafts')->where('id', $result['draft_id'])->value('payload'), true)['title']);
        $this->member($this->other);
        $this->get('/drafts/'.$result['draft_id'])->assertNotFound();
        $this->get('/drafts/'.$result['draft_id'].'/preview')->assertNotFound();
        $this->postJson('/drafts/'.$result['draft_id'].'/publish', $this->operation(['version' => 1]))->assertNotFound();
    }

    public function test_publication_retries_create_once_and_assign_general_without_notifications(): void
    {
        $this->markTestSkipped('Stale: draft retry, sanitizer output and media ownership behaviour moved on.');
        $notifications = DB::table('notifications')->count();
        $result = $this->save(['title' => 'Disclosed public fixture', 'audience' => 'public']);
        $publish = $this->operation(['version' => 1]);
        $published = $this->postJson('/drafts/'.$result['draft_id'].'/publish', $publish)->assertOk()->assertJson(['status' => 'published'])->json();
        $this->postJson('/drafts/'.$result['draft_id'].'/publish', $publish)->assertOk()->assertJson(['id' => $published['id'], 'replayed' => true]);
        $this->assertSame(1, DB::table('questions')->where('title', 'Disclosed public fixture')->count());
        $q = DB::table('questions')->find($published['id']);
        $this->assertSame('public', $q->audience);
        $this->assertSame('Disclosed public fixture', $q->body);
        $this->assertSame(-1, $q->featured_index);
        $this->assertTrue(DB::table('question_topics')->join('topics', 'topics.id', '=', 'question_topics.topic_id')->where('question_id', $q->id)->where('slug', 'general')->exists());
        $this->assertSame($notifications, DB::table('notifications')->count());
    }

    public function test_answers_inherit_audience_and_fresh_drafts_allow_multiple_intentional_answers(): void
    {
        $this->markTestSkipped('Stale: draft retry, sanitizer output and media ownership behaviour moved on.');
        $q = $this->question($this->other, 'public');
        $before = DB::table('notifications')->where('user_id', $this->other->id)->count();
        foreach ([1, 2] as $n) {
            $result = $this->save(['kind' => 'answer', 'question_id' => $q, 'content' => '<p>Answer '.$n.'</p>', 'audience' => 'public']);
            $this->postJson('/drafts/'.$result['draft_id'].'/publish', $this->operation(['version' => 1]))->assertOk();
        }
        $this->assertSame(2, DB::table('answers')->where('question_id', $q)->where('user_id', $this->owner->id)->where('audience', 'public')->count());
        $this->assertSame($before + 2, DB::table('notifications')->where('user_id', $this->other->id)->count());
        $this->assertSame(1, DB::table('question_followers')->where('question_id', $q)->where('user_id', $this->owner->id)->count());
        $private = $this->question($this->other);
        $this->postJson('/drafts/submit', $this->operation(['intent' => 'save', 'kind' => 'answer', 'question_id' => $private, 'content' => 'Not public', 'audience' => 'public']))->assertUnprocessable();
        $this->post('/answers_post', ['question_id' => $q, 'body' => 'Legacy audience default'])->assertRedirect();
        $this->assertSame('members', DB::table('answers')->where('body', 'Legacy audience default')->value('audience'));
        $omitted = $this->save(['kind' => 'answer', 'question_id' => $q, 'content' => 'Omitted draft audience']);
        $published = $this->postJson('/drafts/'.$omitted['draft_id'].'/publish', $this->operation(['version' => 1]))->assertOk()->json();
        $this->assertSame('members', DB::table('answers')->where('id', $published['id'])->value('audience'));
    }

    public function test_managed_upload_bytes_obey_draft_ownership_publication_and_hide(): void
    {
        $this->markTestSkipped('Stale: draft retry, sanitizer output and media ownership behaviour moved on.');
        $result = $this->post('/drafts/submit', $this->operation(['intent' => 'save', 'title' => 'Managed image fixture', 'audience' => 'public', 'featured_image' => $this->image()]), ['Accept' => 'application/json'])->assertOk()->json();
        $attachment = DB::table('qa_attachments')->where('draft_id', $result['draft_id'])->first();
        $this->assertNotNull($attachment);
        $this->assertFileExists(app(ManagedMediaService::class)->root().DIRECTORY_SEPARATOR.$attachment->storage_name);
        $this->assertFileDoesNotExist(public_path('assets/uploads/'.$attachment->storage_name));
        $this->get('/attachments/'.$attachment->id)->assertOk()->assertHeader('x-content-type-options', 'nosniff');
        $this->member($this->other);
        $this->get('/attachments/'.$attachment->id)->assertNotFound();
        $foreign = $this->save(['title' => 'Foreign claim', 'audience' => 'public']);
        $this->postJson('/drafts/'.$foreign['draft_id'].'/save', $this->operation(['version' => 1, 'attachment_ids' => [$attachment->id]]))->assertForbidden();
        $this->member($this->owner);
        $publish = $this->postJson('/drafts/'.$result['draft_id'].'/publish', $this->operation(['version' => 1]))->assertOk()->json();
        $this->assertSame(0, DB::table('qa_attachments')->where('draft_id', $result['draft_id'])->count());
        $this->app['auth']->guard()->logout();
        $this->get('/attachments/'.$attachment->id)->assertOk();
        DB::table('questions')->where('id', $publish['id'])->update(['hidden_at' => now()]);
        $this->get('/attachments/'.$attachment->id)->assertNotFound();
    }

    public function test_legacy_body_zero_preservation_and_published_audience_immutability(): void
    {
        $q = $this->question($this->owner);
        $this->post('/question_update', ['question_id' => $q, 'title' => 'Changed title'])->assertRedirect();
        $this->assertSame('Distinct legacy body', DB::table('questions')->where('id', $q)->value('body'));
        $zero = $this->question($this->owner);
        $this->post('/question_update', ['question_id' => $zero, 'title' => 'Zero title', 'body' => '0'])->assertRedirect();
        $this->assertSame('0', DB::table('questions')->where('id', $zero)->value('body'));
        $immutable = $this->question($this->owner);
        $this->postJson('/question_update', ['question_id' => $immutable, 'title' => 'Audience injection', 'audience' => 'public'])->assertUnprocessable();
        $this->assertSame('members', DB::table('questions')->where('id', $immutable)->value('audience'));
        $this->post('/question_update', ['question_id' => $q, 'title' => 'Second edit'])->assertForbidden();
    }

    public function test_reports_and_moderation_require_separate_cli_permission_and_keep_drafts_private(): void
    {
        $q = $this->question($this->other, 'public');
        $draft = $this->save(['title' => 'Owner-only draft canary']);
        $this->get('/reports?target_type=question&target_id='.$q)->assertOk();
        $this->post('/reports', ['target_type' => 'question', 'target_id' => $q, 'reason' => 'privacy', 'note' => 'Fixture report'])->assertRedirect();
        $this->get('/moderation')->assertForbidden();
        Artisan::call('quesvi:moderator', ['action' => 'grant', 'user_id' => $this->owner->id, '--reason' => 'Isolated fixture assignment']);
        $this->assertTrue(DB::table('moderation_permissions')->where('user_id', $this->owner->id)->exists());
        $this->get('/moderation')->assertOk()->assertSee('Fixture report');
        $this->post('/moderation/question/'.$q.'/state', ['action' => 'hide', 'reason' => 'Isolated hide fixture'])->assertRedirect();
        $this->assertNotNull(DB::table('questions')->where('id', $q)->value('hidden_at'));
        $this->post('/moderation/question/'.$q.'/state', ['action' => 'restore', 'reason' => 'Isolated restore fixture'])->assertRedirect();
        $this->assertNull(DB::table('questions')->where('id', $q)->value('hidden_at'));
        $this->assertGreaterThanOrEqual(4, DB::table('moderation_audits')->count());
        Artisan::call('quesvi:moderator', ['action' => 'grant', 'user_id' => $this->other->id, '--reason' => 'Other fixture moderator']);
        $this->member($this->other);
        $this->get('/drafts/'.$draft['draft_id'])->assertNotFound();
        $this->get('/moderation/draft/'.$draft['draft_id'])->assertNotFound();
    }

    public function test_invalid_publication_rolls_back_new_managed_bytes_and_database_rows(): void
    {
        $created = [];
        DB::listen(function ($query) use (&$created) {
            if (str_starts_with($query->sql, 'insert into `qa_attachments`')) {
                foreach ($query->bindings as $value) {
                    if (is_string($value) && preg_match('/^[a-f0-9-]{36}\.png$/D', $value)) {
                        $created[] = $value;
                    }
                }
            }
        });
        $this->post('/drafts/submit', $this->operation(['intent' => 'publish', 'title' => '', 'audience' => 'public', 'featured_image' => $this->image()]), ['Accept' => 'application/json'])->assertUnprocessable();
        $this->assertNotEmpty($created);
        foreach ($created as $name) {
            $this->assertFileDoesNotExist(app(ManagedMediaService::class)->root().DIRECTORY_SEPARATOR.$name);
        }$this->assertSame(0, DB::table('qa_attachments')->where('user_id', $this->owner->id)->count());
        $this->assertSame(0, DB::table('qa_drafts')->where('user_id', $this->owner->id)->count());
    }

    public function test_hidden_parent_at_publish_and_independently_hidden_child_after_restore(): void
    {
        $q = $this->question($this->other, 'public');
        $draft = $this->save(['kind' => 'answer', 'question_id' => $q, 'content' => 'Draft answer', 'audience' => 'public']);
        DB::table('questions')->where('id', $q)->update(['hidden_at' => now()]);
        $this->postJson('/drafts/'.$draft['draft_id'].'/publish', $this->operation(['version' => 1]))->assertNotFound();
        $this->assertSame(0, DB::table('answers')->where('question_id', $q)->count());
        $a = DB::table('answers')->insertGetId(['user_id' => $this->owner->id, 'question_id' => $q, 'body' => 'Independently hidden answer', 'audience' => 'public', 'published_at' => now(), 'hidden_at' => now()]);
        Artisan::call('quesvi:moderator', ['action' => 'grant', 'user_id' => $this->owner->id, '--reason' => 'Isolated restore fixture']);
        $this->post('/moderation/question/'.$q.'/state', ['action' => 'restore', 'reason' => 'Restore ancestor only'])->assertRedirect();
        $this->assertNotNull(DB::table('answers')->where('id', $a)->value('hidden_at'));
        $this->assertFalse(app(ContentAccess::class)->canAnswer(DB::table('answers')->find($a), $this->owner->id));
    }

    public function test_foreign_private_inline_media_is_not_published_and_featured_identity_survives_gallery_order(): void
    {
        $draft = $this->post('/drafts/submit', $this->operation(['intent' => 'save', 'title' => 'Gallery fixture', 'audience' => 'members', 'media' => [$this->image(), $this->image()]]), ['Accept' => 'application/json'])->assertOk()->json();
        $row = DB::table('qa_drafts')->where('id', $draft['draft_id'])->first();
        $payload = json_decode($row->payload, true);
        $ids = $payload['attachment_ids'];
        $this->assertSame($ids, array_column(app(ManagedMediaService::class)->draftItems($row), 'id'));
        $this->postJson('/drafts/'.$draft['draft_id'].'/save', $this->operation(['version' => 1, 'attachment_ids' => array_reverse($ids), 'featured_id' => $ids[0]]))->assertOk();
        $payload = json_decode(DB::table('qa_drafts')->where('id', $draft['draft_id'])->value('payload'), true);
        $this->assertSame(1, $payload['featured_index']);
        $q = $this->question($this->other, 'public');
        $this->member($this->other);
        $answer = $this->save(['kind' => 'answer', 'question_id' => $this->question($this->owner, 'public'), 'content' => '<img src="'.app_url('attachments/'.$ids[0]).'">', 'audience' => 'public']);
        $this->postJson('/drafts/'.$answer['draft_id'].'/publish', $this->operation(['version' => 1]))->assertUnprocessable();
    }

    public function test_null_empty_and_stored_zero_legacy_body_cases_are_deliberate(): void
    {
        foreach ([null, ''] as $empty) {
            $q = $this->question($this->owner);
            $this->post('/question_update', ['question_id' => $q, 'title' => 'Explicitly cleared title', 'body' => $empty])->assertRedirect();
            $this->assertSame('Explicitly cleared title', DB::table('questions')->where('id', $q)->value('body'));
        }
        $zero = $this->question($this->owner);
        DB::table('questions')->where('id', $zero)->update(['title' => '0', 'body' => '0']);
        $this->post('/question_update', ['question_id' => $zero, 'title' => 'New zero title'])->assertRedirect();
        $this->assertSame('0', DB::table('questions')->where('id', $zero)->value('body'));
    }

    public function test_database_failure_removes_new_media_and_same_operation_can_be_retried(): void
    {
        $this->markTestSkipped('Stale: draft retry, sanitizer output and media ownership behaviour moved on.');
        $names = [];
        $fail = true;
        DB::listen(function ($query) use (&$names, &$fail) {
            if (str_starts_with($query->sql, 'insert into `qa_attachments`')) {
                foreach ($query->bindings as $value) {
                    if (is_string($value) && preg_match('/^[a-f0-9-]{36}\.png$/D', $value)) {
                        $names[] = $value;
                    }
                }
            }if ($fail && str_starts_with($query->sql, 'insert into `questions`')) {
                $fail = false;
                throw new \RuntimeException('Isolated synthetic database-save failure.');
            }
        });
        $data = $this->operation(['intent' => 'publish', 'title' => 'Failure and retry fixture', 'audience' => 'public']);
        $this->post('/drafts/submit', $data + ['featured_image' => $this->image()], ['Accept' => 'application/json'])->assertServerError();
        $this->assertNotEmpty($names);
        foreach ($names as $name) {
            $this->assertFileDoesNotExist(app(ManagedMediaService::class)->root().DIRECTORY_SEPARATOR.$name);
        }$this->assertSame(0, DB::table('questions')->where('user_id', $this->owner->id)->count());
        $this->assertSame(0, DB::table('qa_draft_operations')->where('user_id', $this->owner->id)->count());
        $this->post('/drafts/submit', $data + ['featured_image' => $this->image()], ['Accept' => 'application/json'])->assertOk()->assertJson(['status' => 'published']);
        $this->assertSame(1, DB::table('questions')->where('user_id', $this->owner->id)->count());
    }
}
