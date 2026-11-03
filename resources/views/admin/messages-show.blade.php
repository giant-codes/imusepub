@extends('admin.layout')
@section('title','Review conversation')
@push('head')
<link rel="stylesheet" href="{{ app_url('assets/vendor/bootstrap-icons/bootstrap-icons.css') }}">
<link rel="stylesheet" href="{{ app_url('assets/css/messages.css?v='.filemtime(public_path('assets/css/messages.css'))) }}">
<link rel="stylesheet" href="{{ app_url('assets/css/admin-messages.css?v='.filemtime(public_path('assets/css/admin-messages.css'))) }}">
@endpush
@section('content')
@php $lastDate = null; $senderInitials = user_avatar_initials($senderName); @endphp
<div class="dq-messages-page dq-chat-workspace dq-admin-chat-workspace" data-admin-chat-workspace data-inbox-url="{{ app_url('admin/messages') }}">
    <aside class="dq-chat-sidebar" aria-label="Conversations">
        <section class="dq-inbox-panel" data-admin-sidebar>
            <header class="dq-inbox-heading"><div><h1>Messages</h1></div><a class="dq-compose-link" href="{{ app_url('admin/messages') }}"><i class="bi bi-inbox" aria-hidden="true"></i><span>Inbox</span></a></header>
            <div class="dq-conversation-list" data-admin-conversation-list data-conversation-page="1"></div><div class="dq-inbox-pagination"><button type="button" class="dq-load-more" data-load-more-conversations data-load-more-url="{{ app_url('admin/messages') }}" data-next-page="2" hidden>Load more</button></div>
        </section>
    </aside>

    <section class="dq-open-chat dq-admin-chat-view" data-admin-chat-view>
        <header class="dq-chat-header"><a class="dq-chat-back" href="{{ app_url('admin/messages') }}" aria-label="Back to admin inbox"><i class="bi bi-arrow-left" aria-hidden="true"></i></a><span class="dq-chat-avatar" aria-hidden="true">{{ $senderInitials }}</span><div class="dq-chat-recipient"><h1>{{ $senderName }}</h1><p><span class="dq-status-dot is-admin-status"></span>Last seen {{ $senderLastSeen }}</p></div><a class="dq-admin-thread-inbox" href="{{ app_url('admin/messages') }}"><i class="bi bi-inbox" aria-hidden="true"></i><span>Inbox</span></a></header>

        <section class="dq-chat-thread" aria-label="Conversation messages" data-admin-thread>
            @foreach($messages as $message)
                @php
                    $messageDate = \Illuminate\Support\Carbon::parse($message->created_at);
                    $dateKey = $messageDate->toDateString();
                    $isSupport = $message->sender_type === 'admin';
                    // Loop-local: must not clobber the conversation-level $senderName
                    // used by the header and the reply composer below the loop.
                    $authorName = $isSupport ? $actingName : (($message->sender_user_id && $message->username) ? $message->username : 'Former user');
                @endphp
                @if($dateKey !== $lastDate)
                    <div class="dq-date-divider"><span>{{ $messageDate->isToday() ? 'Today' : ($messageDate->isYesterday() ? 'Yesterday' : $messageDate->format('M j, Y')) }}</span></div>
                    @php $lastDate = $dateKey; @endphp
                @endif
                <article class="dq-message-row{{ $isSupport ? ' is-outgoing is-support' : '' }}">
                    @unless($isSupport)<span class="dq-message-avatar" aria-hidden="true">{{ user_avatar_initials($authorName) }}</span>@endunless
                    <div class="dq-message-content">
                        <div class="dq-message-bubble">{!! app(\App\Services\MediaService::class)->sanitizeHtml($message->body) !!}</div>
                        <div class="dq-message-meta"><time datetime="{{ $messageDate->toIso8601String() }}">{{ $messageDate->format('H:i') }}</time>@if($isSupport)<i class="bi bi-check2-all" aria-label="Sent by support"></i>@endif</div>
                    </div>
                </article>
            @endforeach
            {{ $messages->links() }}
        </section>

        <form class="dq-message-composer dq-admin-reply-composer" method="post" action="{{ app_url('admin/messages/'.$conversation.'/reply') }}" data-admin-reply-composer>@csrf
            <div class="dq-admin-reply-label"><strong>Reply as {{ $actingName }}</strong><span>Delivered to {{ $senderName }}.</span></div>
            <textarea id="dq-admin-reply-body" name="body" required maxlength="3000" rows="1" placeholder="Type a message..." data-admin-reply-input></textarea>
            <button type="submit" class="dq-send-message"><i class="bi bi-send-fill" aria-hidden="true"></i><span>Send</span></button>
        </form>
    </section>
</div>
<script src="{{ app_url('assets/js/admin-messages.js?v='.filemtime(public_path('assets/js/admin-messages.js'))) }}" defer></script>
@endsection
