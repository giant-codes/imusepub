@php
    $isAdminPage = request()->routeIs('admin.*')
        || preg_match('~(?:^|/)admin(?:/|$)~', request()->path()) === 1;
@endphp
@unless($isAdminPage)
@php
    $firstActivity = $events->first();
    $logoUrl = app_url('assets/img/dark-quora-mark.png?v='.filemtime(public_path('assets/img/dark-quora-mark.png')));
@endphp
<aside class="fb-notificationx fb-notificationx-{{ $options['desktopPosition'] }} fb-notificationx-mobile-{{ $options['mobilePosition'] }}" data-community-activity-popup role="status" aria-live="polite" aria-atomic="true">
    <a class="fb-notificationx-card" href="{{ $firstActivity['url'] }}" data-activity-link>
        <span class="fb-notificationx-media"><img src="{{ $logoUrl }}" alt="" width="56" height="56"></span>
        <span class="fb-notificationx-copy">
            <span class="fb-notificationx-identity"><strong data-activity-member><span data-activity-username>{{ $firstActivity['username'] }}</span>@if($firstActivity['country'])<span class="fb-notificationx-from" data-activity-from> from <span class="fb-notificationx-country" data-activity-country>{{ $firstActivity['country'] }}</span></span>@endif</strong>@if($firstActivity['flagUrl'])<img class="fb-notificationx-flag" src="{{ $firstActivity['flagUrl'] }}" alt="" width="22" height="13" data-activity-flag>@endif</span>
            <em class="fb-notificationx-action"><i class="bi {{ $firstActivity['actionIcon'] }}" aria-hidden="true" data-activity-icon></i><span data-activity-action>{{ $firstActivity['action'] }}</span></em>
            @if(!empty($firstActivity['title']))<span class="fb-notificationx-thread" data-activity-title>{{ $firstActivity['title'] }}</span>@endif
            <span class="fb-notificationx-foot">
                @if(!empty($firstActivity['topic']))<span class="fb-notificationx-topic" data-activity-topic>{{ $firstActivity['topic'] }}</span>@endif
                <time datetime="{{ $firstActivity['datetime'] }}" data-activity-time>{{ $firstActivity['time'] }}</time>
            </span>
        </span>
    </a>
    @if($options['soundEnabled'])
        <button class="fb-notificationx-sound" type="button" aria-label="Enable notification sound" data-activity-sound>
            <i class="bi bi-volume-mute-fill" aria-hidden="true"></i>
        </button>
    @endif
</aside>
<script>
window.darkQuoraActivityPopup = {
    events: @json($events->values()->all(), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT),
    options: @json($options, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT)
};
</script>
<script src="{{ app_url('assets/js/community-activity-popup.js?v='.filemtime(public_path('assets/js/community-activity-popup.js'))) }}" defer></script>
@endunless
