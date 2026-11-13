<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * The activity popup and the ad rotator used to be identified by an inline marker script. The
 * payloads are fetched now, so instant navigation has to re-key on the payload elements and
 * re-arm only what the destination actually carries.
 */
final class InstantNavigationPayloadTest extends TestCase
{
    private function script(string $name): string
    {
        return (string) file_get_contents(public_path('assets/js/'.$name));
    }

    public function test_the_removed_inline_marker_is_no_longer_referenced(): void
    {
        $this->assertStringNotContainsString('window.darkQuoraActivityPopup =', $this->script('instant-navigation.js'));
        $this->assertStringContainsString('data-activity-popup-url', $this->script('instant-navigation.js'));
        $this->assertStringContainsString('data-ad-rotations-url', $this->script('instant-navigation.js'));
    }

    public function test_both_payloads_are_re_armed_after_a_swap_and_only_when_present(): void
    {
        $navigation = $this->script('instant-navigation.js');

        foreach (['dq:arm-activity-popup', 'dq:arm-ad-rotations'] as $event) {
            $this->assertStringContainsString($event, $navigation, "a swap must re-arm via {$event}");
            $this->assertMatchesRegularExpression(
                '#if \(document\.querySelector\(\'\[data-(activity-popup|ad-rotations)-url\]\'\)\)[^\n]*'.$event.'#',
                $navigation,
                "{$event} must be gated on its own element being present",
            );
        }

        $this->assertStringContainsString("addEventListener('dq:arm-activity-popup'", $this->script('community-activity-popup.js'));
        $this->assertStringContainsString("addEventListener('dq:arm-ad-rotations'", $this->script('marketplace-ads.js'));
    }
}
