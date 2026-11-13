<?php

namespace Tests\Feature;

use App\Services\AdminSettings;
use App\Services\ContentAccess;
use App\Services\SitemapBuilder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * Sitemap generation: chunk coverage, index integrity, uniqueness, host, XML, verify.
 *
 * The generator is the only source of truth, so every test drives the real command
 * into a scratch directory and then inspects what was written.
 */
class SitemapTest extends TestCase
{
    private const ELIGIBLE = 5;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'https://darkquora.com']);
        // app.url alone is not enough: `url()` resolves against the request root, which in
        // CLI carries the /darkquora base path, so `$this->get('/sitemap.xml')` would 404.
        URL::forceRootUrl('https://darkquora.com');

        $this->dir = storage_path('app/_sitemap-test');

        if (! is_dir($this->dir)) {
            mkdir($this->dir, 0755, true);
        }

        foreach (glob($this->dir.DIRECTORY_SEPARATOR.'*') ?: [] as $file) {
            @unlink($file);
        }

        // One builder instance shared with the command, so the test can shrink the
        // reply chunk and still exercise real multi-chunk writes.
        $this->app->singleton(
            SitemapBuilder::class,
            fn ($app): SitemapBuilder => new SitemapBuilder($app->make(ContentAccess::class), $app->make(AdminSettings::class)),
        );

        // The app stores settings in `quesvi_admin_settings` (setting_key), not `settings`.
        if (Schema::hasTable('quesvi_admin_settings')) {
            DB::table('quesvi_admin_settings')->where('setting_key', 'canonical_domain')->delete();
            DB::table('quesvi_admin_settings')->where('setting_key', 'force_public_indexing')->delete();

            // Without these the generator bails out and writes nothing.
            DB::table('quesvi_admin_settings')->insertOrIgnore([
                ['setting_key' => 'public_indexing', 'setting_value' => '1', 'encrypted' => 0],
                ['setting_key' => 'sitemap_enabled', 'setting_value' => '1', 'encrypted' => 0],
            ]);
        }
    }

    private function seedAnswers(int $eligible = self::ELIGIBLE, int $thin = 2): void
    {
        $userId = (int) DB::table('users')->insertGetId([
            'username' => 'sitemap-fixture', 'email' => 'sitemap@example.test', 'password' => 'x',
            'created_at' => now(),
        ]);

        $questionId = (int) DB::table('questions')->insertGetId([
            'title' => 'Sitemap fixture thread', 'slug' => 'sitemap-fixture-thread',
            'body' => str_repeat('Fixture body long enough not to be treated as thin. ', 4),
            'user_id' => $userId, 'audience' => 'public', 'published_at' => now(), 'created_at' => now(),
        ]);

        $makeAnswer = function (string $body, int $replies) use ($questionId, $userId): int {
            $answerId = (int) DB::table('answers')->insertGetId([
                'question_id' => $questionId, 'user_id' => $userId, 'body' => $body,
                'audience' => 'public', 'published_at' => now(), 'created_at' => now(),
            ]);

            for ($i = 0; $i < $replies; $i++) {
                DB::table('answer_comments')->insert([
                    'answer_id' => $answerId, 'user_id' => $userId,
                    'body' => 'Reply '.$i.' on '.$body, 'created_at' => now(),
                ]);
            }

            return $answerId;
        };

        for ($i = 0; $i < $eligible; $i++) {
            // 4 visible replies: below the old 32 threshold, above the 3-reply
            // canonical threshold, so the page is self-canonical and belongs here.
            $makeAnswer('Eligible answer '.$i, 4);
        }

        for ($i = 0; $i < $thin; $i++) {
            // 2 replies: the page canonicalises up to the thread, so it stays out.
            $makeAnswer('Thin answer '.$i, 2);
        }
    }

    /** @return array<string, int> filename => loc count */
    private function generate(?int $chunk = 2): array
    {
        if ($chunk !== null) {
            app(SitemapBuilder::class)->replyChunk = $chunk;
        }

        $status = Artisan::call('sitemap:generate', ['--path' => $this->dir]);

        $this->assertSame(Command::SUCCESS, $status, Artisan::output());

        $out = [];

        foreach (glob($this->dir.DIRECTORY_SEPARATOR.'sitemap-*.xml') ?: [] as $path) {
            $out[basename($path)] = substr_count((string) file_get_contents($path), '<loc>');
        }

        return $out;
    }

    /** @return list<string> */
    private function locsOf(string $file): array
    {
        preg_match_all('#<loc>([^<]+)</loc>#', (string) file_get_contents($this->dir.DIRECTORY_SEPARATOR.$file), $m);

        return $m[1];
    }

    // -- tests --------------------------------------------------------------

    /** Regression for the off-by-one: coverage must equal the source query exactly. */
    public function test_reply_chunk_coverage_equals_the_source_query_count(): void
    {
        $this->seedAnswers();

        $builder = app(SitemapBuilder::class);
        $files = $this->generate();

        $replyFiles = array_filter(array_keys($files), fn (string $n): bool => str_starts_with($n, 'sitemap-replies-'));

        $written = 0;

        foreach ($replyFiles as $file) {
            $written += $files[$file];
        }

        $this->assertSame($builder->replyCount(), $written, 'coverage must equal the source query row count');
        $this->assertSame(self::ELIGIBLE, $written, 'every eligible reply page belongs in the sitemap');
        $this->assertGreaterThan(1, count($replyFiles), 'a 2-url chunk over 5 rows must write multiple files');
    }

    /**
     * `replyCount()` is memoised for the length of a run; the coverage check must not be,
     * or a row that lands mid-generation is invisible to it.
     */
    public function test_fresh_reply_count_bypasses_the_memo(): void
    {
        $this->seedAnswers();

        $builder = app(SitemapBuilder::class);
        $memoised = $builder->replyCount();

        $this->assertSame(self::ELIGIBLE, $memoised);

        // One more eligible answer lands, as happens while a long generation runs.
        $questionId = (int) DB::table('questions')->value('id');
        $userId = (int) DB::table('users')->value('id');

        $answerId = (int) DB::table('answers')->insertGetId([
            'question_id' => $questionId, 'user_id' => $userId, 'body' => 'Late answer',
            'audience' => 'public', 'published_at' => now(), 'created_at' => now(),
        ]);

        for ($i = 0; $i < 4; $i++) {
            DB::table('answer_comments')->insert([
                'answer_id' => $answerId, 'user_id' => $userId, 'body' => 'late '.$i, 'created_at' => now(),
            ]);
        }

        $this->assertSame($memoised, $builder->replyCount(), 'the memo must not move');
        $this->assertSame($memoised + 1, $builder->freshReplyCount(), 'the fresh call must see it');
    }

    /** The generator states its coverage; --strict turns a short tail into a failure. */
    public function test_strict_generation_reports_exact_coverage(): void
    {
        $this->seedAnswers();

        $this->artisan('sitemap:generate', ['--path' => $this->dir, '--strict' => true])
            ->expectsOutputToContain('reply coverage: '.self::ELIGIBLE.' urls = '.self::ELIGIBLE.' eligible rows')
            ->assertExitCode(0);
    }

    /** The index is a directory listing: no entry without a file, no file without an entry. */
    public function test_index_entries_all_point_at_files_that_exist(): void
    {
        $this->seedAnswers();
        $files = $this->generate();

        $locs = $this->locsOf('sitemap.xml');

        $this->assertNotEmpty($locs);

        foreach ($locs as $loc) {
            $name = basename((string) parse_url($loc, PHP_URL_PATH));
            $this->assertArrayHasKey($name, $files, "index advertises {$name} which was never written");
        }

        foreach (array_keys($files) as $name) {
            if ($name === 'sitemap.xml') {
                continue;
            }

            $this->assertContains($name, array_map(static fn (string $l): string => basename($l), $locs));
        }
    }

    /** An empty group is omitted rather than advertised — the phantom `<loc>`. */
    public function test_empty_group_is_omitted_from_index_and_disk(): void
    {
        $files = $this->generate();

        $this->assertArrayNotHasKey('sitemap-replies-1.xml', $files);
        $this->assertArrayNotHasKey('sitemap-users.xml', $files);

        $locs = $this->locsOf('sitemap.xml');

        $this->assertNotEmpty($locs);
        $this->assertStringNotContainsString('sitemap-replies', implode("\n", $locs));
    }

    public function test_no_url_is_duplicated_across_the_set(): void
    {
        $this->seedAnswers();
        $files = $this->generate();

        $all = [];

        foreach (array_keys($files) as $name) {
            if ($name === 'sitemap.xml') {
                continue;
            }

            foreach ($this->locsOf($name) as $loc) {
                $this->assertArrayNotHasKey($loc, $all, "{$loc} appears in both {$name} and ".($all[$loc] ?? ''));
                $all[$loc] = $name;
            }
        }

        $this->assertNotEmpty($all);
    }

    public function test_every_loc_uses_the_apex_host(): void
    {
        $this->seedAnswers();
        $files = $this->generate();

        $base = rtrim(app(SitemapBuilder::class)->origin(), '/');

        foreach (array_keys($files) as $name) {
            foreach ($this->locsOf($name) as $loc) {
                $this->assertStringStartsWith($base, $loc);
                $this->assertStringNotContainsString('//www.', $loc);
            }
        }
    }

    public function test_every_file_is_valid_xml_under_the_cap(): void
    {
        $this->seedAnswers();
        $files = $this->generate();

        $this->assertStringContainsString('<sitemapindex', (string) file_get_contents($this->dir.'/sitemap.xml'));

        foreach (array_keys($files) as $name) {
            if ($name === 'sitemap.xml') {
                continue;
            }

            $xml = (string) file_get_contents($this->dir.DIRECTORY_SEPARATOR.$name);

            $this->assertStringContainsString('<urlset', $xml);
            $this->assertLessThanOrEqual(SitemapBuilder::MAX_URLS, $files[$name]);
            $this->assertNotFalse(@simplexml_load_string($xml), "{$name} does not parse");
        }
    }

    public function test_verify_command_passes_and_fails_on_a_missing_chunk(): void
    {
        $this->seedAnswers();
        $this->generate();

        // No return type: `Http::pool` wraps a stubbed reply in a promise, so a
        // `: Response` declaration on the fake violates its own signature.
        Http::fake(fn () => Http::response('ok', 200));

        $this->assertSame(
            Command::SUCCESS,
            Artisan::call('sitemap:verify', ['--path' => $this->dir]),
            Artisan::output(),
        );

        $chunk = glob($this->dir.DIRECTORY_SEPARATOR.'sitemap-replies-*.xml')[0];
        @unlink($chunk);

        $status = Artisan::call('sitemap:verify', ['--path' => $this->dir]);

        $this->assertNotSame(Command::SUCCESS, $status);
        $this->assertStringContainsString(basename($chunk), Artisan::output());
    }

    /**
     * Keyset paging must be a pure refactor: same ids, same order, same count. Offsets and
     * keysets only diverge when the table moves, so freeze the fixture and diff them.
     */
    public function test_keyset_paging_matches_offset_paging_on_a_frozen_fixture(): void
    {
        $this->seedAnswers(23, 0);

        $builder = app(SitemapBuilder::class);
        $builder->replyChunk = 5;

        $offset = [];

        for ($i = 1; $i <= 20; $i++) {
            $xml = $builder->replies($i);

            if ($builder->urlsIn($xml) === 0) {
                break;
            }

            $offset = [...$offset, ...$this->locsIn($xml)];
        }

        $keyset = [];
        $after = 0;

        for ($i = 1; $i <= 20; $i++) {
            $rows = $builder->replyWindow($after, $builder->replyChunk);

            if ($rows->isEmpty()) {
                break;
            }

            $keyset = [...$keyset, ...$this->locsIn($builder->repliesXml($rows))];
            $after = (int) $rows->last()->id;
        }

        $this->assertCount(23, $offset);
        $this->assertSame($offset, $keyset, 'keyset paging must yield the same ids in the same order');
    }

    /** The purge glob must reach the index itself: it has no hyphen to match. */
    public function test_purge_removes_the_index_itself(): void
    {
        // Stale artefacts from an older run, including the index.
        file_put_contents($this->dir.'/sitemap.xml', '<sitemapindex/>');
        file_put_contents($this->dir.'/sitemap-replies-77.xml', '<urlset/>');

        $this->seedAnswers();
        $this->generate();

        $this->assertFileDoesNotExist($this->dir.'/sitemap-replies-77.xml');

        $index = (string) file_get_contents($this->dir.'/sitemap.xml');

        $this->assertStringContainsString('<sitemapindex', $index);
        $this->assertStringContainsString('<sitemap><loc>', $index, 'the stale stub must have been replaced');
    }

    /** Nothing generated yet must not 404, or Google drops the sitemap. */
    public function test_route_fallback_returns_503_not_404_when_nothing_is_generated(): void
    {
        $this->app->usePublicPath($this->dir);

        $response = $this->get('/sitemap.xml');

        $response->assertStatus(503);
        $response->assertHeader('Retry-After', '600');
        $this->assertStringContainsString('<sitemapindex', (string) $response->getContent());
    }

    /** With files present the route serves the on-disk listing, never a guessed filename. */
    public function test_route_serves_the_generated_index_when_files_exist(): void
    {
        $this->seedAnswers();
        $this->app->usePublicPath($this->dir);
        $this->generate();

        $response = $this->get('/sitemap.xml');

        $response->assertOk();

        $body = (string) $response->getContent();

        $this->assertStringContainsString('<sitemapindex', $body);
        $this->assertStringContainsString('sitemap-main.xml', $body);
        $this->assertStringNotContainsString('sitemap-replies-99.xml', $body);
    }

    /** --remote checks the host over HTTP; a chunk the host does not answer must fail it. */
    public function test_remote_verify_fails_on_a_missing_chunk(): void
    {
        $index = '<?xml version="1.0" encoding="UTF-8"?>'
            .'<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
            .'<sitemap><loc>https://darkquora.com/sitemap-main.xml</loc></sitemap>'
            .'<sitemap><loc>https://darkquora.com/sitemap-replies-2.xml</loc></sitemap>'
            .'</sitemapindex>';

        Http::fake([
            'https://darkquora.com/sitemap.xml' => Http::response($index, 200),
            'https://darkquora.com/sitemap-main.xml' => Http::response($this->urlset(['https://darkquora.com/']), 200),
            'https://darkquora.com/sitemap-replies-2.xml' => Http::response('', 404),
        ]);

        $this->artisan('sitemap:verify', ['--remote' => true])
            ->expectsOutputToContain('HTTP 404 for https://darkquora.com/sitemap-replies-2.xml')
            ->assertExitCode(1);
    }

    /** The happy path over HTTP, so the remote check is not only ever red. */
    public function test_remote_verify_passes_on_a_complete_set(): void
    {
        $index = '<?xml version="1.0" encoding="UTF-8"?>'
            .'<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
            .'<sitemap><loc>https://darkquora.com/sitemap-main.xml</loc></sitemap>'
            .'</sitemapindex>';

        Http::fake([
            'https://darkquora.com/sitemap.xml' => Http::response($index, 200),
            'https://darkquora.com/sitemap-main.xml' => Http::response($this->urlset(['https://darkquora.com/', 'https://darkquora.com/topics']), 200),
            'https://darkquora.com/' => Http::response('ok', 200),
            'https://darkquora.com/topics' => Http::response('ok', 200),
        ]);

        $this->artisan('sitemap:verify', ['--remote' => true])->assertExitCode(0);
    }

    /** @param  list<string>  $urls */
    private function urlset(array $urls): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';

        foreach ($urls as $url) {
            $xml .= '<url><loc>'.$url.'</loc></url>';
        }

        return $xml.'</urlset>';
    }

    /** @return list<string> */
    private function locsIn(string $xml): array
    {
        preg_match_all('#<loc>([^<]+)</loc>#', $xml, $m);

        return $m[1];
    }
}
