<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * B6: long titles are cut at a word boundary, short ones are extended, slugs never change.
 */
final class ArchiveTitlesTest extends TestCase
{
    private int $authorId;

    private function question(string $title, string $slug): int
    {
        return (int) DB::table('questions')->insertGetId([
            'user_id' => null, 'imported_author_id' => $this->authorId, 'title' => $title, 'slug' => $slug,
            'body' => str_repeat('Body. ', 25), 'audience' => 'public',
            'created_at' => now()->subDays(400), 'updated_at' => now()->subDays(400), 'published_at' => now()->subDays(400),
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->authorId = (int) DB::table('imported_discussion_authors')->insertGetId([
            'source_scope_hash' => str_repeat('a', 64),
            'source_author_key' => str_repeat('b', 64),
            'display_name' => '@titleauthor',
            'created_at' => now(),
        ]);
    }

    public function test_long_titles_are_cut_at_a_word_boundary_and_short_ones_extended(): void
    {
        $long = 'How do you reconcile a very long imported title that runs well past the hundred character mark and keeps going with more clauses';
        $short = 'Why cards fail';
        $longId = $this->question($long, 'long-title-slug');
        $shortId = $this->question($short, 'short-title-slug');

        Artisan::call('realism:archive:titles', ['--apply' => true]);

        $longTitle = (string) DB::table('questions')->where('id', $longId)->value('title');
        $shortTitle = (string) DB::table('questions')->where('id', $shortId)->value('title');

        $this->assertLessThanOrEqual(100, mb_strlen($longTitle));
        $this->assertGreaterThanOrEqual(20, mb_strlen($longTitle));
        $this->assertStringStartsWith('How do you reconcile', $longTitle, 'leading keyword words are kept');
        $this->assertStringNotContainsString('mark and keeps going,'.mb_substr($longTitle, -1), $longTitle);

        $this->assertGreaterThanOrEqual(20, mb_strlen($shortTitle));
        $this->assertStringStartsWith('Why cards fail', $shortTitle);

        // Slugs are untouched.
        $this->assertSame('long-title-slug', DB::table('questions')->where('id', $longId)->value('slug'));
        $this->assertSame('short-title-slug', DB::table('questions')->where('id', $shortId)->value('slug'));
    }
}
