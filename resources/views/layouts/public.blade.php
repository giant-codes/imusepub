@php
    $publicMember = app(\App\Services\ContentAccess::class)->viewer(request());
    $publicHeaderCanMessage = auth()->check() && $publicMember !== null;
    $publicProfileAvatar = $publicMember?->profile_image ? app_media_url($publicMember->profile_image) : app_url('images/profile.png');
    $publicProfileUrl = $publicMember ? user_url($publicMember->username ?? null, (int) $publicMember->id) : null;
    $publicUnreadMessages = $publicMember ? app(\App\Services\UnreadMessageCount::class)->forUser((int) $publicMember->id) : 0;
    $publicTopics = collect();
    if ($publicMember) {
        $publicTopicCounts = app(\App\Services\ContentAccess::class)->scopeQuestions(\Illuminate\Support\Facades\DB::table('questions as q'), null)
            ->join('question_topics as qt', 'qt.question_id', '=', 'q.id')->select('qt.topic_id')
            ->selectRaw('COUNT(DISTINCT q.id) AS question_count')->groupBy('qt.topic_id')->pluck('question_count', 'topic_id');
        $publicTopics = \Illuminate\Support\Facades\DB::table('topics as t')->leftJoin('topic_admin_metadata as m', 'm.topic_id', '=', 't.id')
            ->where(fn ($query) => $query->whereNull('m.hidden')->orWhere('m.hidden', false))->select('t.id', 't.name', 't.slug', 'm.icon')->get()
            ->map(function ($topic) use ($publicTopicCounts) { $topic->question_count = (int) $publicTopicCounts->get($topic->id, 0); return $topic; })
            ->sortByDesc('question_count')->take(10)->values();
    }
@endphp
<!doctype html>
<html lang="en">
<head>@include('layouts._head')@if($publicMember)<meta name="notification-poll-url" content="{{ app_url('notifications_poll?summary=1') }}">@endif<link rel="stylesheet" href="{{ app_url('assets/css/marketplace-ads.css?v='.filemtime(public_path('assets/css/marketplace-ads.css'))) }}"><script src="{{ app_url('assets/js/marketplace-ads.js?v='.filemtime(public_path('assets/js/marketplace-ads.js'))) }}" defer></script></head>
{{-- The ad-rotation URL is emitted at the end of the body, and only when a slot rendered. --}}<body class="dashboard-page{{ app(\App\Services\AdminSettings::class)->contentProtectionEnabled() ? ' dq-content-protected' : '' }} q-public-body{{ $publicMember ? ' q-public-member' : '' }}{{ $publicMember && !request()->routeIs('root') ? ' member-topbar-page member-dashboard-page' : '' }}">
@include('components.matrix-background')
<div class="dq-crt" aria-hidden="true"></div>
<a class="skip-link" href="#main-content">Skip to content</a>
@if($publicMember && !request()->routeIs('root'))
<div class="dashboard-layout">
@include('layouts._member-topbar', ['member' => $publicMember, 'avatar' => $publicProfileAvatar, 'unreadMessages' => $publicUnreadMessages])
<aside class="dashboard-sidebar member-dashboard-sidebar" id="dashboard-sidebar" aria-label="iMusePub navigation">
    <nav class="sidebar-nav member-primary-nav" aria-label="Main navigation">
        <a href="{{ app_url('dashboard') }}" @if(request()->routeIs('dashboard')) class="active" aria-current="page" @endif><i class="bi bi-house-door" aria-hidden="true"></i>Dashboard</a>
        <a href="{{ app_url('ask') }}"><i class="bi bi-plus-circle" aria-hidden="true"></i>Ask a question</a>
        <a href="{{ app_url('drafts') }}"><i class="bi bi-file-earmark-text" aria-hidden="true"></i>Drafts</a>
        <a href="{{ $publicProfileUrl }}" @if(request()->is('user/*') || request()->is('settings')) class="active" aria-current="page" @endif><i class="bi bi-person" aria-hidden="true"></i>Profile</a>
    </nav>
    <p class="q-nav-label member-nav-label">TOPICS</p>
    <nav class="sidebar-nav member-topic-nav" aria-label="Topics">
        @foreach($publicTopics as $topic)<a href="{{ app_url('topics/'.$topic->slug) }}"><i class="{{ \App\Support\TopicIcons::for($topic->icon ?? null, $topic->slug) }}" aria-hidden="true"></i>{{ $topic->name }}</a>@endforeach
    </nav>
    <a class="member-sidebar-note" href="{{ app_url('topics') }}"><span><em data-typing data-typing-delay="150" data-typing-phrases='["Knowledge builds a safer world.","Explore ideas. Sharpen your thinking.","Ask better questions. Find clearer answers.","Knowledge grows through discussion.","Learn from the community. Share what you know.","Curiosity starts here. Keep exploring."]'>Knowledge builds a safer world.</em></span><span class="member-sidebar-note-action">Explore Topics <i class="bi bi-arrow-right" aria-hidden="true"></i></span></a>
    <div class="q-sidebar-account"><a class="q-account-row" href="{{ $publicProfileUrl }}"><img src="{{ $publicProfileAvatar }}" class="profile-card-avatar" alt="" width="40" height="40"><span><strong><x-user-identity :username="$publicMember->username" :user-id="$publicMember->id" :label="$publicMember->username" :show-country="false" /></strong></span></a><form class="sidebar-logout" method="post" action="{{ app_url('logout') }}">@csrf<button type="submit" class="q-button q-button-quiet"><i class="bi bi-box-arrow-right" aria-hidden="true"></i> Log out</button></form></div>
</aside>
<button class="sidebar-backdrop" type="button" aria-label="Close navigation" data-sidebar-close hidden></button>
<main class="dashboard-main" id="main-content" tabindex="-1"><div class="dashboard-content q-public-main">@include('layouts._messages')@yield('content')</div></main>
</div>
@else
<header class="q-public-header">
    <div class="q-header-inner">
        <a class="q-brand-link" href="{{ app_url() }}" aria-label="iMusePub home">@include('layouts._brand')</a>
        <form class="q-header-search" action="{{ app_url('search') }}" method="get" role="search"><label class="sr-only" for="header-search">Search questions</label><i class="bi bi-search" aria-hidden="true"></i><input id="header-search" name="q" type="search" maxlength="100" placeholder="Search dark web, privacy, and security…" value="{{ is_string(request()->query('q')) ? request()->query('q') : '' }}"><button type="submit" class="sr-only">Search</button></form>
        <div class="q-header-actions">
            @if($publicHeaderCanMessage)<a class="q-header-messages q-header-messages-desktop" href="{{ app_url('messages') }}" aria-label="Messages{{ $publicUnreadMessages > 0 ? ', '.$publicUnreadMessages.' unread' : '' }}" data-unread-messages-link data-full-unread-count="{{ $publicUnreadMessages }}">
                <img class="messages-icon-image" src="{{ app_url('assets/img/messages-icon.webp') }}" alt="" aria-hidden="true" width="57" height="38" decoding="async">
                <span class="header-message-badge" data-unread-messages-badge @if($publicUnreadMessages < 1) hidden @endif @if($publicUnreadMessages > 0) aria-label="{{ $publicUnreadMessages }} unread messages" @endif>{{ $publicUnreadMessages > 99 ? '99+' : ($publicUnreadMessages > 0 ? $publicUnreadMessages : '') }}</span>
            </a>@endif
            @if($publicMember)<a class="q-account-link" href="{{ app_url('dashboard') }}" aria-label="Open your dashboard"><i class="bi bi-person-circle" aria-hidden="true"></i><span>Dashboard</span></a>@else<a class="q-login-link" href="{{ app_url('login') }}">Sign in</a><a class="q-signup-link q-button q-button-secondary" href="{{ app_url('signup') }}">Sign up</a>@endif
            @if($publicMember && !request()->routeIs('root'))
                <a class="q-header-member-icon q-header-member-profile" href="{{ user_url($publicMember->username ?? null, (int) $publicMember->id) }}" aria-label="Your profile"><img src="{{ $publicProfileAvatar }}" alt="" width="32" height="32"></a>
            @endif
            <a class="q-button q-ask-link" href="{{ app_url('ask') }}"><i class="bi bi-plus-lg" aria-hidden="true"></i><span class="q-ask-desktop">Ask a question</span><span class="q-ask-mobile">Ask</span></a>
            @if($publicHeaderCanMessage)<a class="q-header-messages q-header-messages-mobile" href="{{ app_url('messages') }}" aria-label="Messages{{ $publicUnreadMessages > 0 ? ', '.$publicUnreadMessages.' unread' : '' }}" data-unread-messages-link data-full-unread-count="{{ $publicUnreadMessages }}">
                <img class="messages-icon-image" src="{{ app_url('assets/img/messages-icon.webp') }}" alt="" aria-hidden="true" width="57" height="38" decoding="async">
                <span class="header-message-badge" data-unread-messages-badge @if($publicUnreadMessages < 1) hidden @endif @if($publicUnreadMessages > 0) aria-label="{{ $publicUnreadMessages }} unread messages" @endif>{{ $publicUnreadMessages > 99 ? '99+' : ($publicUnreadMessages > 0 ? $publicUnreadMessages : '') }}</span>
            </a>@endif
            <details class="q-mobile-menu">
                <summary aria-label="Open navigation" aria-expanded="false"><i class="bi bi-list" aria-hidden="true"></i></summary>
                <nav aria-label="Mobile navigation">
                    @unless($publicMember)
                        <div class="tm-mobile-auth" aria-label="Account access">
                            <a class="tm-mobile-login" href="{{ app_url('login') }}">Log in</a>
                            <a class="tm-mobile-signup" href="{{ app_url('signup') }}">Create account</a>
                        </div>
                    @endunless
                    <a href="{{ app_url('topics') }}">Explore topics</a>
                    <a href="{{ app_url('ask') }}">Ask a question</a>
                    @if($publicMember)
                        <a href="{{ app_url('drafts') }}">Your drafts</a>
                        <a href="{{ app_url('dashboard') }}">Dashboard</a>
                        <a href="{{ $publicProfileUrl }}">Profile</a>
                    @endif
                    <div class="tm-menu-apps" aria-label="Install iMusePub on your device">
                        <a class="tm-app-install" href="{{ app_url('downloads/imusepub.mobileconfig') }}" data-ios-profile-link aria-label="Add iMusePub to the Home Screen on iPhone or iPad"><i class="bi bi-apple" aria-hidden="true"></i><span><small>iPhone &amp; iPad</small><strong>Add to Home Screen</strong></span></a>
                        <a class="tm-app-install" href="{{ app_url('?install=android') }}" data-android-install aria-label="Install iMusePub on Android"><i class="bi bi-android" aria-hidden="true"></i><span><small>Android</small><strong>Install iMusePub</strong></span></a>
                    </div>
                    <p data-pwa-install-help role="status" aria-live="polite" hidden></p>
                </nav>
            </details>
        </div>
    </div>
</header>
<main class="q-public-main" id="main-content" tabindex="-1">@include('layouts._messages')@yield('content')</main>
@endif
@include('layouts._footer')
@if(!request()->routeIs('messages', 'messages.start', 'messages.show', 'notifications') && !empty($globalActivityPopup))
    @include('components.community-activity-popup', ['events' => $globalActivityPopup['events'], 'options' => $globalActivityPopup['options']])
@endif
<script src="{{ app_url('media.js') }}" defer></script>
<script src="{{ app_url('assets/js/app.js?v='.filemtime(public_path('assets/js/app.js'))) }}" defer></script>
<script src="{{ app_url('assets/js/dark-quora.js?v='.filemtime(public_path('assets/js/dark-quora.js'))) }}" defer></script>
<script src="{{ app_url('assets/js/pwa-install.js?v='.filemtime(public_path('assets/js/pwa-install.js'))) }}" defer></script>
<script src="{{ app_url('assets/js/instant-navigation.js?v='.filemtime(public_path('assets/js/instant-navigation.js'))) }}" defer></script>
<script src="{{ app_url('assets/js/feed-infinite.js?v='.filemtime(public_path('assets/js/feed-infinite.js'))) }}" defer></script>
<script src="{{ app_url('assets/js/compact-feed.js?v='.filemtime(public_path('assets/js/compact-feed.js'))) }}" defer></script>
@if($adRotationPlacements = app(\App\Services\MarketplaceAdService::class)->usedPlacements())<span hidden data-ad-rotations-url="{{ app_url('api/ad-rotations.json?placements='.implode(',', $adRotationPlacements)) }}"></span>@endif
@stack('scripts')
</body>
</html>
