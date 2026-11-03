@extends('layouts.app')
@section('title', $question->title)
@section('page-heading', 'Questions')
@section('content')
<section class="dashboard-card">@include('questions._card')</section>
<section class="dashboard-card" id="answer-form">
  <h3>Answers</h3>
  @if((int)$question->user_id !== (int)$user->id)
    <form class="idea-form" method="post" action="{{ app_url('answers_post') }}" enctype="multipart/form-data">
      @csrf<input type="hidden" name="question_id" value="{{ $question->id }}">
      <label class="auth-label" for="answer-body">Your answer</label>
      <textarea id="answer-body" name="body" rows="5" required maxlength="15000" placeholder="Share your answer...">{{ old('body') }}</textarea>
      <label class="auth-label" for="answer-media">Attach images (optional)</label>
      <input id="answer-media" name="media[]" type="file" multiple accept="image/jpeg,image/png,image/gif,image/webp">
      <button class="auth-btn" type="submit">Post Answer</button>
    </form>
  @endif
  <div class="question-list">
    @forelse($answers as $answer)
      <article class="question-card">
        <div class="question-header"><h4><x-user-identity :username="$answer->username" :user-id="$answer->user_id" />
          @if((int)$answer->user_id === (int)$user->id && !$answer->edited_once)
            <a class="idea-edit-link" href="{{ app_url('dashboard?section=answer-edit&id='.$answer->id) }}" aria-label="Edit answer"><i class="bi bi-pen"></i></a>
          @endif
        </h4><span class="question-meta">{{ \Illuminate\Support\Carbon::parse($answer->created_at)->format('M j, Y') }}</span></div>
        <div class="idea-content">{!! app(\App\Services\MediaService::class)->sanitizeHtml($answer->body) !!}</div>
        <x-content-media :media-json="$answer->media_json" />
      </article>
    @empty<p class="auth-subtitle">No answers yet.</p>@endforelse
  </div>
  <a class="auth-link" href="{{ app_url('dashboard?section=questions') }}">Back to questions</a>
</section>
@endsection
