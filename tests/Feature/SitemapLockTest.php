<?php

namespace Tests\Feature;

use App\Support\SitemapLock;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class SitemapLockTest extends TestCase
{
    public function test_only_one_writer_holds_a_group_lock_at_a_time(): void
    {
        $ran = SitemapLock::run('main', fn () => null);
        $this->assertTrue($ran);

        $held = Cache::lock('sitemap:group:main', 180);
        $this->assertTrue($held->get());

        $second = false;
        $this->assertFalse(SitemapLock::run('main', function () use (&$second): void {
            $second = true;
        }));
        $this->assertFalse($second, 'a held lock must make the second writer skip');

        $held->release();
        $this->assertTrue(SitemapLock::run('main', fn () => null));
    }

    public function test_a_held_group_lock_does_not_lose_entries(): void
    {
        // Force the sitemap on and give it one indexable url.
        foreach (['public_indexing' => '1', 'force_public_indexing' => '1', 'sitemap_enabled' => '1'] as $k => $v) {
            DB::table('quesvi_admin_settings')->updateOrInsert(['setting_key' => $k], ['setting_value' => $v, 'encrypted' => false, 'updated_at' => now()]);
        }

        $author = (int) DB::table('users')->insertGetId([
            'username' => 'lockauthor', 'email' => 'lock@example.test', 'password' => bcrypt('x'),
            'email_verified_at' => now()->subDays(200), 'created_at' => now()->subDays(200), 'signup_source' => 'password',
        ]);
        $slug = 'a-lock-test-question-about-things';
        DB::table('questions')->insert([
            'user_id' => $author, 'title' => 'A lock test question about things', 'slug' => $slug,
            'body' => str_repeat('Body. ', 25), 'audience' => 'public',
            'created_at' => now()->subHours(2), 'updated_at' => now()->subHours(2), 'published_at' => now()->subHours(2),
        ]);

        // First writer publishes sitemap-main.xml.
        app(\App\Services\Realism\RealismState::class)->dirtySitemap('main');
        $this->artisan('realism:sitemap', ['--force' => true])->assertSuccessful();
        $first = (string) @file_get_contents(public_path('sitemap-main.xml'));
        $this->assertStringContainsString($slug, $first);
        $locBefore = substr_count($first, '<loc>');
        $this->assertGreaterThan(0, $locBefore);

        // Second writer is blocked mid-swap: the file must be untouched, never truncated.
        DB::table('realism_state')->where('state_key', 'sitemap_dirty')->delete();
        app(\App\Services\Realism\RealismState::class)->dirtySitemap('main');

        $held = Cache::lock('sitemap:group:main', 180);
        $this->assertTrue($held->get());
        $this->artisan('realism:sitemap', ['--force' => true])->assertSuccessful();
        $held->release();

        $after = (string) @file_get_contents(public_path('sitemap-main.xml'));
        $this->assertSame($locBefore, substr_count($after, '<loc>'), 'no entries may be lost while locked');
        $this->assertStringContainsString($slug, $after);
    }
}
