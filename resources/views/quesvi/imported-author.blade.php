@extends('layouts.public')
@section('title', $identity->display_name)
@section('content')
<div class="q-page q-profile-page">
  <section class="q-hero q-public-profile" aria-labelledby="profile-title">
    <div class="q-profile-heading">
      <span class="q-profile-avatar q-profile-initial" aria-hidden="true">{{ user_avatar_initials($identity->display_name) }}</span>
      <div class="q-profile-info">
        <div class="q-profile-title-row">
          <div class="q-profile-title">
            <p class="q-eyebrow">Dark Quora profile</p>
            <h1 id="profile-title"><x-user-identity :username="$identity->display_name" /></h1>
            <p class="q-meta q-profile-joined">Joined {{ $joined ?? ($identity->created_at ? \Illuminate\Support\Carbon::parse($identity->created_at)->format('F Y') : 'Dark Quora') }}</p>
          </div>
        </div>
      </div>
    </div>
    <p class="q-profile-bio">Community member. Questions, answers and replies are all theirs.</p>
    <div class="q-profile-stats" aria-label="Profile activity">
      @foreach(['questions' => 'Questions', 'answers' => 'Answers', 'replies' => 'Replies'] as $key => $label)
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
      <article class="q-card">
        <h3><a href="{{ app_url('answers/'.$answer->id) }}">{{ $answer->title }}</a></h3>
        <p>{!! app(\App\Services\MediaService::class)->sanitizeHtml(\Illuminate\Support\Str::limit(strip_tags($answer->body), 220)) !!}</p>
      </article>
    @empty
      <p class="q-meta">No public answers yet.</p>
    @endforelse
    {{ $answers->links() }}
  </section>
</div>
@endsection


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
      <article class="q-card">
        <h3><a href="{{ app_url('answers/'.$answer->id) }}">{{ $answer->title }}</a></h3>
        <p>{!! app(\App\Services\MediaService::class)->sanitizeHtml(\Illuminate\Support\Str::limit(strip_tags($answer->body), 220)) !!}</p>
      </article>
    @empty
      <p class="q-meta">No public answers yet.</p>
    @endforelse
    {{ $answers->links() }}
  </section>
</div>
@endsection
