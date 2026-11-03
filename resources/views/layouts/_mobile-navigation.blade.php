<nav class="q-mobile-bottom" aria-label="Quick navigation">
    @if(request()->routeIs('dashboard') && request()->query('section', 'feed') === 'feed')
    <a href="{{ app_url('dashboard') }}" aria-current="page"><i class="bi bi-house" aria-hidden="true"></i><span>Home</span></a>
    <a href="{{ app_url('topics') }}"><i class="bi bi-grid" aria-hidden="true"></i><span>Topics</span></a>
    <a class="q-bottom-ask" href="{{ app_url('ask') }}"><i class="bi bi-plus-lg" aria-hidden="true"></i><span>Ask</span></a>
    <a href="{{ user_url(auth()->user()?->username, (int) auth()->id()) }}"><i class="bi bi-person" aria-hidden="true"></i><span>Profile</span></a>
    @else
    <a href="{{ app_url() }}" @if(request()->routeIs('root')) aria-current="page" @endif><i class="bi bi-house" aria-hidden="true"></i><span>Home</span></a>
    <a href="{{ app_url('topics') }}" @if(request()->is('topics', 'topics/*')) aria-current="page" @endif><i class="bi bi-grid" aria-hidden="true"></i><span>Topics</span></a>
    <a class="q-bottom-ask" href="{{ app_url('ask') }}" @if(request()->is('ask', 'drafts/*')) aria-current="page" @endif><i class="bi bi-plus-lg" aria-hidden="true"></i><span>Ask</span></a>
    <a href="{{ user_url(auth()->user()?->username, (int) auth()->id()) }}" @if(request()->is('user/*', 'settings')) aria-current="page" @endif><i class="bi bi-person" aria-hidden="true"></i><span>Profile</span></a>
    @endif
</nav>
