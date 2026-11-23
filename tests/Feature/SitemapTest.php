<?php

namespace Tests\Feature;

use App\Services\AdminSettings;
use App\Services\ContentAccess;
use App\Services\SitemapBuilder;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use RuntimeException;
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

        config(['app.url' => 'https://imusepub.com']);
        // app.url alone is not enough: `url()` resolves against the request root, which in
        // CLI carries the /imusepub base path, so `$this->get('/sitemap.xml')` would 404.
        URL::forceRootUrl('https://imusepub.com');

        $this->dir = storage_path('app/_sitemap-test');

        if (! is_dir($this->dir)) {
            mkdir($this->dir, 0755, true);
        }

        foreach (glob($this->dir.DIRECTORY_SEPARATOR.'*') ?: [] as $file) {
            if (is_dir($file)) {
                foreach (glob($file.DIRECTORY_SEPARATOR.'*') ?: [] as $inner) {
                    @unlink($inner);
                }

                @rmdir($file);
            } else {
                @unlink($file);
            }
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
            .'<sitemap><loc>http://localhost/imusepub/sitemap-main.xml</loc></sitemap>'
            .'<sitemap><loc>http://localhost/imusepub/sitemap-replies-2.xml</loc></sitemap>'
            .'</sitemapindex>';

        Http::fake([
            'http://localhost/imusepub/sitemap.xml' => Http::response($index, 200),
            'http://localhost/imusepub/sitemap-main.xml' => Http::response($this->urlset(['http://localhost/imusepub/']), 200),
            'http://localhost/imusepub/sitemap-replies-2.xml' => Http::response('', 404),
        ]);

        $this->artisan('sitemap:verify', ['--remote' => true])
            ->expectsOutputToContain('HTTP 404 for http://localhost/imusepub/sitemap-replies-2.xml')
            ->assertExitCode(1);
    }

    /** The happy path over HTTP, so the remote check is not only ever red. */
    public function test_remote_verify_passes_on_a_complete_set(): void
    {
        $index = '<?xml version="1.0" encoding="UTF-8"?>'
            .'<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
            .'<sitemap><loc>http://localhost/imusepub/sitemap-main.xml</loc></sitemap>'
            .'</sitemapindex>';

        Http::fake([
            'http://localhost/imusepub/sitemap.xml' => Http::response($index, 200),
            'http://localhost/imusepub/sitemap-main.xml' => Http::response($this->urlset(['http://localhost/imusepub/', 'http://localhost/imusepub/topics']), 200),
            'http://localhost/imusepub/' => Http::response('ok', 200),
            'http://localhost/imusepub/topics' => Http::response('ok', 200),
        ]);

        $this->artisan('sitemap:verify', ['--remote' => true])->assertExitCode(0);
    }

    /**
     * Two names, one command: `seo:sitemaps` is `$aliases` on the same class, so a refactor
     * that updates only one of them would show up here as differing bytes.
     */
    public function test_alias_is_the_same_command_and_writes_identical_bytes(): void
    {
        $this->seedAnswers();

        $one = $this->dir.DIRECTORY_SEPARATOR.'canonical';
        $two = $this->dir.DIRECTORY_SEPARATOR.'alias';

        $this->assertSame(
            Command::SUCCESS,
            Artisan::call('sitemap:generate', ['--path' => $one, '--chunk' => 2]),
            Artisan::output(),
        );
        $this->assertSame(
            Command::SUCCESS,
            Artisan::call('seo:sitemaps', ['--path' => $two, '--chunk' => 2]),
            Artisan::output(),
        );

        $names = $this->namesIn($one);
        $this->assertNotEmpty($names);
        $this->assertSame($names, $this->namesIn($two));

        foreach ($names as $name) {
            $this->assertSame(
                (string) file_get_contents($one.DIRECTORY_SEPARATOR.$name),
                (string) file_get_contents($two.DIRECTORY_SEPARATOR.$name),
                $name.' differs between sitemap:generate and seo:sitemaps',
            );
        }
    }

    /**
     * A run that dies mid-way must leave the set that is already being served untouched:
     * regeneration is staged and swapped, and the index moves last.
     */
    public function test_mid_run_failure_leaves_the_previous_set_live(): void
    {
        $this->seedAnswers(6, 0);
        $this->generate(2);

        $served = $this->snapshot();
        $this->assertNotEmpty($served);

        // The second chunk write dies, an eighth of the way through the reply set.
        $failing = $this->builderFailingOnChunk(2);
        $failing->replyChunk = 2;
        $this->app->instance(SitemapBuilder::class, $failing);

        $status = Artisan::call('sitemap:generate', ['--path' => $this->dir]);

        $this->assertNotSame(Command::SUCCESS, $status, Artisan::output());
        $this->assertSame($served, $this->snapshot(), 'the served set must be byte-identical');
        $this->assertDirectoryDoesNotExist($this->dir.DIRECTORY_SEPARATOR.'sitemap-staging');

        // The old index is still what the route serves, and every child it names is there.
        $this->app->usePublicPath($this->dir);

        $response = $this->get('/sitemap.xml');

        $response->assertOk();
        $body = (string) $response->getContent();

        foreach ($this->locsOf('sitemap.xml') as $loc) {
            $this->assertStringContainsString($loc, $body);
            $this->assertFileExists($this->dir.DIRECTORY_SEPARATOR.basename((string) parse_url($loc, PHP_URL_PATH)));
        }
    }

    /** `--strict` refuses to publish a short set rather than replacing a complete one. */
    public function test_strict_short_run_does_not_publish(): void
    {
        $this->seedAnswers();
        $this->generate(2);

        $served = $this->snapshot();
        $this->assertNotEmpty($served);

        // Pretend the eligible set grew after the chunks were read.
        $inflated = $this->builderWithInflatedCount();
        $inflated->replyChunk = 2;
        $this->app->instance(SitemapBuilder::class, $inflated);

        $this->artisan('sitemap:generate', ['--path' => $this->dir, '--strict' => true])
            ->expectsOutputToContain('content moved during the run')
            ->expectsOutputToContain('the live set is untouched')
            ->assertExitCode(1);

        $this->assertSame($served, $this->snapshot(), 'a refused run must not publish');
        $this->assertDirectoryDoesNotExist($this->dir.DIRECTORY_SEPARATOR.'sitemap-staging');
    }

    /**
     * The index is staged and moved last, so failing while producing it cannot leave the live
     * index missing or half-published. This is the case the old write-in-place order got
     * wrong: it deleted the index before the new one existed.
     */
    public function test_failure_building_the_index_keeps_the_old_index_live(): void
    {
        $this->seedAnswers(6, 0);
        $this->generate(2);

        $served = $this->snapshot();
        $this->assertArrayHasKey('sitemap.xml', $served);

        $failing = $this->builderFailingOnIndex();
        $failing->replyChunk = 2;
        $this->app->instance(SitemapBuilder::class, $failing);

        $this->assertNotSame(Command::SUCCESS, Artisan::call('sitemap:generate', ['--path' => $this->dir]));
        $this->assertSame($served, $this->snapshot(), 'the served set must be byte-identical');

        // The route renders through the container's builder, so put a working one back. What
        // matters is that the OLD index is still live and still served, not a 503.
        $this->app->instance(SitemapBuilder::class, new SitemapBuilder(
            $this->app->make(ContentAccess::class),
            $this->app->make(AdminSettings::class),
        ));

        $this->app->usePublicPath($this->dir);
        $this->get('/sitemap.xml')->assertOk()->assertSee('sitemap-replies-1.xml');

        // Whatever staging a failed run leaves behind must not disturb the next run.
        $this->app->instance(SitemapBuilder::class, new SitemapBuilder(
            $this->app->make(ContentAccess::class),
            $this->app->make(AdminSettings::class),
        ));

        $this->assertSame(
            Command::SUCCESS,
            Artisan::call('sitemap:generate', ['--path' => $this->dir, '--chunk' => 2]),
            Artisan::output(),
        );
        $this->assertSame($served, $this->snapshot(), 'a re-run over the same fixture publishes the same bytes');
        $this->assertDirectoryDoesNotExist($this->dir.DIRECTORY_SEPARATOR.'sitemap-staging');
    }

    /** @return array<string, string> filename => contents, of the published set only */
    private function snapshot(): array
    {
        $out = [];

        foreach (glob($this->dir.DIRECTORY_SEPARATOR.'sitemap*.xml') ?: [] as $path) {
            $out[basename($path)] = (string) file_get_contents($path);
        }

        ksort($out);

        return $out;
    }

    /** @return list<string> */
    private function namesIn(string $dir): array
    {
        $names = array_map('basename', glob($dir.DIRECTORY_SEPARATOR.'sitemap*.xml') ?: []);
        sort($names);

        return $names;
    }

    /** A builder whose chunk writer throws on the Nth window. */
    private function builderFailingOnChunk(int $failOn): SitemapBuilder
    {
        return new class($this->app->make(ContentAccess::class), $this->app->make(AdminSettings::class), $failOn) extends SitemapBuilder
        {
            private int $calls = 0;

            public function __construct(ContentAccess $access, AdminSettings $settings, private int $failOn)
            {
                parent::__construct($access, $settings);
            }

            public function replyWindow(int $afterId, int $limit): Collection
            {
                if (++$this->calls === $this->failOn) {
                    throw new RuntimeException('chunk writer died');
                }

                return parent::replyWindow($afterId, $limit);
            }
        };
    }

    /** A builder that dies while the index is being produced. */
    private function builderFailingOnIndex(): SitemapBuilder
    {
        return new class($this->app->make(ContentAccess::class), $this->app->make(AdminSettings::class)) extends SitemapBuilder
        {
            public function __construct(ContentAccess $access, AdminSettings $settings)
            {
                parent::__construct($access, $settings);
            }

            public function index(array $files): string
            {
                throw new RuntimeException('index writer died');
            }
        };
    }

    /** A builder that reports more eligible rows than it wrote. */
    private function builderWithInflatedCount(): SitemapBuilder
    {
        return new class($this->app->make(ContentAccess::class), $this->app->make(AdminSettings::class)) extends SitemapBuilder
        {
            public function __construct(ContentAccess $access, AdminSettings $settings)
            {
                parent::__construct($access, $settings);
            }

            public function freshReplyCount(): int
            {
                return parent::freshReplyCount() + 999;
            }
        };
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
