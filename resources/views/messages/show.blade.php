@extends('layouts.public')
@section('title','Conversation')
@push('styles')
<link rel="stylesheet" href="{{ app_url('assets/css/messages.css?v='.filemtime(public_path('assets/css/messages.css'))) }}">
@endpush
@section('content')
@php $lastDate = null; $otherInitials = user_avatar_initials($other->username ?? 'Dark Quora Support'); @endphp
<div class="dq-messages-page dq-chat-workspace" data-chat-workspace data-inbox-url="{{ app_url('messages') }}">
  <aside class="dq-chat-sidebar" aria-label="Your conversations">
    <section class="dq-inbox-panel" data-chat-inbox>
      <header class="dq-inbox-heading"><div><p class="dq-messages-eyebrow">PRIVATE MESSAGES</p><h1>Inbox</h1><p>Your conversations</p></div><a class="dq-compose-link" href="{{ app_url('messages/start') }}"><i class="bi bi-pencil-square" aria-hidden="true"></i><span>New message</span></a></header>
      <label class="dq-conversation-search"><i class="bi bi-search" aria-hidden="true"></i><span class="sr-only">Search conversations</span><input type="search" placeholder="Search conversations..." data-conversation-search autocomplete="off"></label>
      <div class="dq-inbox-filters" role="group" aria-label="Filter conversations"><button type="button" class="is-selected" aria-pressed="true" data-message-filter="all">All <i class="bi bi-chevron-down" aria-hidden="true"></i></button><button type="button" aria-pressed="false" data-message-filter="unread"><i class="bi bi-bookmark" aria-hidden="true"></i>Unread</button></div>
      <div class="dq-conversation-list" data-conversation-list data-conversation-page="1"></div>
      <div class="dq-inbox-pagination"><button type="button" class="dq-load-more" data-load-more-conversations data-load-more-url="{{ app_url('messages') }}" data-next-page="2" hidden>Load more</button></div>
    </section>
  </aside>
<div class="dq-open-chat" data-open-chat>
    <header class="dq-chat-header">
        <a class="dq-chat-back" href="{{ app_url('messages') }}" aria-label="Back to inbox"><i class="bi bi-arrow-left" aria-hidden="true"></i></a>
        <span class="dq-chat-avatar" aria-hidden="true">{{ $otherInitials }}</span>
        <div class="dq-chat-recipient"><h1><a href="{{ user_url($other->username ?? null, (int) $other->id) }}"><x-user-identity :username="$other->username" :user-id="$other->id" :country-code="$other->country_code" /></a></h1><p><span class="dq-status-dot"></span>Last seen {{ $lastSeen }}</p></div>
    </header>

    <section class="dq-chat-thread" aria-label="Messages in this conversation" data-chat-thread>
        @foreach($page as $message)
            @php
                $messageDate = \Illuminate\Support\Carbon::parse($message->created_at);
                $dateKey = $messageDate->toDateString();
                // Admin replies are delivered as the member who was messaged, so
                // they render exactly like a normal incoming message from them.
                $isOwn = (int) $message->sender_user_id === (int) auth()->id();
            @endphp
            @if($dateKey !== $lastDate)
                <div class="dq-date-divider"><span>{{ $messageDate->isToday() ? 'Today' : ($messageDate->isYesterday() ? 'Yesterday' : $messageDate->format('M j, Y')) }}</span></div>
                @php $lastDate = $dateKey; @endphp
            @endif
            <article class="dq-message-row{{ $isOwn ? ' is-outgoing' : '' }}">
                @unless($isOwn)<span class="dq-message-avatar" aria-hidden="true">{{ $otherInitials }}</span>@endunless
                <div class="dq-message-content">
                    <div class="dq-message-bubble">{!! app(\App\Services\MediaService::class)->sanitizeHtml($message->body) !!}</div>
                    <div class="dq-message-meta"><time datetime="{{ $messageDate->toIso8601String() }}">{{ $messageDate->format('H:i') }}</time>@if($isOwn)<i class="bi bi-check2-all" aria-label="Sent"></i>@endif</div>
                </div>
                @if($isOwn)<span class="dq-message-avatar dq-own-avatar" aria-hidden="true">{{ user_avatar_initials(auth()->user()->username ?? 'You') }}</span>@endif
            </article>
        @endforeach
        {{ $page->links() }}
    </section>

    @if(!$blocked)
        <form class="dq-message-composer" method="post" action="{{ app_url('messages/'.$conversation) }}" data-message-composer>@csrf
            <label class="sr-only" for="dq-message-body">Type a message</label><textarea id="dq-message-body" name="body" required maxlength="3000" rows="1" placeholder="Type a message..." data-message-input></textarea>
            <button type="submit" class="dq-send-message"><i class="bi bi-send-fill" aria-hidden="true"></i><span>Send</span></button>
        </form>
    @else
        <p class="dq-blocked-notice">This conversation is blocked. New messages cannot be sent.</p>
    @endif
</div>
</div>
<script src="{{ app_url('assets/js/messages.js?v='.filemtime(public_path('assets/js/messages.js'))) }}" defer></script>
@endsection
