@extends('admin.layout')
@section('title','Messages')
@push('head')
<link rel="stylesheet" href="{{ app_url('assets/vendor/bootstrap-icons/bootstrap-icons.css') }}">
<link rel="stylesheet" href="{{ app_url('assets/css/messages.css?v='.filemtime(public_path('assets/css/messages.css'))) }}">
<link rel="stylesheet" href="{{ app_url('assets/css/admin-messages.css?v='.filemtime(public_path('assets/css/admin-messages.css'))) }}">
@endpush
@section('content')
<div class="dq-messages-page dq-inbox-page dq-admin-inbox" data-admin-inbox>
    <section class="dq-inbox-panel" aria-labelledby="dq-admin-inbox-title">
        <header class="dq-inbox-heading"><div><h1 id="dq-admin-inbox-title">Messages</h1></div></header>
        <div class="dq-conversation-list" data-admin-conversation-list data-conversation-page="{{ $pageNumber }}">
            @forelse($rows as $row)
                @php
                    $senderName = $row->sender_name ?: 'Member';
                    $preview = trim(strip_tags($row->last_message ?? ''));
                    $initials = user_avatar_initials($senderName);
                    $updated = $row->updated_at ? \Illuminate\Support\Carbon::parse($row->updated_at) : null;
                    $dateLabel = $updated?->isToday() ? $updated->format('H:i') : ($updated?->isYesterday() ? 'Yesterday' : $updated?->format('M j'));
                @endphp
                <a class="dq-conversation-row" href="{{ app_url('admin/messages/'.$row->id) }}" data-admin-conversation-row>
                    <span class="dq-conversation-avatar" aria-hidden="true">{{ $initials }}</span>
                    <span class="dq-conversation-copy"><span class="dq-conversation-name"><strong>{{ $senderName }}</strong></span><span class="dq-conversation-preview">{{ $preview !== '' ? \Illuminate\Support\Str::limit($preview, 110) : 'No messages yet.' }}</span></span>
                    <span class="dq-conversation-meta"><time datetime="{{ $updated?->toIso8601String() }}">{{ $dateLabel }}</time><small>{{ $row->participant_count }} members</small></span>
                </a>
            @empty
                <div class="dq-inbox-empty-list"><i class="bi bi-chat-square-text" aria-hidden="true"></i><strong>No conversations yet</strong><span>Member messages will appear here.</span></div>
            @endforelse
        </div>
        <div class="dq-inbox-pagination">@if($hasMoreConversations)<button type="button" class="dq-load-more" data-load-more-conversations data-load-more-url="{{ app_url('admin/messages') }}" data-next-page="{{ $pageNumber + 1 }}">Load more</button>@endif</div>
    </section>
    <section class="dq-chat-preview" aria-label="Conversation preview"><div class="dq-chat-preview-inner"><span class="dq-chat-preview-icon"><i class="bi bi-chat-square-dots" aria-hidden="true"></i></span><p>Select a conversation to review its history.</p></div></section>
</div>

<section class="q-admin-panel dq-admin-report-panel" id="admin-message-reports"><header class="dq-admin-report-heading"><div><p class="dq-messages-eyebrow">MODERATION QUEUE</p><h2>Open message reports</h2></div><span>{{ $reports->total() }} open</span></header>
    <div class="dq-admin-report-list">
        @forelse($reports as $report)
            <article class="dq-admin-report-row"><div class="dq-admin-report-copy"><strong>{{ $report->reporter ?: 'Former user' }} <span>reported a message</span></strong><small>{{ ucfirst($report->reason) }}@if($report->note) · {{ $report->note }}@endif</small><p>{{ \Illuminate\Support\Str::limit(strip_tags($report->body), 220) }}</p></div><form method="post" action="{{ app_url('admin/message-reports/'.$report->id.'/resolve') }}">@csrf<label class="sr-only" for="dq-admin-resolve-{{ $report->id }}">Resolution reason</label><input id="dq-admin-resolve-{{ $report->id }}" name="reason" required minlength="3" maxlength="500" placeholder="Resolution reason"><button class="q-admin-button" type="submit">Resolve</button></form></article>
        @empty
            <p class="dq-admin-no-reports">No open message reports.</p>
        @endforelse
    </div>
    <div class="dq-inbox-pagination">{{ $reports->links() }}</div>
</section>
<script src="{{ app_url('assets/js/admin-messages.js?v='.filemtime(public_path('assets/js/admin-messages.js'))) }}" defer></script>
@endsection
