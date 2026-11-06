<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\TelegramChangeService;
use App\Services\TelegramMediaService;
use App\Services\TelegramProofService;
use App\Services\TelegramService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class TelegramRepairsTest extends TestCase
{
    private User $member;

    private string $mediaRoot;

    private bool $transactionStarted = false;

    protected function setUp(): void
    {
        parent::setUp();
        $work = 'C:/Users/kikom/.codex/visualizations/2026/10/29/01a184fe-8528-7eb3-a763-dab6417c814e/quesvi-implementation/work';
        if (str_replace('\\', '/', realpath(base_path())) !== $work) {
            $this->markTestSkipped('Mutating integration fixtures are allowed only in the verified isolated working copy.');
        }
        config([
            'database.default' => 'mysql',
            'database.connections.mysql.host' => '127.0.0.1',
            'database.connections.mysql.port' => 3306,
            'database.connections.mysql.database' => 'quesvi_isolated_20261029',
            'database.connections.mysql.username' => 'root',
            'database.connections.mysql.password' => '',
            'database.connections.mysql.timezone' => '+03:00',
            'app.timezone' => 'Africa/Kampala', 'cache.default' => 'array',
            'session.driver' => 'array', 'mail.default' => 'array',
            'services.telegram.bot_token' => '123456:ABCDEFGHIJKLMNOPQRSTUVWXYZ1234567890',
            'services.telegram.bot_username' => 'QuesviTestBot',
            'services.telegram.webhook_secret' => 'fixture-webhook-secret',
            'app.url' => 'http://localhost',
        ]);
        URL::forceRootUrl('http://localhost');
        DB::purge();
        $this->assertSame('quesvi_isolated_20261029', DB::selectOne('SELECT DATABASE() AS name')->name);
        $this->mediaRoot = storage_path('framework/testing/telegram-'.Str::uuid());
        $normal = str_replace('\\', '/', $this->mediaRoot);
        $this->assertStringStartsWith($work.'/storage/framework/testing/telegram-', $normal);
        config(['services.telegram.private_media_root' => $this->mediaRoot.'/private', 'services.telegram.public_media_root' => $this->mediaRoot.'/public']);
        DB::beginTransaction();
        $this->transactionStarted = true;
        $this->member = User::create(['username' => 'tg_'.Str::random(12), 'email' => Str::uuid().'@example.test', 'password' => 'FixturePassword123!', 'email_verified_at' => now()]);
        Http::preventStrayRequests();
        Http::record();
        Mail::fake();
    }

    protected function tearDown(): void
    {
        if ($this->transactionStarted) {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
        }
        if (isset($this->mediaRoot) && is_dir($this->mediaRoot)) {
            $resolved = str_replace('\\', '/', realpath($this->mediaRoot));
            $allowed = str_replace('\\', '/', storage_path('framework/testing/telegram-'));
            if (! str_starts_with($resolved, $allowed)) {
                throw new RuntimeException('Refusing test file cleanup outside isolated media root.');
            }
            File::deleteDirectory($this->mediaRoot);
        }
        parent::tearDown();
    }

    private function loginMember(?User $user = null): void
    {
        $user ??= $this->member;
        $this->withSession(['fixture' => true])->actingAs($user);
        $this->withCookie(config('session.cookie'), session()->getId())->withCredentials();
        DB::table('user_sessions')->insert(['user_id' => $user->id, 'session_id' => session()->getId(), 'last_active' => now(), 'expires_at' => now()->addHour()]);
    }

    private function channel(bool $private = false): object
    {
        $id = DB::table('telegram_channels')->insertGetId(['telegram_channel_id' => '-1009555555555', 'telegram_username' => $private ? null : 'fixturechannel', 'title' => 'Fixture channel', 'owner_user_id' => $this->member->id, 'subscriber_count' => 100]);

        return DB::table('telegram_channels')->where('id', $id)->first();
    }

    private function message(object $channel, int $id = 10, string $text = 'Fixture post'): array
    {
        return ['chat' => ['id' => (string) $channel->telegram_channel_id, 'type' => 'channel'], 'message_id' => $id, 'date' => now()->timestamp, 'text' => $text];
    }

    private function webhook(array $message, bool $edited = false)
    {
        return $this->postJson('/webhooks/telegram', ['update_id' => random_int(1, 9999999), $edited ? 'edited_channel_post' : 'channel_post' => $message], ['X-Telegram-Bot-Api-Secret-Token' => 'fixture-webhook-secret']);
    }

    private function fakeChannelLookup(): void
    {
        Http::fake(function ($request) {
            if (str_ends_with($request->url(), '/getChat')) {
                return Http::response(['ok' => true, 'result' => ['id' => '-1009444444444', 'type' => 'channel', 'username' => 'proofchannel', 'title' => 'Proof fixture']]);
            }
            if (str_ends_with($request->url(), '/getChatAdministrators')) {
                return Http::response(['ok' => true, 'result' => [['status' => 'administrator', 'user' => ['username' => 'QuesviTestBot']]]]);
            }
            throw new RuntimeException('Unexpected channel lookup request.');
        });
    }

    public function test_exact_channel_proof_is_requester_scoped_expiring_one_use_and_preserves_existing_ownership(): void
    {
        $this->fakeChannelLookup();
        $proof = app(TelegramProofService::class)->issue('proofchannel', $this->member->id);
        $this->assertFalse(DB::table('telegram_channels')->where('telegram_channel_id', '-1009444444444')->exists());
        $message = ['chat' => ['id' => '-1009444444444', 'type' => 'channel'], 'message_id' => 1, 'date' => now()->timestamp, 'text' => $proof['message']];
        $wrong = $message;
        $wrong['chat']['id'] = '-1009333333333';
        $this->webhook($wrong)->assertOk()->assertJson(['proof' => 'rejected']);
        $forwarded = $message;
        $forwarded['forward_origin'] = ['type' => 'channel'];
        $this->webhook($forwarded)->assertOk()->assertJson(['proof' => 'rejected']);
        $this->webhook($message, true)->assertOk()->assertJson(['proof' => 'rejected']);
        $this->webhook($message)->assertOk()->assertJson(['proof' => 'connected']);
        $channel = DB::table('telegram_channels')->where('telegram_channel_id', '-1009444444444')->first();
        $this->assertSame($this->member->id, $channel->owner_user_id);
        $this->assertSame(0, DB::table('telegram_posts')->where('channel_id', $channel->id)->count());
        $this->webhook($message)->assertOk()->assertJson(['proof' => 'rejected']);
        $this->assertSame($this->member->id, DB::table('telegram_channels')->where('id', $channel->id)->value('owner_user_id'));
        $this->loginMember();
        $this->getJson('/communities/connection_status?proof_id='.$proof['id'])->assertOk()->assertJson(['state' => 'connected']);
        $other = User::create(['username' => 'tg_other_'.Str::random(8), 'email' => Str::uuid().'@example.test', 'password' => 'FixturePassword123!', 'email_verified_at' => now()]);
        $this->actingAs($other);
        DB::table('user_sessions')->insert(['user_id' => $other->id, 'session_id' => session()->getId(), 'expires_at' => now()->addHour()]);
        $this->getJson('/communities/connection_status?proof_id='.$proof['id'])->assertNotFound();
    }

    public function test_expired_proof_and_bad_webhook_secret_do_not_connect(): void
    {
        $this->fakeChannelLookup();
        $proof = app(TelegramProofService::class)->issue('proofchannel', $this->member->id);
        DB::table('telegram_connection_proofs')->where('id', $proof['id'])->update(['expires_at' => now()->subMinute()]);
        $message = ['chat' => ['id' => '-1009444444444', 'type' => 'channel'], 'message_id' => 1, 'date' => now()->timestamp, 'text' => $proof['message']];
        $this->webhook($message)->assertOk()->assertJson(['proof' => 'rejected']);
        $this->postJson('/webhooks/telegram', ['update_id' => 1, 'channel_post' => $message])->assertForbidden();
        $this->assertFalse(DB::table('telegram_channels')->where('telegram_channel_id', '-1009444444444')->exists());
    }

    public function test_connect_form_creates_a_pending_challenge_instead_of_trusting_a_typed_owner(): void
    {
        $this->fakeChannelLookup();
        $this->loginMember();
        $this->post('/communities/connect_telegram', ['channel' => '@proofchannel', 'owner' => 'SomeOtherAdministrator'])
            ->assertRedirect(app_url('communities/connect_telegram'));
        $this->assertSame($this->member->id, DB::table('telegram_connection_proofs')->value('user_id'));
        $this->assertFalse(DB::table('telegram_channels')->where('telegram_channel_id', '-1009444444444')->exists());
        $this->get('/communities/connect_telegram')->assertOk()->assertSee('One-use verification message')->assertSee('not an edited or forwarded message');
        $this->assertSame(2, count(Http::recorded()));
    }

    public function test_pending_proof_never_reassigns_a_channel_connected_by_another_member(): void
    {
        $this->fakeChannelLookup();
        $proof = app(TelegramProofService::class)->issue('proofchannel', $this->member->id);
        $other = User::create(['username' => 'existing_owner_'.Str::random(7), 'email' => Str::uuid().'@example.test', 'password' => 'FixturePassword123!', 'email_verified_at' => now()]);
        $channelId = DB::table('telegram_channels')->insertGetId(['telegram_channel_id' => '-1009444444444', 'telegram_username' => 'proofchannel', 'title' => 'Existing fixture channel', 'owner_user_id' => $other->id]);
        $message = ['chat' => ['id' => '-1009444444444', 'type' => 'channel'], 'message_id' => 1, 'date' => now()->timestamp, 'text' => $proof['message']];
        $this->webhook($message)->assertOk()->assertJson(['proof' => 'already_connected']);
        $this->assertSame($other->id, DB::table('telegram_channels')->where('id', $channelId)->value('owner_user_id'));
        $this->assertSame('unavailable', app(TelegramProofService::class)->status($proof['id'], $this->member->id)['state']);
        $this->webhook($message)->assertOk()->assertJson(['proof' => 'rejected']);
    }

    public function test_new_and_edited_posts_have_monotonic_retry_safe_bounded_change_cursors_without_edit_notifications(): void
    {
        $channel = $this->channel();
        DB::table('channel_followers')->insert(['channel_id' => $channel->id, 'user_id' => $this->member->id]);
        $message = $this->message($channel);
        $this->webhook($message)->assertOk();
        $first = app(TelegramChangeService::class)->snapshot();
        $post = DB::table('telegram_posts')->where('channel_id', $channel->id)->first();
        $notices = DB::table('notifications')->where('user_id', $this->member->id)->count();
        $this->webhook($message)->assertOk()->assertJson(['duplicate' => true]);
        $this->assertSame($first, app(TelegramChangeService::class)->snapshot());
        $message['text'] = 'Edited fixture post';
        $this->webhook($message, true)->assertOk();
        $this->assertGreaterThan($first, app(TelegramChangeService::class)->snapshot());
        $this->assertSame($notices, DB::table('notifications')->where('user_id', $this->member->id)->count());
        for ($id = 11; $id < 34; $id++) {
            $this->webhook($this->message($channel, $id))->assertOk();
        }
        $this->loginMember();
        $page = $this->getJson('/communities/posts_poll?channel_id='.$channel->id.'&since='.$first)->assertOk()->assertJson(['count' => 20, 'has_more' => true])->json();
        $this->assertSame($post->id, $page['posts'][0]['id']);
        $this->assertStringContainsString('Edited fixture post', $page['posts'][0]['html']);
        $retry = $this->getJson('/communities/posts_poll?channel_id='.$channel->id.'&since='.$first)->assertOk()->json();
        $this->assertSame($page['next_cursor'], $retry['next_cursor']);
        $next = $this->getJson('/communities/posts_poll?channel_id='.$channel->id.'&since='.$page['next_cursor'])->assertOk()->json();
        $this->assertSame(4, $next['count']);
        $this->assertFalse($next['has_more']);
        $ids = array_merge(array_column($page['posts'], 'id'), array_column($next['posts'], 'id'));
        $this->assertCount(24, array_unique($ids));
        Http::assertNothingSent();
    }

    public function test_private_channel_new_image_bytes_are_protected_and_old_public_files_are_not_removed(): void
    {
        $channel = $this->channel(true);
        $media = app(TelegramMediaService::class);
        $media->disk('public')->put('historical-fixture.jpg', 'historical fixture bytes');
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aKs8AAAAASUVORK5CYII=');
        Http::fake(function ($request) use ($png) {
            if (str_ends_with($request->url(), '/getFile')) {
                return Http::response(['ok' => true, 'result' => ['file_path' => 'photos/fixture.png']]);
            }
            if (str_ends_with($request->url(), '/photos/fixture.png')) {
                return Http::response($png);
            }
            throw new RuntimeException('Unexpected attachment request.');
        });
        $message = $this->message($channel);
        unset($message['text']);
        $message['photo'] = [['file_id' => 'fixture-photo', 'file_unique_id' => 'fixture-unique', 'width' => 1, 'height' => 1]];
        $this->webhook($message)->assertOk();
        $post = DB::table('telegram_posts')->where('channel_id', $channel->id)->first();
        $metadata = json_decode($post->metadata_json, true);
        $this->assertSame('private', $metadata['storage']);
        $this->assertTrue($media->disk('private')->exists($metadata['storage_key']));
        $this->assertFalse($media->disk('public')->exists($metadata['storage_key']));
        $this->assertSame('historical fixture bytes', $media->disk('public')->get('historical-fixture.jpg'));
        $this->loginMember();
        $this->get('/telegram_file?id='.$post->id.'&inline=1')->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get('/telegram_file?id='.$post->id)->assertForbidden();
        app(\App\Services\AdminSettings::class)->set('content_protection_enabled', '0');
        $this->get('/telegram_file?id='.$post->id)->assertOk()->assertHeader('Content-Type', 'application/octet-stream');
        $other = User::create(['username' => 'private_other_'.Str::random(7), 'email' => Str::uuid().'@example.test', 'password' => 'FixturePassword123!', 'email_verified_at' => now()]);
        $this->actingAs($other);
        DB::table('user_sessions')->insert(['user_id' => $other->id, 'session_id' => session()->getId(), 'expires_at' => now()->addHour()]);
        $this->get('/telegram_file?id='.$post->id.'&inline=1')->assertForbidden();
    }

    public function test_known_utc_ingestion_is_correct_without_rewriting_history_and_exhaustion_is_remembered(): void
    {
        $channel = $this->channel();
        $epoch = 1793235600;
        $legacy = DB::table('telegram_posts')->insertGetId(['channel_id' => $channel->id, 'telegram_message_id' => 2, 'text' => 'Legacy fixture', 'posted_at' => gmdate('Y-m-d H:i:s', $epoch)]);
        $before = DB::table('telegram_posts')->where('id', $legacy)->value('posted_at');
        $this->assertSame(-10800, Carbon::parse($before)->timestamp - $epoch);
        $message = $this->message($channel, 3);
        $message['date'] = $epoch;
        $this->webhook($message)->assertOk();
        $current = DB::table('telegram_posts')->where('channel_id', $channel->id)->where('telegram_message_id', 3)->value('posted_at');
        $this->assertSame($epoch, Carbon::parse($current)->timestamp);
        $this->assertSame($before, DB::table('telegram_posts')->where('id', $legacy)->value('posted_at'));
        Http::fake(['https://t.me/s/*' => Http::response('<div class="tgme_channel_history"></div>')]);
        $result = app(TelegramService::class)->history($channel, 2);
        $this->assertTrue($result['available']);
        $this->assertFalse(app(TelegramService::class)->historyBounds($channel->id)['has_more']);
        $this->assertNull(DB::table('telegram_posts')->where('id', $legacy)->value('metadata_json'));
    }

    public function test_history_hydration_and_malformed_unrelated_callbacks_do_not_create_new_post_alerts(): void
    {
        $channel = $this->channel();
        DB::table('channel_followers')->insert(['channel_id' => $channel->id, 'user_id' => $this->member->id]);
        $id = DB::table('telegram_posts')->insertGetId(['channel_id' => $channel->id, 'telegram_message_id' => 10, 'text' => '', 'metadata_json' => json_encode(['source' => 'public_history', 'status' => 'remote_only', 'embed' => true])]);
        $before = DB::table('notifications')->where('user_id', $this->member->id)->count();
        $this->webhook($this->message($channel))->assertOk()->assertJson(['hydrated' => true]);
        $this->assertSame($before, DB::table('notifications')->where('user_id', $this->member->id)->count());
        $this->assertSame('Fixture post', DB::table('telegram_posts')->where('id', $id)->value('text'));
        $this->postJson('/webhooks/telegram', ['update_id' => 'bad', 'channel_post' => []], ['X-Telegram-Bot-Api-Secret-Token' => 'fixture-webhook-secret'])->assertStatus(400);
        $this->postJson('/webhooks/telegram', ['update_id' => 123, 'message' => ['text' => 'unrelated']], ['X-Telegram-Bot-Api-Secret-Token' => 'fixture-webhook-secret'])->assertOk()->assertJson(['ignored' => true]);
        $unknown = $this->message($channel, 100);
        $unknown['chat']['id'] = '-1009777777777';
        $this->webhook($unknown)->assertOk()->assertJson(['ignored' => true]);
        $this->assertSame(1, DB::table('telegram_posts')->where('channel_id', $channel->id)->count());
        Http::assertNothingSent();
    }

    public function test_attachment_and_cursor_roll_back_if_post_persistence_fails(): void
    {
        $channel = $this->channel(true);
        $before = app(TelegramChangeService::class)->snapshot();
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aKs8AAAAASUVORK5CYII=');
        Http::fake(function ($request) use ($png) {
            if (str_ends_with($request->url(), '/getFile')) { return Http::response(['ok' => true, 'result' => ['file_path' => 'photos/fixture.png']]); }
            if (str_ends_with($request->url(), '/photos/fixture.png')) { return Http::response($png); }
            throw new RuntimeException('Unexpected attachment request.');
        });
        DB::listen(function ($query) {
            if (str_starts_with($query->sql, 'insert into `telegram_posts`')) { throw new RuntimeException('Synthetic post persistence failure'); }
        });
        $message = $this->message($channel);
        unset($message['text']);
        $message['photo'] = [['file_id' => 'fixture-photo', 'file_unique_id' => 'fixture-unique', 'width' => 1, 'height' => 1]];
        $this->webhook($message)->assertStatus(503)->assertHeader('Retry-After', '10');
        $this->assertSame(0, DB::table('telegram_posts')->where('channel_id', $channel->id)->count());
        $this->assertSame($before, app(TelegramChangeService::class)->snapshot());
        $this->assertSame([], app(TelegramMediaService::class)->disk('private')->allFiles());
    }

    public function test_owner_leave_preserves_role_and_subscriber_estimates_do_not_sum_distinct_audiences(): void
    {
        $communityId = DB::table('communities')->insertGetId(['name' => 'Fixture community '.Str::random(8), 'slug' => Str::uuid(), 'creator_user_id' => $this->member->id]);
        DB::table('community_members')->insert(['community_id' => $communityId, 'user_id' => $this->member->id, 'role' => 'owner']);
        $channel = $this->channel();
        $this->loginMember();
        $this->postJson('/communities/leave', ['community_id' => $communityId])->assertOk()->assertJson(['joined' => true, 'role' => 'owner', 'owner_preserved' => true]);
        $this->postJson('/communities/follow', ['channel_id' => $channel->id])->assertOk()->assertJson(['followers' => 1, 'telegram_subscriber_estimate' => 100]);
        $this->get('/communities')->assertOk()->assertSee('Quesvi followers')->assertSee('Telegram subscriber estimate')->assertDontSee('101 subscribers');
    }

    public function test_mail_failure_preserves_account_and_token_with_truthful_recovery(): void
    {
        Mail::partialMock()->shouldReceive('raw')->andThrow(new RuntimeException('Synthetic mail outage'));
        $username = 'mail_fixture_'.Str::random(8);
        $email = Str::uuid().'@example.test';
        $this->post('/signup', ['username' => $username, 'email' => $email, 'password' => 'FixturePassword123!', 'password_confirmation' => 'FixturePassword123!'])->assertRedirect()->assertSessionHas('status', fn ($value) => str_contains($value, 'Account created') && str_contains($value, 'retry'));
        $user = User::where('email', $email)->firstOrFail();
        $this->assertTrue(DB::table('email_verifications')->where('user_id', $user->id)->exists());
        $this->post('/forgot', ['email' => $email])->assertRedirect()->assertSessionHas('status', fn ($value) => str_contains($value, 'requested') && str_contains($value, 'retry'));
        $this->assertTrue(DB::table('password_resets')->where('user_id', $user->id)->exists());
    }
}
