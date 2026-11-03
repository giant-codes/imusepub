<header class="dashboard-topbar member-dashboard-topbar">
    <a class="member-topbar-brand q-brand-link" href="{{ app_url('dashboard') }}" aria-label="Dark Quora home">@include('layouts._brand')</a>
    <form class="member-topbar-search" method="get" action="{{ app_url('search') }}" role="search">
        <input name="q" type="search" maxlength="100" placeholder="Search questions, topics, or users..." aria-label="Search questions, topics, or users">
        <i class="bi bi-search" aria-hidden="true"></i>
    </form>
    <button class="member-topbar-menu-toggle" type="button" aria-label="Open navigation" aria-controls="dashboard-sidebar" aria-expanded="false" data-sidebar-toggle>
        <i class="bi bi-list" aria-hidden="true"></i>
    </button>
</header>
