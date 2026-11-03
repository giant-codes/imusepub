@extends('layouts.app')
@section('title', $idea->title)
@section('page-heading', 'Trading Ideas')
@section('content')
<section class="dashboard-card">
  <header class="idea-header"><div class="idea-avatar">{{ user_avatar_initials($idea->username) }}</div><div><strong><x-user-identity :username="$idea->username" :user-id="$idea->user_id" :label="'@'.$idea->username" /></strong><p class="idea-meta">{{ $idea->follower_count }} followers · {{ \Illuminate\Support\Carbon::parse($idea->created_at)->format('M j, Y') }}</p></div></header>
  <h2>{{ $idea->title }}
    @if((int)$idea->user_id === (int)$user->id && !$idea->edited_once)<a class="idea-edit-link" href="{{ app_url('dashboard?section=idea-edit&id='.$idea->id) }}" aria-label="Edit idea"><i class="bi bi-pen"></i></a>@endif
  </h2>
  <div class="idea-content">{!! app(\App\Services\MediaService::class)->sanitizeHtml($idea->content) !!}</div>
  <x-content-media :media-json="$idea->media_json" />
  <div class="idea-actions">
    <form method="post" action="{{ app_url('trading_ideas_like') }}" data-idea-like>@csrf<input type="hidden" name="idea_id" value="{{ $idea->id }}"><button class="auth-btn auth-btn--ghost {{ $idea->user_liked ? 'is-active' : '' }}" type="submit" aria-label="Like this trading idea" aria-pressed="{{ $idea->user_liked ? 'true' : 'false' }}"><i class="bi bi-hand-thumbs-up" aria-hidden="true"></i><span>Like</span><span data-like-count>{{ $idea->like_count }}</span></button></form>
    @if((int)$idea->user_id !== (int)$user->id)
      <form method="post" action="{{ app_url($idea->is_following ? 'ideas_unfollow' : 'ideas_follow') }}">@csrf<input type="hidden" name="idea_id" value="{{ $idea->id }}"><input type="hidden" name="user_id" value="{{ $idea->user_id }}"><button class="auth-btn" type="submit">{{ $idea->is_following ? 'Following' : 'Follow author' }}</button></form>
    @endif
    <span class="idea-comment-count-pill"><span data-comment-count>{{ $idea->comment_count }}</span> comments</span>
  </div>
</section>
<section class="dashboard-card" id="idea-comments">
  <h3>Comments</h3>
  <div id="idea-comment-list">@include('ideas._comments')</div>
  <form class="idea-comment-form" method="post" action="{{ app_url('trading_ideas_comment') }}" data-idea-comment>
    @csrf<input type="hidden" name="idea_id" value="{{ $idea->id }}"><label class="auth-label" for="comment-text">Your comment</label><textarea id="comment-text" name="comment_text" rows="3" maxlength="15000" required placeholder="Share your thoughts...">{{ old('comment_text') }}</textarea><button class="auth-btn" type="submit">Post Comment</button>
  </form>
  <p class="auth-error" id="ideas-error" role="alert" hidden></p>
  <a class="auth-link" href="{{ app_url('dashboard?section=ideas') }}">Back to trading ideas</a>
</section>
@if($recommended->isNotEmpty())<section class="dashboard-card"><h3>More Trading Ideas</h3><div class="ideas-grid">@include('ideas._cards', ['ideas' => $recommended])</div></section>@endif
@include('ideas._scripts')
@endsection
