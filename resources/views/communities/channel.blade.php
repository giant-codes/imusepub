@extends('layouts.app')
@section('title', $channel->title)
@section('page-heading', $channel->title)
@section('content')
<div class="auth-card channel-card"><section class="auth-panel channel-header"><h1>{{ $channel->title }}</h1><p>{{ $channel->description ?: 'No description yet.' }}</p><p id="subscriber-count">{{ format_compact_count($subscriberCount) }} Dark Quora followers</p><p class="auth-subtitle">Telegram subscriber estimate: {{ $channel->subscriber_count === null ? 'unavailable' : format_compact_count((int) $channel->subscriber_count) }}. Audiences may overlap; this is not a combined unique count.</p>
<div class="channel-actions"><form method="post" action="{{ app_url($following ? 'communities/unfollow' : 'communities/follow') }}">@csrf<input type="hidden" name="channel_id" value="{{ $channel->id }}"><button class="auth-btn {{ $following ? 'auth-btn--ghost' : '' }}">{{ $following ? 'Unsubscribe' : 'Subscribe' }}</button></form>@if ($channel->telegram_username)<a class="auth-btn auth-btn--ghost" href="https://t.me/{{ $channel->telegram_username }}" target="_blank" rel="noopener">Open in Telegram</a>@endif</div></section>
<section class="auth-panel channel-posts" data-telegram-live-channel="{{ $channel->id }}" data-telegram-after="{{ (int) $posts->max('id') }}" data-telegram-cursor="{{ $changeCursor }}" data-telegram-poll="{{ app_url('communities/posts_poll') }}">
<div class="telegram-history-actions"><form method="post" action="{{ app_url('communities/history') }}">@csrf<input type="hidden" name="channel_id" value="{{ $channel->id }}"><input type="hidden" name="before" value="0"><button class="auth-btn auth-btn--ghost">Refresh public history</button></form>
@if ($olderStored)<a class="auth-btn auth-btn--ghost" href="{{ app_url('dashboard?section=channel&channel=' . rawurlencode($channel->telegram_username ?? '') . '&channel_id=' . $channel->id . '&before=' . $oldestShown) }}">Load older stored posts</a>
@elseif ($bounds['has_more'] && $bounds['oldest'] > 0)<form method="post" action="{{ app_url('communities/history') }}">@csrf<input type="hidden" name="channel_id" value="{{ $channel->id }}"><input type="hidden" name="before" value="{{ $bounds['oldest'] }}"><button class="auth-btn auth-btn--ghost">Load older posts</button></form>@endif</div>
<div role="status" aria-live="polite" data-telegram-live-status><span data-telegram-live-message></span> <button type="button" class="auth-btn auth-btn--ghost" data-telegram-live-retry hidden>Retry updates</button></div>
@if ($posts->isEmpty())<p class="auth-subtitle" data-telegram-empty>No public posts are stored yet. Refresh public history or open this channel in Telegram.</p>@endif
<div class="feed-list" data-telegram-live-posts>@foreach ($posts as $post)@include('communities.post', ['post' => $post, 'channel' => $channel])@endforeach</div>
</section></div>
@endsection
