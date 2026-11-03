@extends('layouts.app')
@section('title', 'Edit Comment')
@section('page-heading', 'Trading Ideas')
@section('content')
<section class="dashboard-card"><h3>Edit Comment</h3><p>You can edit a comment once.</p>
  <form class="idea-form" method="post" action="{{ app_url('idea_comment_update') }}">
    @csrf<input type="hidden" name="comment_id" value="{{ $comment->id }}"><input type="hidden" name="idea_id" value="{{ $comment->idea_id }}">
    <label class="auth-label" for="comment-text">Comment</label><textarea id="comment-text" name="comment_text" required maxlength="15000" rows="4">{{ old('comment_text', $comment->comment_text) }}</textarea>
    <button class="auth-btn" type="submit">Save Changes</button><a class="auth-link" href="{{ app_url('dashboard?section=idea&id='.$comment->idea_id) }}">Cancel</a>
  </form>
</section>
@endsection
