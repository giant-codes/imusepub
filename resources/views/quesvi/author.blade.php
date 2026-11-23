@extends(($isOwnProfile ?? false) ? 'layouts.app' : 'layouts.public')
@section('title', ($isOwnProfile ?? false) ? 'Profile' : $author->username)
@section('content')
@php
    $profileAdOffset = max(0, ((int) $questions->currentPage() - 1) * (int) $questions->perPage());
@endphp
@php
    $profileAdInsertions = !($isOwnProfile ?? false)
        ? app(\App\Services\MarketplaceAdService::class)->feedInsertions('public_profile', $profileAdOffset, $questions->count())
        : [];
@endphp
<div class="q-page q-profile-page">
    <section class="q-hero q-public-profile" aria-labelledby="profile-title">
        <div class="q-profile-heading">
            @if($author->profile_image)
                <img class="q-profile-avatar" src="{{ app_media_url($author->profile_image) }}" alt="">
            @else
                <span class="q-profile-avatar q-profile-initial" aria-hidden="true">{{ user_avatar_initials($author->username) }}</span>
            @endif

            <div class="q-profile-info">
                <div class="q-profile-title-row">
                    <div class="q-profile-title">
                        <p class="q-eyebrow">iMusePub profile</p>
                        <h1 id="profile-title"><x-user-identity :username="$author->username" :user-id="$author->id" :country-code="$author->country_code" /></h1>
                        <p class="q-profile-location">{{ $author->country_code ? \App\Support\CountryCatalog::name($author->country_code) : '' }}@if($author->location)@if($author->country_code) · @endif{{ $author->location }}@endif</p>
                        @php
    $joinedAt = \Illuminate\Support\Facades\Schema::hasColumn('realism_authors', 'joined_at_override')
        ? \Illuminate\Support\Facades\DB::table('realism_authors')->where('user_id', $author->id)->value('joined_at_override')
        : null;
    $joinedAt ??= $author->created_at;
@endphp
<p class="q-meta q-profile-joined">Joined {{ $joinedAt ? \Illuminate\Support\Carbon::parse($joinedAt)->format('F Y') : 'iMusePub' }}</p>
                    </div>

                    @if($viewer && (int) $viewer->id !== (int) $author->id)
                        <div class="q-profile-actions">
                            <form method="post" action="{{ app_url('people/'.$author->id.'/follow') }}">
                                @csrf
                                <input type="hidden" name="active" value="{{ $following ? 0 : 1 }}">
                                <button class="q-profile-action q-profile-follow" type="submit" aria-pressed="{{ $following ? 'true' : 'false' }}"><span>{{ $following ? 'Following' : 'Follow' }}</span></button>
                            </form>
                            <form method="post" action="{{ app_url('messages/start') }}">
                                @csrf
                                <input type="hidden" name="user_id" value="{{ $author->id }}">
                                <button class="q-profile-action q-profile-message" type="submit"><i class="bi bi-chat-dots" aria-hidden="true"></i><span>Message</span></button>
                            </form>
                        </div>
                    @elseif(!($isOwnProfile ?? false))
                        @php($messageContinue = '/messages/start?user_id='.$author->id)
                        @php($profileContinue = '/people/'.$author->id)
                        <div class="q-profile-actions">
                            <a class="q-profile-action q-profile-follow" href="{{ app_url('login?continue='.rawurlencode($profileContinue)) }}"><span>Follow</span></a>
                            <a class="q-profile-action q-profile-message" href="{{ app_url('login?continue='.rawurlencode($messageContinue)) }}"><i class="bi bi-chat-dots" aria-hidden="true"></i><span>Message</span></a>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        @if($author->bio)<p class="q-profile-bio">{{ $author->bio }}</p>@endif

        <div class="q-profile-stats" aria-label="Profile activity">
            @foreach(['questions'=>'Questions','answers'=>'Answers','replies'=>'Replies','followers'=>'Followers','following'=>'Following'] as $key=>$label)
                <span><strong>{{ number_format($stats[$key]) }}</strong><span>{{ $label }}</span></span>
            @endforeach
        </div>
    </section>

    @php($profileHeroAd = $profileAdInsertions[0] ?? [])
    @if($profileHeroAd)<x-marketplace-ad placement="public_profile" :device="count($profileHeroAd) > 1 ? 'both' : array_key_first($profileHeroAd)" :rotation="$profileAdOffset" />@endif

    @if($topQuestions->isNotEmpty())
    <section class="q-profile-section">
        <h2>Top questions</h2>
        @foreach($topQuestions as $question)
            @include('quesvi._card')
        @endforeach
    </section>
    @endif

    @if($topicsContributed->isNotEmpty())
    @if(!($isOwnProfile ?? false))<x-marketplace-ad placement="public_profile" device="both" :rotation="$profileAdOffset + 7" />@endif
    <section class="q-profile-section">
        <h2>Topics</h2>
        <div class="q-topics">
            @foreach($topicsContributed as $topic)
                <a class="q-topic-chip" href="{{ app_url('topics/'.$topic->slug) }}">{{ $topic->name }}</a>
            @endforeach
        </div>
    </section>
    @endif

    @if($questions->count() > 0)
    @if(!($isOwnProfile ?? false))<x-marketplace-ad placement="public_profile" device="both" :rotation="$profileAdOffset + 10" />@endif
    <section class="q-profile-section">
        <h2>Recent questions</h2>
        @foreach($questions as $question)
            @include('quesvi._card')
            @php($profileAdInsertion = $profileAdInsertions[$loop->iteration] ?? [])
            @if($profileAdInsertion)<x-marketplace-ad placement="public_profile" :device="count($profileAdInsertion) > 1 ? 'both' : array_key_first($profileAdInsertion)" :rotation="$profileAdOffset + $loop->iteration" />@endif
        @endforeach
        {{ $questions->links() }}
    </section>
    @endif

    <section class="q-profile-section">
        <h2>Recent answers</h2>
        @forelse($answers as $answer)
            <article class="q-card"><h3><a href="{{ app_url('answers/'.$answer->id) }}">{{ $answer->title }}</a></h3><p>{!! app(\App\Services\MediaService::class)->sanitizeHtml(\Illuminate\Support\Str::limit(strip_tags($answer->body), 220)) !!}</p></article>
        @empty
            <p class="q-meta">No public answers yet.</p>
        @endforelse
        {{ $answers->links() }}
    </section>
</div>
@if($isOwnProfile ?? false)
    @include('settings.index', $profileSettings)
@endif
@endsection
