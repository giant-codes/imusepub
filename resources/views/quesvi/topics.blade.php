@extends('layouts.public')
@section('title','Explore topics')
@section('content')
<div class="q-page">
    <section class="q-hero">
        <p class="q-eyebrow">CHOOSE TOPICS</p>
        <h1>Follow topics relevant to your interests.</h1>
        <p>Your dashboard feed will include discussions from the topics you follow.</p>
    </section>
    <div class="q-topic-grid">
        @foreach($topics as $topic)
            <article class="q-card">
                <h2>
                    <a href="{{ app_url('topics/'.$topic->slug) }}">
                        <span class="q-topic-icon q-topic-grid-icon" aria-hidden="true"><i class="{{ \App\Support\TopicIcons::for($topic->icon ?? null, $topic->slug) }}" aria-hidden="true"></i></span>
                        <span>{{ $topic->name }}</span>
                    </a>
                </h2>
                <p class="q-meta">{{ $topic->question_count }} Questions Asked</p>
                @if($viewer)
                    <form method="post" action="{{ app_url('topics/'.$topic->id.'/follow') }}">
                        @csrf
                        <input type="hidden" name="active" value="{{ in_array($topic->id, $following) ? 0 : 1 }}">
                        <button class="q-button-secondary q-topic-follow" aria-pressed="{{ in_array($topic->id, $following) ? 'true' : 'false' }}">{{ in_array($topic->id, $following) ? 'Following' : 'Follow' }}</button>
                    </form>
                @else
                    <a class="q-button-secondary q-topic-follow" href="{{ app_url('login') }}">Follow</a>
                @endif
            </article>
            @if($loop->iteration % 6 === 0)
                <x-marketplace-ad placement="topic_feed" device="both" :rotation="$loop->iteration" />
            @endif
        @endforeach
    </div>
</div>
@endsection
