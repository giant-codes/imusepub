<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * The thread page is the site's heaviest template, and answers are spun from a shared sentence
 * pool: past a handful, each extra answer costs markup and JSON-LD without adding information.
 * These assertions pin the three limits that keep it small — one answer in the structured data,
 * two divs per answer, at most eight answers rendered — plus the pagination that keeps the
 * remainder reachable.
 */
final class QuestionPageWeightTest extends TestCase
{
    private const ANSWERS = 12;

    private const RENDERED = 8;

    private string $slug = 'page-weight-fixture';

    /** @var list<int> */
    private array $answerIds = [];

    private int $leadIndex = 3;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'http://localhost']);
        URL::forceRootUrl('http://localhost');
        DB::beginTransaction();

        if (Schema::hasTable('quesvi_admin_settings')) {
            DB::table('quesvi_admin_settings')->insertOrIgnore([
                ['setting_key' => 'public_indexing', 'setting_value' => '1', 'encrypted' => 0],
                ['setting_key' => 'force_public_indexing', 'setting_value' => '1', 'encrypted' => 0],
            ]);
            DB::table('quesvi_admin_settings')->where('setting_key', 'canonical_domain')->delete();
        }

        $userId = (int) DB::table('users')->insertGetId([
            'username' => 'weight-fixture', 'email' => 'weight@example.test', 'password' => 'x',
            'created_at' => now(),
        ]);

        $questionId = (int) DB::table('questions')->insertGetId([
            'title' => 'Page weight fixture', 'slug' => $this->slug,
            'body' => str_repeat('Fixture body long enough not to count as thin. ', 4),
            'user_id' => $userId, 'audience' => 'public', 'published_at' => now(), 'created_at' => now(),
        ]);

        for ($i = 0; $i < self::ANSWERS; $i++) {
            $this->answerIds[] = (int) DB::table('answers')->insertGetId([
                'question_id' => $questionId, 'user_id' => $userId,
                'body' => 'Fixture answer '.$i.' body text.', 'audience' => 'public',
                'published_at' => now()->subMinutes(self::ANSWERS - $i), 'created_at' => now(),
            ]);
        }

        // Two answers tie on score, so the tie-break (lowest id) decides the lead: index 3.
        // answer_likes is keyed by (answer_id, user_id), so each like needs its own member.
        $likerIds = [];
        for ($n = 0; $n < 5; $n++) {
            $likerIds[] = (int) DB::table('users')->insertGetId([
                'username' => 'weight-liker-'.$n, 'email' => 'liker'.$n.'@example.test',
                'password' => 'x', 'created_at' => now(),
            ]);
        }

        foreach ([$this->leadIndex, 7] as $index) {
            foreach ($likerIds as $likerId) {
                DB::table('answer_likes')->insert([
                    'answer_id' => $this->answerIds[$index], 'user_id' => $likerId, 'created_at' => now(),
                ]);
            }
        }
    }

    protected function tearDown(): void
    {
        while (DB::transactionLevel()) {
            DB::rollBack();
        }

        parent::tearDown();
    }

    /** Renders the page and returns the HTML, failing loudly if it is not a 200. */
    private function page(string $query = ''): string
    {
        $response = $this->get('/'.$this->slug.$query);

        $response->assertOk();

        return (string) $response->getContent();
    }

    /** @return list<int> ids of the answers actually rendered, in order */
    private function renderedAnswerIds(string $html): array
    {
        preg_match_all('#<article id="answer-(\d+)"#', $html, $matches);

        return array_map('intval', $matches[1]);
    }

    private function structuredData(string $html): string
    {
        preg_match_all('#(?s)<script type="application/ld\+json">(.*?)</script>#', $html, $matches);

        foreach ($matches[1] as $block) {
            if (str_contains($block, '"QAPage"')) {
                return $block;
            }
        }

        return '';
    }

    /** @return array<string, mixed> */
    private function acceptedAnswer(string $jsonLd): array
    {
        $data = json_decode($jsonLd, true);
        $accepted = is_array($data) ? ($data['mainEntity']['acceptedAnswer'] ?? []) : [];

        return is_array($accepted) ? $accepted : [];
    }

    public function test_structured_data_carries_only_the_lead_answer_and_fits_the_budget(): void
    {
        $html = $this->page();
        $jsonLd = $this->structuredData($html);

        $this->assertNotSame('', $jsonLd, 'the thread must still ship a QAPage block');
        $this->assertLessThan(5120, strlen($jsonLd), 'the QAPage block must stay under 5 KB');

        $this->assertStringContainsString('"@type":"QAPage"', $jsonLd);
        $this->assertStringContainsString('"acceptedAnswer"', $jsonLd);
        $this->assertStringNotContainsString('"suggestedAnswer"', $jsonLd);
        $this->assertStringNotContainsString('"Comment"', $jsonLd);

        // One answer object, not one per rendered answer.
        $this->assertSame(1, substr_count($jsonLd, '"@type":"Answer"'));

        $this->assertStringContainsString('Fixture answer '.$this->leadIndex.' body text.', $jsonLd);
    }

    public function test_the_lead_answer_is_the_highest_scored_then_lowest_id(): void
    {
        $rendered = $this->renderedAnswerIds($this->page());

        $this->assertSame($this->answerIds[$this->leadIndex], $rendered[0], 'the lead answer is pinned first');
    }

    public function test_at_most_eight_answers_render_and_each_costs_two_divs(): void
    {
        $html = $this->page();
        $rendered = $this->renderedAnswerIds($html);

        $this->assertCount(self::RENDERED, $rendered);

        preg_match_all('#(?s)<article id="answer-\d+".*?</article>#', $html, $cards);
        $this->assertCount(self::RENDERED, $cards[0]);

        foreach ($cards[0] as $card) {
            $this->assertLessThanOrEqual(
                2,
                substr_count($card, '<div'),
                'an answer is a container plus a body, not a wrapper pyramid',
            );
        }
    }

    public function test_the_remainder_stays_reachable_and_page_one_keeps_the_canonical(): void
    {
        $first = $this->renderedAnswerIds($this->page());
        $second = $this->renderedAnswerIds($this->page('?page=2'));

        $this->assertCount(self::ANSWERS - self::RENDERED, $second, 'the rest is paginated, not dropped');
        $this->assertSame([], array_intersect($first, $second), 'no answer is shown twice');

        // The existing rule: every ?page=N canonicalises to page one, so the sitemap stays
        // page-1-only and nothing here needs a sitemap change.
        foreach (['', '?page=2'] as $query) {
            preg_match('#<link rel="canonical" href="([^"]+)"#', $this->page($query), $match);
            $this->assertSame('http://localhost/'.$this->slug, $match[1] ?? '');
        }
    }

    public function test_answer_sort_still_reorders_the_rest(): void
    {
        $oldest = $this->renderedAnswerIds($this->page('?answer_sort=oldest'));

        // The lead stays pinned; the remainder follows the requested sort.
        $this->assertSame($this->answerIds[$this->leadIndex], $oldest[0]);
        $this->assertSame($this->answerIds[0], $oldest[1]);
    }

    public function test_pages_are_disjoint_and_cover_every_answer(): void
    {
        $first = $this->renderedAnswerIds($this->page());
        $second = $this->renderedAnswerIds($this->page('?page=2'));

        $this->assertCount(self::RENDERED, $first);
        $this->assertCount(self::ANSWERS - self::RENDERED, $second);
        $this->assertSame([], array_intersect($first, $second), 'the offset must be applied, not ignored');
        $this->assertCount(self::ANSWERS, array_unique([...$first, ...$second]), 'every answer stays reachable');
    }

    public function test_page_links_pair_up_and_the_canonical_stays_on_page_one(): void
    {
        $one = $this->page();
        $two = $this->page('?page=2');

        $this->assertMatchesRegularExpression('#<link rel="next" href="[^"]+\?page=2">#', $one);
        $this->assertStringNotContainsString('rel="prev"', $one);
        $this->assertMatchesRegularExpression('#<link rel="prev" href="[^"]+">#', $two);
        $this->assertStringNotContainsString('rel="next"', $two);

        foreach ([$one, $two] as $html) {
            $this->assertStringContainsString('<link rel="canonical" href="http://localhost/'.$this->slug.'">', $html);
        }
    }

    public function test_the_structured_data_answer_is_rendered_on_the_page(): void
    {
        $html = $this->page();
        $accepted = $this->acceptedAnswer($this->structuredData($html));

        $this->assertNotEmpty($accepted['url'] ?? null, 'the accepted answer must carry a url');
        $this->assertStringContainsString(
            'id="'.basename(str_replace('#', '/', (string) $accepted['url'])).'"',
            $html,
            'acceptedAnswer must point at an answer the page actually renders',
        );
    }

    public function test_the_structured_data_answer_url_is_the_fragment_on_its_page(): void
    {
        $html = $this->page();
        $jsonLd = $this->structuredData($html);
        $accepted = $this->acceptedAnswer($jsonLd);
        $url = (string) ($accepted['url'] ?? '');

        $this->assertSame(
            'http://localhost/'.$this->slug.'?page=1#answer-'.$this->answerIds[$this->leadIndex],
            $url,
            'the structured-data answer must point at the fragment, not the 301 endpoint',
        );

        $response = $this->get($url);
        $response->assertOk();
        $this->assertNull($response->headers->get('Location'), 'the fragment URL must not redirect');
        $response->assertSee('id="answer-'.$this->answerIds[$this->leadIndex].'"', false);

        // Only the acceptedAnswer url changed; the rest of the block is stable render to render.
        unset($accepted['url']);
        $jsonLdAgain = $this->structuredData($this->page());
        $acceptedAgain = $this->acceptedAnswer($jsonLdAgain);
        unset($acceptedAgain['url']);

        $this->assertSame(1, substr_count($jsonLd, '?page='));
        $this->assertSame($accepted, $acceptedAgain);
        $this->assertStringContainsString('Fixture answer '.$this->leadIndex.' body text.', (string) ($accepted['text'] ?? ''));
    }

    public function test_every_card_links_to_its_own_permalink(): void
    {
        $html = $this->page();

        foreach ($this->renderedAnswerIds($html) as $id) {
            $this->assertStringContainsString(
                '<a class="q-answer-permalink" href="#answer-'.$id.'" data-answer-url="http://localhost/answers/'.$id.'"',
                $html,
            );
        }
    }

    public function test_the_permalink_lands_on_the_page_that_holds_the_answer(): void
    {
        $pageOne = $this->renderedAnswerIds($this->page());
        $pageTwo = $this->renderedAnswerIds($this->page('?page=2'));

        foreach ([...$pageOne, ...$pageTwo] as $id) {
            $location = (string) $this->get('/answers/'.$id)->headers->get('Location');

            preg_match('#[?&]page=(\d+)#', $location, $match);
            $page = (int) ($match[1] ?? 1);

            $this->assertContains($id, $page === 2 ? $pageTwo : $pageOne, "the permalink for {$id} landed on the wrong page");
        }
    }
}
