<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * `/answers/{id}` is a URL that only exists to point somewhere else: the thread page that
 * actually renders the answer. It must be a permanent, cacheable 301 to the right page of the
 * default answer order, and it must never be confused with `/answers/{id}/comments`, which is a
 * page in its own right (and in the sitemap).
 */
final class AnswerPermalinkRedirectTest extends TestCase
{
    private const ANSWERS = 12;

    private string $slug = 'permalink-fixture';

    /** @var list<int> */
    private array $answerIds = [];

    private int $questionId = 0;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'http://localhost']);
        URL::forceRootUrl('http://localhost');
        DB::beginTransaction();

        $userId = (int) DB::table('users')->insertGetId([
            'username' => 'permalink-fixture', 'email' => 'permalink@example.test', 'password' => 'x',
            'email_verified_at' => now(), 'created_at' => now(),
        ]);

        $this->questionId = (int) DB::table('questions')->insertGetId([
            'title' => 'Permalink fixture', 'slug' => $this->slug,
            'body' => str_repeat('Fixture body long enough not to count as thin. ', 4),
            'user_id' => $userId, 'audience' => 'public', 'published_at' => now(), 'created_at' => now(),
        ]);

        // Published minutes apart so "newest" (the default for a non-imported thread) is stable:
        // the last answer created is first on page one.
        for ($i = 0; $i < self::ANSWERS; $i++) {
            $this->answerIds[] = (int) DB::table('answers')->insertGetId([
                'question_id' => $this->questionId, 'user_id' => $userId,
                'body' => 'Permalink answer '.$i.' body text.', 'audience' => 'public',
                'published_at' => now()->subMinutes(self::ANSWERS - $i), 'created_at' => now(),
            ]);
        }
    }

    protected function tearDown(): void
    {
        while (DB::transactionLevel()) {
            DB::rollBack();
        }

        parent::tearDown();
    }

    /** @return list<int> ids of the answers the given page actually renders */
    private function renderedAnswerIds(string $query = ''): array
    {
        $response = $this->get('/'.$this->slug.$query);
        $response->assertOk();

        preg_match_all('#<article id="answer-(\d+)"#', (string) $response->getContent(), $matches);

        return array_map('intval', $matches[1]);
    }

    public function test_an_answer_on_page_two_redirects_to_page_two_with_its_anchor(): void
    {
        $onPageTwo = $this->renderedAnswerIds('?page=2');
        $this->assertNotEmpty($onPageTwo, 'fixture needs answers on page two');
        $id = $onPageTwo[0];

        $response = $this->get('/answers/'.$id);

        $response->assertStatus(301);
        $location = (string) $response->headers->get('Location');

        $this->assertStringEndsWith('?page=2#answer-'.$id, $location);
        $this->assertStringNotContainsString('answer_sort', $location, 'the permalink must not carry a sort');
    }

    public function test_an_answer_on_page_one_redirects_to_page_one_not_a_bare_url(): void
    {
        $onPageOne = $this->renderedAnswerIds();
        $this->assertNotEmpty($onPageOne, 'fixture needs answers on page one');
        $id = $onPageOne[0];

        $location = (string) $this->get('/answers/'.$id)->assertStatus(301)->headers->get('Location');

        $this->assertStringEndsWith('?page=1#answer-'.$id, $location);
        $this->assertStringNotContainsString('answer_sort', $location);
    }

    public function test_the_redirect_is_cacheable(): void
    {
        $cacheControl = (string) $this->get('/answers/'.$this->answerIds[0])->headers->get('Cache-Control');

        $this->assertStringContainsString('public', $cacheControl);
        $this->assertStringContainsString('max-age=86400', $cacheControl);
    }

    public function test_the_redirect_target_actually_contains_the_answer(): void
    {
        $id = $this->renderedAnswerIds('?page=2')[0];
        $location = (string) $this->get('/answers/'.$id)->headers->get('Location');

        $this->get($location)
            ->assertOk()
            ->assertSee('id="answer-'.$id.'"', false);
    }

    public function test_the_card_permalink_is_a_fragment_and_carries_the_absolute_answer_url(): void
    {
        $html = (string) $this->get('/'.$this->slug)->assertOk()->getContent();

        preg_match_all('#<a class="q-answer-permalink" href="([^"]+)" data-answer-url="([^"]+)"#', $html, $matches, PREG_SET_ORDER);

        $rendered = $this->renderedAnswerIds();
        $this->assertCount(count($rendered), $matches, 'every rendered answer needs a fragment permalink');

        foreach ($matches as [$anchor, $href, $absolute]) {
            $id = (int) substr($href, strlen('#answer-'));

            // The in-page link must not leave the document it is already on.
            $this->assertSame('#answer-'.$id, $href);
            $this->assertStringNotContainsString('/', $href);
            $this->assertStringContainsString('id="answer-'.$id.'"', $html, 'the fragment target must exist');

            // The absolute form stays for copy-link, and it still resolves through the 301.
            $this->assertSame('http://localhost/answers/'.$id, $absolute);
            $this->get($absolute)->assertStatus(301);
        }
    }

    public function test_the_comments_route_stays_a_page_and_is_not_collapsed_into_the_redirect(): void
    {
        $id = $this->answerIds[0];

        $this->get('/answers/'.$id)
            ->assertStatus(301);

        $comments = $this->get('/answers/'.$id.'/comments');
        $comments->assertOk();
        $this->assertNull($comments->headers->get('Location'), 'the comments page must not redirect');
        $comments->assertSee('Permalink answer '.array_search($id, $this->answerIds, true).' body text.', false);
    }

    public function test_an_unknown_answer_id_is_a_404(): void
    {
        $this->get('/answers/'.(max($this->answerIds) + 5000))->assertNotFound();
    }

    public function test_an_answer_whose_question_is_gone_is_a_404(): void
    {
        Schema::disableForeignKeyConstraints();

        try {
            $orphanId = (int) DB::table('answers')->insertGetId([
                'question_id' => 987654321, 'user_id' => null,
                'body' => 'Orphan answer body text.', 'audience' => 'public',
                'published_at' => now(), 'created_at' => now(),
            ]);

            $this->get('/answers/'.$orphanId)->assertNotFound();
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }
}
