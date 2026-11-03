@extends('layouts.public')
@section('title', 'People')
@section('content')
<div class="q-page q-people-page">
  <section class="q-hero q-people-hero">
    <p class="q-eyebrow">THE REGULARS</p>
    <h1>The people behind the answers.</h1>
    <p>Members who post in the open — handles, topics and reputation.</p>
    <form class="q-people-search" method="get" action="{{ app_url('people') }}" role="search">
      <label class="sr-only" for="people-search">Search people</label>
      <i class="bi bi-search" aria-hidden="true"></i>
      <input id="people-search" type="search" name="q" value="{{ $search }}" maxlength="80" placeholder="Search by username">
      <button class="q-button" type="submit">Search</button>
    </form>
  </section>

  <section class="q-people-grid" aria-label="People">
    @forelse($people as $person)
      <article class="q-card q-person-card">
        <a class="q-person-main" href="{{ user_url($person->username ?? null, (int) $person->id) }}">
          @if($person->profile_image)
            <img class="q-person-avatar" src="{{ app_media_url($person->profile_image) }}" alt="" loading="lazy" width="56" height="56">
          @else
            <span class="q-person-avatar q-profile-initial" aria-hidden="true">{{ user_avatar_initials($person->username) }}</span>
          @endif
          <span class="q-person-identity"><strong><x-user-identity :username="$person->username" :user-id="$person->id" /></strong>
            @if($person->country_code || $person->location)<small>{{ $person->country_code ? \App\Support\CountryCatalog::name($person->country_code) : '' }}@if($person->country_code && $person->location) · @endif{{ $person->location }}</small>@endif
          </span>
        </a>
        @if($person->bio)<p class="q-person-bio">{{ \Illuminate\Support\Str::limit($person->bio, 145) }}</p>@endif
        <div class="q-person-stats"><span><strong>{{ number_format($person->question_count) }}</strong> questions</span><span><strong>{{ number_format($person->answer_count) }}</strong> answers</span><span><strong>{{ number_format($person->follower_count) }}</strong> followers</span></div>
        @if($viewer && (int) $viewer->id !== (int) $person->id)
          <form method="post" action="{{ app_url('people/'.$person->id.'/follow') }}" class="q-person-follow">@csrf<input type="hidden" name="active" value="{{ (int) ($person->is_following ?? 0) ? 0 : 1 }}"><button class="q-button-secondary" type="submit" aria-pressed="{{ (int) ($person->is_following ?? 0) ? 'true' : 'false' }}">{{ (int) ($person->is_following ?? 0) ? 'Following' : 'Follow' }}</button></form>
        @elseif(!$viewer)
          <a class="q-button-secondary q-person-follow" href="{{ app_url('login') }}">Sign in to follow</a>
        @endif
      </article>
    @empty
      <div class="q-card q-empty q-people-empty"><i class="bi bi-people" aria-hidden="true"></i><h2>{{ $search !== '' ? 'No member matches that' : 'No members listed yet' }}</h2><p>{{ $search !== '' ? 'Try another handle.' : 'Members appear once they post a question or an answer.' }}</p></div>
    @endforelse
  </section>
  {{ $people->links() }}
</div>
@endsection
