@extends('layouts.app')
@section('title', 'Questions')
@section('page-heading', 'Questions')
@section('content')
<section class="dashboard-card">
  <div class="share-card-header">
    <img class="share-avatar" src="{{ app_media_url($user->profile_image) ?: app_url('images/profile.png') }}" alt="">
    <div class="share-card-text"><h3>Ask the community</h3><p class="card-subtitle">Share a clear question and useful context with other members.</p></div>
  </div>
  <button class="auth-btn auth-btn--ghost" type="button" data-toggle-target="question-composer" aria-expanded="false">Ask a question</button>
  <form id="question-composer" class="idea-form" action="{{ app_url('questions_post') }}" method="post" enctype="multipart/form-data" @if(!old('title')) hidden @endif>
    @csrf
    <label class="auth-label" for="question-title">Question</label>
    <input id="question-title" name="title" type="text" required maxlength="180" value="{{ old('title') }}" placeholder="Summarize your question clearly.">
    <label class="auth-label" for="question-media">Attach images or videos (optional)</label>
    <input id="question-media" name="media[]" type="file" multiple accept="image/jpeg,image/png,image/gif,image/webp,video/mp4,video/webm,video/ogg">
    <p class="auth-subtitle">Up to 8 attachments. Images up to 10 MB; videos up to 50 MB.</p>
    <button class="auth-btn" type="submit">Post Question</button>
  </form>
</section>
<section class="dashboard-card">
  <div class="idea-filters">
    <a class="auth-btn {{ $filter === 'recent' ? 'auth-btn--ghost' : '' }}" href="{{ app_url('dashboard?section=questions&filter=recent') }}">Most Recent</a>
    <a class="auth-btn {{ $filter === 'followed' ? 'auth-btn--ghost' : '' }}" href="{{ app_url('dashboard?section=questions&filter=followed') }}">Following</a>
  </div>
  <div class="question-list">
    @forelse($questions as $question)
      @include('questions._card', ['question' => $question])
    @empty
      <p class="auth-subtitle">{{ $filter === 'followed' ? 'You are not following any questions yet.' : 'No questions yet.' }}</p>
    @endforelse
  </div>
  @if($questions->hasPages())<div class="feed-more-wrap">{{ $questions->links() }}</div>@endif
</section>
@endsection
