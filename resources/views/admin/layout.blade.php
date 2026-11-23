<!doctype html>
<html lang="en">
<head>
    @include('layouts._google-tag')
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>@yield('title','Admin') · iMusePub Admin</title>
    @include('layouts._fonts')
    <link rel="stylesheet" href="{{ app_url('assets/vendor/bootstrap-icons/bootstrap-icons.css') }}">
    <link rel="stylesheet" href="{{ app_url('assets/css/dark-quora.css?v='.filemtime(public_path('assets/css/dark-quora.css'))) }}">
    <link rel="stylesheet" href="{{ app_url('assets/css/admin.css?v='.filemtime(public_path('assets/css/admin.css'))) }}">
    <link rel="stylesheet" href="{{ app_url('assets/css/header-messages.css?v='.filemtime(public_path('assets/css/header-messages.css')).'-'.filesize(public_path('assets/css/header-messages.css'))) }}">
    @stack('head')
</head>
<body class="q-admin-body">
@include('components.matrix-background')
@php($adminUnreadMessages = app(\App\Services\AdminUnreadMessageCount::class)->count())
<header class="q-admin-top dashboard-topbar member-dashboard-topbar">
    <a href="{{ app_url('admin') }}" class="q-admin-brand member-topbar-brand q-brand-link" aria-label="iMusePub admin home">@include('layouts._brand')<span class="q-admin-brand-badge">ADMIN</span></a>
    <a class="member-topbar-messages" href="{{ app_url('admin/messages') }}" aria-label="Admin messages{{ $adminUnreadMessages > 0 ? ', '.$adminUnreadMessages.' awaiting a reply' : '' }}" data-admin-unread-messages data-unread-url="{{ app_url('admin/messages/unread-count') }}" data-full-unread-count="{{ $adminUnreadMessages }}">
        <img class="messages-icon-image" src="{{ app_url('assets/img/messages-icon.webp') }}" alt="" aria-hidden="true" width="57" height="38" decoding="async">
        <span class="header-message-badge" data-unread-messages-badge @if($adminUnreadMessages < 1) hidden @endif @if($adminUnreadMessages > 0) aria-label="{{ $adminUnreadMessages }} conversations awaiting a reply" @endif>{{ $adminUnreadMessages > 99 ? '99+' : ($adminUnreadMessages > 0 ? $adminUnreadMessages : '') }}</span>
    </a>
</header>
<div class="q-admin-shell">
    <aside class="q-admin-sidebar dashboard-sidebar member-dashboard-sidebar" aria-label="iMusePub admin navigation">
        <p class="q-nav-label member-nav-label">ADMINISTRATION</p>
        <nav class="sidebar-nav member-primary-nav" aria-label="Admin tools">
            <a href="{{ app_url('admin') }}" @if(request()->routeIs('admin.dashboard')) class="active" aria-current="page" @endif><i class="bi bi-speedometer2" aria-hidden="true"></i>Dashboard</a>
            <a href="{{ app_url('admin/users') }}" @if(request()->routeIs('admin.users.*')) class="active" aria-current="page" @endif><i class="bi bi-people" aria-hidden="true"></i>Users</a>
            <a href="{{ app_url('admin/moderation') }}" @if(request()->routeIs('admin.moderation.*')) class="active" aria-current="page" @endif><i class="bi bi-check2-square" aria-hidden="true"></i>Pending review</a>
            <a href="{{ app_url('admin/reports') }}" @if(request()->routeIs('admin.reports.*')) class="active" aria-current="page" @endif><i class="bi bi-flag" aria-hidden="true"></i>Content reports</a>
            <a href="{{ app_url('admin/content') }}" @if(request()->routeIs('admin.content.*')) class="active" aria-current="page" @endif><i class="bi bi-chat-square-text" aria-hidden="true"></i>Discussions</a>
            <a href="{{ app_url('admin/scheduled-discussions') }}" @if(request()->routeIs('admin.scheduled-discussions.*')) class="active" aria-current="page" @endif><i class="bi bi-calendar2-event" aria-hidden="true"></i>Scheduled</a>
            <a href="{{ app_url('admin/topics') }}" @if(request()->routeIs('admin.topics.*')) class="active" aria-current="page" @endif><i class="bi bi-grid" aria-hidden="true"></i>Topics</a>
            @if(request()->attributes->get('quesvi_admin')?->role === 'super_admin')<a href="{{ app_url('admin/advertisements') }}" @if(request()->routeIs('admin.advertisements.*')) class="active" aria-current="page" @endif><i class="bi bi-images" aria-hidden="true"></i>Advertisements</a>@endif
            <a href="{{ app_url('admin/messages') }}" @if(request()->routeIs('admin.messages.*')) class="active" aria-current="page" @endif><i class="bi bi-envelope" aria-hidden="true"></i>Messages</a>
        </nav>
        <p class="q-nav-label member-nav-label">SETTINGS</p>
        <nav class="sidebar-nav member-topic-nav" aria-label="Admin settings">
            <a href="{{ app_url('admin/seo') }}" @if(request()->routeIs('admin.seo.*')) class="active" aria-current="page" @endif><i class="bi bi-search" aria-hidden="true"></i>SEO</a>
            <a href="{{ app_url('admin/settings/email') }}" @if(request()->routeIs('admin.email.*')) class="active" aria-current="page" @endif><i class="bi bi-gear" aria-hidden="true"></i>Email settings</a>
            @if(request()->attributes->get('quesvi_admin')?->role === 'super_admin')<a href="{{ app_url('admin/settings/protection') }}" @if(request()->routeIs('admin.protection.*')) class="active" aria-current="page" @endif><i class="bi bi-shield-lock" aria-hidden="true"></i>Content protection</a>@endif
            <a href="{{ app_url('admin/settings/activity') }}" @if(request()->routeIs('admin.activity.*')) class="active" aria-current="page" @endif><i class="bi bi-bell" aria-hidden="true"></i>Activity popup</a>
            <a href="{{ app_url('admin/audit') }}" @if(request()->routeIs('admin.audit')) class="active" aria-current="page" @endif><i class="bi bi-clipboard-data" aria-hidden="true"></i>Audit log</a>
        </nav>
    </aside>
    <main class="q-admin-main">
        @if(session('status'))<div class="q-admin-alert">{{ session('status') }}</div>@endif
        @if($errors->any())<div class="q-admin-alert q-admin-error">{{ $errors->first() }}</div>@endif
        @yield('content')
    </main>
</div>
<script src="{{ app_url('assets/js/dark-quora.js?v='.filemtime(public_path('assets/js/dark-quora.js'))) }}" defer></script>
<script src="{{ app_url('assets/js/instant-navigation.js?v='.filemtime(public_path('assets/js/instant-navigation.js'))) }}" defer></script>
<script src="{{ app_url('assets/js/admin-header-messages.js?v='.filemtime(public_path('assets/js/admin-header-messages.js'))) }}" defer></script>
@stack('scripts')
</body>
</html>
