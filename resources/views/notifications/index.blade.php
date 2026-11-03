@extends('layouts.app')
@section('title', 'Notifications')
@section('page-heading', 'Your notifications')
@section('content')
<section class="dashboard-card notifications-card">
    <div class="section-heading"><div><p class="eyebrow">WHAT CHANGED</p><h2>Notifications</h2><p class="card-subtitle">Replies, answers and likes on the threads you take part in.</p></div></div>
    <div class="q-notification-toolbar"><p>{{ $notifications->total() }} {{ $notifications->total() === 1 ? 'update' : 'updates' }} · Page {{ $notifications->currentPage() }} of {{ max(1, $notifications->lastPage()) }}</p>@if($notifications->currentPage() > 1)<a class="q-text-link" href="{{ app_url('notifications') }}">View latest <i class="bi bi-arrow-up-right" aria-hidden="true"></i></a>@endif</div>
    <p class="q-status q-status-error" id="notifications-status" role="status" hidden></p>
    <div class="q-empty" id="notifications-empty" @if($items->isNotEmpty()) hidden @endif><i class="bi bi-bell" aria-hidden="true"></i><h3>You're all caught up</h3><p>Your conversation updates will appear here.</p></div>
    <div class="notification-list" id="notifications-list" data-notifications-list data-page="{{ $notifications->currentPage() }}" data-poll-url="{{ app_url('notifications_poll?page='.$notifications->currentPage()) }}" @if($items->isEmpty()) hidden @endif>
        @foreach($items as $item)<article class="notification-item" data-notification-id="{{ $item->id }}"><div class="notification-symbol" aria-hidden="true"><i class="bi bi-chat-left-text"></i></div><div><h3>{{ $item->title }}</h3><p>{{ $item->body }}</p>@if($item->link)<a class="q-text-link" href="{{ $item->link }}">View update <i class="bi bi-arrow-right" aria-hidden="true"></i></a>@endif<time class="post-meta" datetime="{{ \Illuminate\Support\Carbon::parse($item->created_at)->toIso8601String() }}">{{ \Illuminate\Support\Carbon::parse($item->created_at)->format('M j, Y · H:i') }}</time></div></article>@endforeach
    </div>
    <x-pagination :paginator="$notifications" label="Notification history" />
    <p class="q-meta">Only notifications shown on this page are acknowledged. Older updates remain available in your history.</p>
</section>
@endsection