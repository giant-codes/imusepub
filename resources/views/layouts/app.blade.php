@php
    $member = auth()->user();
    $emailVerificationPending = !$member->email_verified_at && !in_array($member->signup_source, ['imported', 'telegram'], true);
    $currentSection = $section ?? request()->query('section', 'feed');
    $isMemberDashboard = request()->routeIs('dashboard') && $currentSection === 'feed';
    $avatar = $member->profile_image ? app_media_url($member->profile_image) : app_url('images/profile.png');
    if (!isset($dashboardTopics)) {
        $topicCounts = app(\App\Services\ContentAccess::class)->scopeQuestions(\Illuminate\Support\Facades\DB::table('questions as q'), null)
            ->join('question_topics as qt', 'qt.question_id', '=', 'q.id')->select('qt.topic_id')
            ->selectRaw('COUNT(DISTINCT q.id) AS question_count')->groupBy('qt.topic_id')->pluck('question_count', 'topic_id');
        $dashboardTopics = \Illuminate\Support\Facades\DB::table('topics as t')->leftJoin('topic_admin_metadata as m', 'm.topic_id', '=', 't.id')
            ->where(fn ($query) => $query->whereNull('m.hidden')->orWhere('m.hidden', false))->select('t.id', 't.name', 't.slug')->get()
            ->map(function ($topic) use ($topicCounts) { $topic->question_count = (int) $topicCounts->get($topic->id, 0); return $topic; })
            ->sortByDesc('question_count')->take(10)->values();
    }
    $profileUrl = user_url($member->username ?? null, (int) $member->id);
@endphp
<!doctype html>
<html lang="en">
<head>@include('layouts._head')<link rel="stylesheet" href="{{ app_url('assets/css/marketplace-ads.css?v='.filemtime(public_path('assets/css/marketplace-ads.css'))) }}"><script src="{{ app_url('assets/js/marketplace-ads.js?v='.filemtime(public_path('assets/js/marketplace-ads.js'))) }}" defer></script><meta name="notification-poll-url" content="{{ app_url('notifications_poll?summary=1') }}"></head>
{{-- Always emitted, even with no ads: the payload is fetched, and an empty registry is harmless. --}}<body class="dashboard-page{{ app(\App\Services\AdminSettings::class)->contentProtectionEnabled() ? ' dq-content-protected' : '' }} app-body q-member-body member-topbar-page member-dashboard-page{{ isset($kind) && in_array($kind, ['question', 'answer'], true) ? ' q-composer-body' : '' }}">
@include('components.matrix-background')
<a class="skip-link" href="#main-content">Skip to content</a>
<noscript><nav class="q-fallback-nav" aria-label="Dark Quora navigation"><a href="{{ app_url('dashboard') }}">Dashboard</a><a href="{{ app_url('topics') }}">Topics</a><a href="{{ app_url('ask') }}">Ask</a><a href="{{ app_url('drafts') }}">Drafts</a><a href="{{ $profileUrl }}">Profile</a><form method="post" action="{{ app_url('logout') }}">@csrf<button type="submit">Log out</button></form></nav></noscript>
<div class="dashboard-layout">
    @include('layouts._member-topbar', ['member' => $member, 'avatar' => $avatar, 'unreadMessages' => $unreadMessages ?? app(\App\Services\UnreadMessageCount::class)->forUser((int) $member->id)])
    <aside class="dashboard-sidebar member-dashboard-sidebar" id="dashboard-sidebar" aria-label="Dark Quora navigation">
        <nav class="sidebar-nav member-primary-nav" aria-label="Main navigation">
            <a href="{{ app_url('dashboard') }}" @if(request()->routeIs('dashboard') && $currentSection === 'feed') class="active" aria-current="page" @endif><i class="bi bi-house-door" aria-hidden="true"></i>Dashboard</a>
            <a href="{{ app_url('ask') }}"><i class="bi bi-plus-circle" aria-hidden="true"></i>Ask a question</a>
            <a href="{{ app_url('drafts') }}"><i class="bi bi-file-earmark-text" aria-hidden="true"></i>Drafts</a>
            <a href="{{ $profileUrl }}" @if(request()->is('user/*') || request()->is('settings')) class="active" aria-current="page" @endif><i class="bi bi-person" aria-hidden="true"></i>Profile</a>
        </nav>
        <p class="q-nav-label member-nav-label">TOPICS</p>
        <nav class="sidebar-nav member-topic-nav" aria-label="Topics">
            @foreach($dashboardTopics ?? [] as $topic)
            <a href="{{ app_url('topics/'.$topic->slug) }}"><i class="bi bi-{{ ['security'=>'shield-lock','linux'=>'ubuntu','crypto'=>'currency-bitcoin','ctf'=>'flag','networking'=>'diagram-3','reverse-engineering'=>'cpu','privacy'=>'incognito','method'=>'tools','carding'=>'credit-card','cardex'=>'credit-card-2-front','ops'=>'gear','opsec'=>'shield-check','dark-web'=>'eye-slash','banks'=>'bank','payments'=>'cash-coin'][$topic->slug] ?? 'grid' }}" aria-hidden="true"></i>{{ $topic->name }}</a>
            @endforeach
        </nav>
        <a class="member-sidebar-note" href="{{ app_url('topics') }}"><span><em data-typing data-typing-delay="150" data-typing-phrases='["Knowledge builds a safer world.","Explore ideas. Sharpen your thinking.","Ask better questions. Find clearer answers.","Knowledge grows through discussion.","Learn from the community. Share what you know.","Curiosity starts here. Keep exploring."]'>Knowledge builds a safer world.</em></span><span class="member-sidebar-note-action">Explore Topics <i class="bi bi-arrow-right" aria-hidden="true"></i></span></a>
        <div class="q-sidebar-account"><a class="q-account-row" href="{{ $profileUrl }}"><img src="{{ $avatar }}" class="profile-card-avatar" alt="" width="40" height="40"><span><strong><x-user-identity :username="$member->username" :user-id="$member->id" :label="$member->username" :show-country="false" /></strong></span></a><form class="sidebar-logout" method="post" action="{{ app_url('logout') }}">@csrf<button type="submit" class="q-button q-button-quiet"><i class="bi bi-box-arrow-right" aria-hidden="true"></i> Log out</button></form></div>
    </aside>
    <button class="sidebar-backdrop" type="button" aria-label="Close navigation" data-sidebar-close hidden></button>
    <main class="dashboard-main" id="main-content" tabindex="-1">
        <div class="dashboard-content">@include('layouts._messages')@yield('content')</div>
    </main>
</div>
@if(request()->routeIs('dashboard') && $emailVerificationPending)
    @include('components.email-verification-modal', ['member' => $member])
@endif
@if(!request()->routeIs('messages', 'messages.start', 'messages.show', 'notifications') && !$emailVerificationPending && !empty($globalActivityPopup))
    @include('components.community-activity-popup', ['events' => $globalActivityPopup['events'], 'options' => $globalActivityPopup['options']])
@endif
<script src="{{ app_url('media.js') }}" defer></script><script src="{{ app_url('telegram-posts.js') }}" defer></script><script src="{{ app_url('assets/js/app.js?v='.filemtime(public_path('assets/js/app.js'))) }}" defer></script><script src="{{ app_url('assets/js/dark-quora.js?v='.filemtime(public_path('assets/js/dark-quora.js'))) }}" defer></script><script src="{{ app_url('assets/js/instant-navigation.js?v='.filemtime(public_path('assets/js/instant-navigation.js'))) }}" defer></script>@stack('scripts')
@if($adRotationPlacements = app(\App\Services\MarketplaceAdService::class)->usedPlacements())<span hidden data-ad-rotations-url="{{ app_url('api/ad-rotations.json?placements='.implode(',', $adRotationPlacements)) }}"></span>@endif
</body>
</html>
