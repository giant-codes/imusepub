<?php

namespace App\Services;

/**
 * The community activity popup payload.
 *
 * It used to be inlined into every response (tens of KB). Both the layout composer and the
 * /api/activity-popup.json endpoint build it here, so the two cannot drift.
 */
class ActivityPopupPayload
{
    /** The prompt's cap: the popup cycles a pool, so more than this never gets seen. */
    public const CAP = 20;

    /** The fields the popup actually reads. Anything else is page weight. */
    public const FIELDS = ['key', 'username', 'country', 'flagUrl', 'action', 'actionIcon', 'title', 'topic', 'time', 'datetime', 'url'];

    /** @return array{events: list<array<string,mixed>>, options: array<string,mixed>}|null */
    public function build(AdminSettings $settings, bool $trim = true): ?array
    {
        if (! $settings->enabled('activity_popup_enabled', true)) {
            return null;
        }

        $maxPerSession = max(1, min(20, (int) $settings->get('activity_popup_max_per_session', 5)));
        // A wider pool means more variety before an event comes round again.
        $feed = app(CommunityActivityFeed::class)->latest(60);

        if ($feed['events']->isEmpty()) {
            return null;
        }

        $legacyPosition = (string) $settings->get('activity_popup_position', 'bottom-right');
        $desktopPosition = (string) $settings->get('activity_popup_desktop_position', $legacyPosition);
        $mobilePosition = (string) $settings->get('activity_popup_mobile_position', $legacyPosition);
        $positions = ['top-left', 'top-center', 'top-right', 'bottom-left', 'bottom-center', 'bottom-right'];

        $events = $feed['events'];

        if ($trim) {
            $events = $events->take(self::CAP)
                ->map(static fn ($event): array => array_intersect_key((array) $event, array_flip(self::FIELDS)))
                ->values();
        }

        return [
            'events' => $events,
            'windowLabel' => $feed['windowLabel'],
            'options' => [
                'desktopPosition' => in_array($desktopPosition, $positions, true) ? $desktopPosition : 'bottom-right',
                'mobilePosition' => in_array($mobilePosition, $positions, true) ? $mobilePosition : 'bottom-right',
                'initialDelay' => max(1, min(60, (int) $settings->get('activity_popup_initial_delay', 6))),
                'duration' => max(4, min(30, (int) $settings->get('activity_popup_display_duration', 9))),
                'interval' => max(0, min(120, (int) $settings->get('activity_popup_interval', 1))),
                'maxPerSession' => $maxPerSession,
                'showMobile' => $settings->enabled('activity_popup_show_mobile', true),
                'soundEnabled' => $settings->enabled('activity_popup_sound_enabled', true),
                'windowLabel' => $feed['windowLabel'],
                // Being on the thread you are already reading makes the toast noise.
                'skipCurrentPage' => $settings->enabled('activity_popup_skip_current_page', true),
            ],
        ];
    }
}
