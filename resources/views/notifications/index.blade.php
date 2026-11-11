@extends('layouts.app')
@section('title', 'Notifications')
@push('styles')
<link rel="stylesheet" href="{{ app_url('assets/css/notifications.css?v='.filemtime(public_path('assets/css/notifications.css')).'-'.filesize(public_path('assets/css/notifications.css'))) }}">
@endpush
@section('content')
<section class="notifications-page" aria-labelledby="notifications-title">
    <header class="notifications-intro">
        <i class="bi bi-bell" aria-hidden="true"></i>
        <div>
            <h1 id="notifications-title">Notifications</h1>
            <p>Replies, answers and likes on the threads you take part in.</p>
        </div>
    </header>

    <div class="q-notification-toolbar" aria-label="Notification history summary">
        <span class="q-notification-total">{{ $notifications->total() }} {{ $notifications->total() === 1 ? 'update' : 'updates' }}</span>
        @if($notifications->currentPage() > 1)
            <a class="q-text-link" href="{{ app_url('notifications') }}">View latest <i class="bi bi-arrow-up-right" aria-hidden="true"></i></a>
        @endif
    </div>

    <p class="q-status q-status-error" id="notifications-status" role="status" hidden></p>
    <div class="notifications-empty" id="notifications-empty" @if($items->isNotEmpty()) hidden @endif>
        <i class="bi bi-bell" aria-hidden="true"></i>
        <h2>No notifications yet.</h2>
        <p>Your updates will appear here.</p>
    </div>

    <div class="notification-list" id="notifications-list" data-notifications-list data-page="{{ $notifications->currentPage() }}" data-poll-url="{{ app_url('notifications_poll?page='.$notifications->currentPage()) }}" @if($items->isEmpty()) hidden @endif>
        @foreach($items as $item)
            <article class="notification-item" data-notification-id="{{ $item->id }}" data-read="{{ $item->is_read ? 'true' : 'false' }}">
                <div class="notification-symbol" aria-hidden="true"><i class="bi {{ $item->display_icon }}"></i></div>
                <div class="notification-content">
                    <h2>{{ $item->display_actor }}</h2>
                    <p class="notification-action">{{ $item->display_action }}</p>
                    <p class="notification-description">{{ $item->body }}</p>
                </div>
                <footer class="notification-footer">
                    @if($item->created_at_label !== '')
                        <time datetime="{{ $item->created_at_iso }}">{{ $item->created_at_label }}</time>
                    @endif
                    @if($item->link)
                        <a href="{{ $item->link }}">View update <span aria-hidden="true">→</span></a>
                    @endif
                </footer>
            </article>
        @endforeach
    </div>

    <x-pagination :paginator="$notifications" label="Notification history" />
</section>
@endsection
