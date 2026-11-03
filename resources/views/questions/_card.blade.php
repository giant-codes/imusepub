<article class="question-card">
  <div class="question-header">
    <h4 class="q-question-title"><a href="{{ app_url('dashboard?section=question&id='.$question->id) }}">{{ $question->title }}</a>
      @if((int)$question->user_id === (int)$user->id && !$question->edited_once)
        <a class="question-edit-link" href="{{ app_url('dashboard?section=question-edit&id='.$question->id) }}" aria-label="Edit question"><i class="bi bi-pen"></i></a>
      @endif
    </h4>
    <span class="question-meta">Asked by <x-user-identity :username="$question->username" :user-id="$question->user_id" /> · {{ historical_date_label($question->historical_source_date ?? null) ?? \Illuminate\Support\Carbon::parse($question->created_at)->format('M j, Y') }}</span>
  </div>
  @if(trim($question->body) !== trim($question->title))<p class="q-question-description">{{ $question->body }}</p>@endif
  <x-content-media :media-json="$question->media_json" />
  <div class="question-actions">
    @if((int)$question->user_id !== (int)$user->id)
      <form method="post" action="{{ app_url($question->is_following ? 'questions_unfollow' : 'questions_follow') }}">
        @csrf<input type="hidden" name="question_id" value="{{ $question->id }}">
        <button class="auth-btn" type="submit">{{ $question->is_following ? 'Following' : 'Follow' }}</button>
      </form>
      <a class="auth-btn auth-btn--ghost" href="{{ app_url('dashboard?section=question&id='.$question->id) }}#answer-form">Answer</a>
    @endif
    <span class="idea-comment-count-pill">{{ $question->follower_count }} {{ (int)$question->follower_count === 1 ? 'person following' : 'people following' }}</span>
    <a class="auth-link" href="{{ app_url('dashboard?section=question&id='.$question->id) }}">{{ $question->answer_count }} {{ (int)$question->answer_count === 1 ? 'answer' : 'answers' }}</a>
  </div>
</article>
