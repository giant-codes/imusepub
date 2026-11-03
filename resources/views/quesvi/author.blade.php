@extends(($isOwnProfile ?? false) ? 'layouts.app' : 'layouts.public')
@section('title', ($isOwnProfile ?? false) ? 'Profile' : $author->username)
@section('content')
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
                        <p class="q-eyebrow">Dark Quora profile</p>
                        <h1 id="profile-title"><x-user-identity :username="$author->username" :user-id="$author->id" :country-code="$author->country_code" /></h1>
                        <p class="q-profile-location">{{ $author->country_code ? \App\Support\CountryCatalog::name($author->country_code) : '' }}@if($author->location)@if($author->country_code) · @endif{{ $author->location }}@endif</p>
                        <p class="q-meta q-profile-joined">Joined {{ $author->created_at ? \Illuminate\Support\Carbon::parse($author->created_at)->format('F Y') : 'Dark Quora' }}</p>
                    </div>

                    @if($viewer && (int) $viewer->id !== (int) $author->id)
                        <div class="q-profile-actions">
                            <form method="post" action="{{ app_url('people/'.$author->id.'/follow') }}">
                                @csrf
                                <input type="hidden" name="active" value="{{ $following ? 0 : 1 }}">
                                <button class="q-profile-action q-profile-follow" type="submit" aria-pressed="{{ $following ? 'true' : 'false' }}">{{ $following ? 'Following' : 'Follow' }}</button>
                            </form>
                            <form method="post" action="{{ app_url('messages/start') }}">
                                @csrf
                                <input type="hidden" name="user_id" value="{{ $author->id }}">
                                <button class="q-profile-action q-profile-message" type="submit"><i class="bi bi-chat-dots" aria-hidden="true"></i> Message</button>
                            </form>
                        </div>
                    @elseif(!($isOwnProfile ?? false))
                        @php($messageContinue = '/messages/start?user_id='.$author->id)
                        <div class="q-profile-actions">
                            <a class="q-profile-action q-profile-message" href="{{ app_url('login?continue='.rawurlencode($messageContinue)) }}"><i class="bi bi-chat-dots" aria-hidden="true"></i> Message</a>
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

    <section class="q-profile-section">
        <h2>Top questions</h2>
        @forelse($topQuestions as $question)
            @include('quesvi._card')
        @empty
            <p class="q-meta">No public questions yet.</p>
        @endforelse
    </section>

    <section class="q-profile-section">
        <h2>Topics</h2>
        <div class="q-topics">
            @forelse($topicsContributed as $topic)
                <a class="q-topic-chip" href="{{ app_url('topics/'.$topic->slug) }}">{{ $topic->name }}</a>
            @empty
                <span class="q-meta">No topic contributions yet.</span>
            @endforelse
        </div>
    </section>

    <section class="q-profile-section">
        <h2>Recent questions</h2>
        @forelse($questions as $question)
            @include('quesvi._card')
        @empty
            <p class="q-meta">No public questions yet.</p>
        @endforelse
        {{ $questions->links() }}
    </section>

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
