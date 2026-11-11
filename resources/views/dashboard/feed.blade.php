@extends('layouts.app')
@section('title', 'Your community feed')
@section('page-heading', 'Your community feed')
@section('content')
@php
    $member = auth()->user();
    $memberAvatar = $member->profile_image ? app_media_url($member->profile_image) : null;
    $tabLabels = ['for-you' => 'For you', 'following' => 'Following', 'latest' => 'Latest', 'trending' => 'Trending'];
@endphp
<div class="member-dashboard-shell">
  <main class="member-dashboard-main">
    <section class="member-welcome-hero">
      <div class="member-welcome-art" aria-hidden="true"><picture><source type="image/webp" srcset="{{ app_url('assets/img/dark-quora-hero-1024.webp') }} 1x, {{ app_url('assets/img/dark-quora-hero-2048.webp') }} 2x"><img src="{{ app_url('assets/img/dark-quora-hero.png') }}" alt="" width="1983" height="793" fetchpriority="high" loading="eager" decoding="async"></picture><canvas class="q-hero-matrix" data-hero-matrix></canvas></div>
      <div class="member-welcome-copy">
        <p class="member-welcome-kicker">A STRONGER COMMUNITY STARTS WITH CURIOSITY</p>
        <h1>Welcome back, <span><x-user-identity :username="$member->username" :user-id="$member->id" :label="$member->username" :show-country="false" /></span></h1>
        <h2>Your threads, your topics, your knowledge zone.</h2>
        <p>Ask questions. Share knowledge. Learn together.</p>
      </div>
    </section>

    <section class="member-stat-grid" aria-label="Your Dark Quora activity">
      @foreach([['questions','Questions','question-circle'],['answers','Answers','chat-square-text'],['followers','Followers','people'],['following','Following','person-check']] as [$key,$label,$icon])
      <article class="member-stat-card"><span class="member-stat-icon"><i class="bi bi-{{ $icon }}" aria-hidden="true"></i></span><strong>{{ number_format($stats[$key]) }}</strong><span>{{ $label }}</span></article>
      @endforeach
    </section>

    <section class="member-composer-card" aria-label="Create a post">
      @if($memberAvatar)<img class="member-composer-avatar" src="{{ $memberAvatar }}" alt="">@else<span class="member-composer-avatar member-avatar-initial" aria-hidden="true">{{ user_avatar_initials($member->username) }}</span>@endif
      <div class="member-composer-content">
        <a class="member-composer-prompt" href="{{ app_url('ask') }}" data-typing data-typing-mode="text" data-typing-delay="1350" data-typing-phrases='["What do you want to ask or share?"]'>What do you want to ask or share?</a>
        <div class="member-composer-actions" aria-label="Create content">
          <a href="{{ app_url('ask') }}"><i class="bi bi-question-circle" aria-hidden="true"></i>Ask a question</a>
          <a href="{{ app_url('dashboard?section=ideas') }}"><i class="bi bi-lightbulb" aria-hidden="true"></i>Share an insight</a>
          <a href="{{ app_url('ask') }}"><i class="bi bi-link-45deg" aria-hidden="true"></i>Link / resource</a>
        </div>
      </div>
      <a class="member-composer-post q-button" href="{{ app_url('ask') }}"><i class="bi bi-send" aria-hidden="true"></i><span>Post</span></a>
    </section>

    <nav class="member-feed-tabs" aria-label="Question feeds">
      @foreach($tabLabels as $key => $label)
      <a href="{{ request()->fullUrlWithQuery(['tab' => $key, 'page' => null, 'feed_seed' => null]) }}" @if($dashboardTab === $key) aria-current="page" @endif>{{ $label }}</a>
      @endforeach
    </nav>
    @if($feedNotice)<p class="member-feed-notice" role="status">{{ $feedNotice }}</p>@endif
    <section class="member-question-grid" aria-label="Latest questions in the archive">
      @forelse($questions as $question)
        @include('quesvi._card', ['dashboardCard' => true])
        @php($memberFeedAdInsertion = $memberFeedAdInsertions[$loop->iteration] ?? [])
        @if($memberFeedAdInsertion)<x-marketplace-ad placement="member_feed" :device="count($memberFeedAdInsertion) > 1 ? 'both' : array_key_first($memberFeedAdInsertion)" :rotation="$memberFeedAdOffset + $loop->iteration" />@endif
      @empty
        <div class="member-empty-feed"><i class="bi bi-chat-square-text" aria-hidden="true"></i><h2>{{ $dashboardTab === 'following' ? 'Nothing from your follows yet' : 'No threads here yet' }}</h2><p>{{ $dashboardTab === 'following' ? 'Follow a question or a member and their threads land here.' : 'Ask what you are stuck on, or pick a topic and start reading.' }}</p><a class="q-button" href="{{ app_url($dashboardTab === 'following' ? 'topics' : 'ask') }}">{{ $dashboardTab === 'following' ? 'Browse topics' : 'Ask a question' }}</a></div>
      @endforelse
    </section>
    <div class="member-feed-pagination">{{ $questions->links() }}</div>
  </main>

  <aside class="member-dashboard-aside" aria-label="Your profile and community">
    <section class="member-side-card member-profile-card">
      <div class="member-profile-top">
        <a class="member-profile-avatar-link" href="{{ user_url($member->username ?? null, (int) $member->id) }}" aria-label="View your profile">@if($memberAvatar)<img src="{{ $memberAvatar }}" alt="">@else<span class="member-profile-initial" aria-hidden="true">{{ user_avatar_initials($member->username) }}</span>@endif</a>
        <div><strong><a href="{{ user_url($member->username ?? null, (int) $member->id) }}"><x-user-identity :username="$member->username" :user-id="$member->id" :label="$member->username" :show-country="false" /></a></strong><small>Member since {{ $member->created_at ? \Illuminate\Support\Carbon::parse($member->created_at)->format('M Y') : 'Dark Quora' }}</small></div>
        <a href="{{ user_url($member->username ?? null, (int) $member->id) }}#profile-settings" aria-label="Edit profile"><i class="bi bi-pencil" aria-hidden="true"></i><span>Edit</span></a>
      </div>
      @if($profile?->bio)<p class="member-profile-bio">{{ $profile->bio }}</p>@else<p class="member-profile-bio">Add a short bio to introduce yourself to the community.</p>@endif
      @if($profile?->location || $profile?->country_code)<p class="member-profile-location"><i class="bi bi-geo-alt" aria-hidden="true"></i>{{ $profile?->location }}@if($profile?->location && $profile?->country_code) · @endif{{ $profile?->country_code ? \App\Support\CountryCatalog::name($profile->country_code) : '' }}</p>@endif
      <div class="member-profile-stats"><span><strong>{{ number_format($stats['questions']) }}</strong>Questions</span><span><strong>{{ number_format($stats['answers']) }}</strong>Answers</span><span><strong>{{ number_format($stats['followers']) }}</strong>Followers</span></div>
    </section>

    <x-marketplace-ad placement="member_feed" device="desktop" :rotation="$memberFeedAdOffset + 12" />
    <section class="member-side-card member-trending-card">
      <header><h2>Trending topics</h2><a href="{{ app_url('topics') }}">View all <i class="bi bi-arrow-right" aria-hidden="true"></i></a></header>
      @forelse($trendingTopics as $index => $topic)
      <a class="member-trending-row" href="{{ app_url('topics/'.$topic->slug) }}"><span class="member-trend-rank">{{ $index + 1 }}</span><span><strong>{{ $topic->name }}</strong><small>{{ number_format($topic->question_count) }} {{ \Illuminate\Support\Str::plural('question', $topic->question_count) }}</small></span><i class="bi bi-arrow-up-right" aria-hidden="true"></i></a>
      @empty<p class="member-side-empty">Topics will appear here as questions are published.</p>@endforelse
    </section>

    <x-marketplace-ad placement="member_feed" device="desktop" :rotation="$memberFeedAdOffset + 18" />
    <section class="member-side-card member-messages-card">
      <header><h2>Recent messages</h2><a href="{{ app_url('messages') }}">View all <i class="bi bi-arrow-right" aria-hidden="true"></i></a></header>
      @forelse($recentMessages as $message)
      <div class="member-message-row">
        @if($message->other)<a class="member-message-avatar-link" href="{{ user_url($message->other->username ?? null, (int) $message->other->id) }}" aria-label="View {{ $message->other->username }}'s profile">@if($message->other->profile_image)<img src="{{ app_media_url($message->other->profile_image) }}" alt="">@else<span class="member-message-initial" aria-hidden="true">{{ user_avatar_initials($message->other->username) }}</span>@endif</a>@else<span class="member-message-initial" aria-hidden="true">{{ user_avatar_initials('Dark Quora Support') }}</span>@endif
        <span><strong>@if($message->other)<a href="{{ user_url($message->other->username ?? null, (int) $message->other->id) }}"><x-user-identity :username="$message->other->username" :user-id="$message->other->id" :label="$message->other->username" /></a>@else Dark Quora Support @endif</strong><a class="member-message-preview" href="{{ app_url('messages/'.$message->conversation_id) }}"><small>{{ \Illuminate\Support\Str::limit(strip_tags($message->latest_body ?? 'No messages yet.'), 68) }}</small></a></span>
        @if($message->unread > 0)<i class="member-message-unread" aria-label="Unread message"></i>@endif
      </div>
      @empty<a class="member-no-messages" href="{{ app_url('messages') }}">No messages yet. Start a conversation.</a>@endforelse
    </section>
    <x-marketplace-ad placement="member_feed" device="desktop" :rotation="$memberFeedAdOffset + 24" />
  </aside>
</div>
@endsection
