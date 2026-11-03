@extends('layouts.public')
@section('title','Messages')
@push('styles')
<link rel="stylesheet" href="{{ app_url('assets/css/messages.css?v='.filemtime(public_path('assets/css/messages.css'))) }}">
@endpush
@section('content')
<div class="dq-messages-page dq-inbox-page" data-dq-inbox>
    <section class="dq-inbox-panel" aria-labelledby="dq-inbox-title">
        <header class="dq-inbox-heading">
            <div><p class="dq-messages-eyebrow">PRIVATE MESSAGES</p><h1 id="dq-inbox-title">Inbox</h1><p>Your conversations</p></div>
            <a class="dq-compose-link" href="{{ app_url('messages/start') }}"><i class="bi bi-pencil-square" aria-hidden="true"></i><span>New message</span></a>
        </header>

        <label class="dq-conversation-search"><i class="bi bi-search" aria-hidden="true"></i><span class="sr-only">Search conversations</span><input type="search" placeholder="Search conversations..." data-conversation-search autocomplete="off"></label>
        <div class="dq-inbox-filters" role="group" aria-label="Filter conversations">
            <button type="button" class="is-selected" aria-pressed="true" data-message-filter="all">All <i class="bi bi-chevron-down" aria-hidden="true"></i></button>
            <button type="button" aria-pressed="false" data-message-filter="unread"><i class="bi bi-bookmark" aria-hidden="true"></i>Unread <span class="dq-unread-total">{{ $rows->sum('unread') }}</span></button>
        </div>

        <div class="dq-conversation-list" data-conversation-list data-conversation-page="{{ $pageNumber }}">
            @forelse($rows as $row)
                @php
                    $otherName = $row->other->username ?? 'Dark Quora Support';
                    $preview = trim(strip_tags($row->latest ?? ''));
                    $initials = user_avatar_initials($otherName);
                    $updated = $row->updated_at ? \Illuminate\Support\Carbon::parse($row->updated_at) : null;
                    $dateLabel = $updated?->isToday() ? $updated->format('H:i') : ($updated?->isYesterday() ? 'Yesterday' : $updated?->format('M j'));
                @endphp
                <a class="dq-conversation-row{{ $row->unread ? ' has-unread' : '' }}" href="{{ app_url('messages/'.$row->conversation_id) }}" data-conversation-row data-unread="{{ $row->unread ? '1' : '0' }}" data-search="{{ mb_strtolower($otherName.' '.$preview) }}">
                    <span class="dq-conversation-avatar" aria-hidden="true">{{ $initials }}</span>
                    <span class="dq-conversation-copy">
                        <span class="dq-conversation-name">@if($row->other)<x-user-identity :username="$otherName" :user-id="$row->other->id" :show-country="true" :country-code="$row->other->country_code" />@else<strong>Dark Quora Support</strong>@endif</span>
                        <span class="dq-conversation-preview">{{ $preview !== '' ? \Illuminate\Support\Str::limit($preview, 110) : 'No messages yet.' }}</span>
                    </span>
                    <span class="dq-conversation-meta"><time datetime="{{ $updated?->toIso8601String() }}">{{ $dateLabel }}</time>@if($row->unread)<span class="dq-unread-badge">{{ $row->unread > 99 ? '99+' : $row->unread }}</span>@endif</span>
                </a>
            @empty
                <div class="dq-inbox-empty-list"><i class="bi bi-chat-square-text" aria-hidden="true"></i><strong>No conversations yet</strong><span>Start a conversation with another member.</span><a href="{{ app_url('messages/start') }}">Write a message</a></div>
            @endforelse
            <p class="dq-search-empty" data-search-empty hidden>No conversations match your search.</p>
        </div>
        <div class="dq-inbox-pagination">@if($hasMoreConversations)<button type="button" class="dq-load-more" data-load-more-conversations data-load-more-url="{{ app_url('messages') }}" data-next-page="{{ $pageNumber + 1 }}">Load more</button>@endif</div>
    </section>

    <section class="dq-chat-preview" aria-label="Conversation preview">
        <div class="dq-chat-preview-inner"><span class="dq-chat-preview-icon"><i class="bi bi-chat-square-dots" aria-hidden="true"></i></span><h2>Your messages</h2><p>Choose a conversation to read and reply. Moderators can review private threads for safety and support.</p></div>
    </section>
</div>
<script src="{{ app_url('assets/js/messages.js?v='.filemtime(public_path('assets/js/messages.js'))) }}" defer></script>
@endsection
