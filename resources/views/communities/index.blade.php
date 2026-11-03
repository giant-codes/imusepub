@extends('layouts.app')
@section('title', 'Communities')
@section('page-heading', 'Communities')
@section('content')
<div class="communities-stack">
  <section class="dashboard-card"><h1>Communities</h1><p>Connect channels and follow the communities you care about.</p><div class="auth-actions"><a class="auth-btn" href="{{ app_url('communities/connect_telegram') }}">Connect Telegram Channel</a><a class="auth-btn auth-btn--ghost" href="{{ app_url('communities/create') }}">Create Community</a></div></section>
  @foreach (['owned' => 'Telegram Channels (Owned)', 'followed' => 'Telegram Channels (Following)'] as $kind => $heading)
  <section class="dashboard-card"><h2>{{ $heading }}</h2><div class="community-list">
    @forelse ($$kind as $channel)
    <a class="community-item community-link" href="{{ app_url('dashboard?section=channel&channel=' . rawurlencode($channel->telegram_username ?? '') . '&channel_id=' . $channel->id) }}"><div class="channel-meta"><strong>{{ $channel->title }}</strong><span>{{ $channel->telegram_username ? '@' . $channel->telegram_username : 'Private channel' }} · {{ format_compact_count((int) ($counts[$channel->id] ?? 0)) }} Dark Quora followers</span><span>Telegram subscriber estimate: {{ $channel->subscriber_count === null ? 'unavailable' : format_compact_count((int) $channel->subscriber_count) }}. These audiences may overlap.</span></div></a>
    @empty <p class="auth-subtitle">{{ $kind === 'owned' ? 'No Telegram channels connected yet.' : 'You are not following any Telegram channels yet.' }}</p> @endforelse
  </div></section>
  @endforeach
  <section class="dashboard-card"><h2>Member Communities</h2><div class="community-list">
  @forelse ($communities as $community)<a class="community-item community-link" href="{{ app_url('communities/view?slug=' . rawurlencode($community->slug)) }}"><div><strong>{{ $community->name }}</strong><p>{{ $community->description }}</p><span>{{ $community->member_count }} members</span></div></a>@empty<p class="auth-subtitle">No member communities yet. Create one to start a discussion.</p>@endforelse
  </div></section>
</div>
@endsection
