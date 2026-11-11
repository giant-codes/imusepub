@php
    $headerUnreadMessages = isset($unreadMessages)
        ? (int) $unreadMessages
        : ($member ? app(\App\Services\UnreadMessageCount::class)->forUser((int) $member->id) : 0);
@endphp
<header class="dashboard-topbar member-dashboard-topbar">
    <a class="member-topbar-brand q-brand-link" href="{{ app_url('dashboard') }}" aria-label="Dark Quora home">@include('layouts._brand')</a>
    <form class="member-topbar-search" method="get" action="{{ app_url('search') }}" role="search">
        <input name="q" type="search" maxlength="100" placeholder="Search questions, topics, or users..." aria-label="Search questions, topics, or users">
        <i class="bi bi-search" aria-hidden="true"></i>
    </form>
    <div class="member-topbar-actions">
        <a class="member-topbar-messages" href="{{ app_url('messages') }}" aria-label="Messages{{ $headerUnreadMessages > 0 ? ', '.$headerUnreadMessages.' unread' : '' }}" data-unread-messages-link data-full-unread-count="{{ $headerUnreadMessages }}">
            <img class="messages-icon-image" src="{{ app_url('assets/img/messages-icon.webp') }}" alt="" aria-hidden="true" width="57" height="38" decoding="async">
            <span class="header-message-badge" data-unread-messages-badge @if($headerUnreadMessages < 1) hidden @endif @if($headerUnreadMessages > 0) aria-label="{{ $headerUnreadMessages }} unread messages" @endif>{{ $headerUnreadMessages > 99 ? '99+' : ($headerUnreadMessages > 0 ? $headerUnreadMessages : '') }}</span>
        </a>
        <button class="member-topbar-menu-toggle" type="button" aria-label="Open navigation" aria-controls="dashboard-sidebar" aria-expanded="false" data-sidebar-toggle><i class="bi bi-list" aria-hidden="true"></i></button>
    </div>
</header>
