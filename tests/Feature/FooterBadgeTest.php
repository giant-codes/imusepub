<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * The footer badges are a claim about the page, not decoration: the thread pages carry house ad
 * creatives, so "No ads" was false. One source of truth, pinned to what renders.
 */
final class FooterBadgeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['app.url' => 'http://localhost']);
        URL::forceRootUrl('http://localhost');
    }

    public function test_the_footer_renders_exactly_the_configured_badges(): void
    {
        $badges = config('quesvi.footer.badges');

        $this->assertSame(['Open to read', 'House ads only', 'Unsponsored'], $badges);

        $html = (string) $this->get('/about')->assertOk()->getContent();

        preg_match('#<p class="q-footer-badges">(.*?)</p>#', $html, $match);
        $this->assertNotEmpty($match[1] ?? null, 'the footer badges block must render');

        preg_match_all('#<span>(.*?)</span>#', $match[1], $rendered);

        $this->assertSame($badges, $rendered[1], 'the footer must render the configured source');
        $this->assertStringNotContainsString('No ads', $match[1]);
    }
}
