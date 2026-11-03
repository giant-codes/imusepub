@extends('layouts.app')
@section('title', 'Edit Trading Idea')
@section('page-heading', 'Trading Ideas')
@section('content')
<section class="dashboard-card"><h3>Edit Trading Idea</h3><p>You can edit a trading idea once.</p>
  <x-content-media :media-json="$idea->media_json" />
  <form class="idea-form" action="{{ app_url('idea_update') }}" method="post" enctype="multipart/form-data">
    @csrf<input type="hidden" name="idea_id" value="{{ $idea->id }}">
    <label class="auth-label" for="idea-title">Title</label><input id="idea-title" name="title" required maxlength="180" value="{{ old('title', $idea->title) }}">
    <label class="auth-label" for="idea-content">Description</label><textarea id="idea-content" name="content" required maxlength="15000" rows="7">{{ old('content', $idea->content) }}</textarea>
    <label class="auth-label" for="idea-media">Replace images or videos (optional)</label><input id="idea-media" name="media[]" type="file" multiple accept="image/jpeg,image/png,image/gif,image/webp,video/mp4,video/webm,video/ogg">
    <button class="auth-btn" type="submit">Save Changes</button><a class="auth-link" href="{{ app_url('dashboard?section=idea&id='.$idea->id) }}">Cancel</a>
  </form>
</section>
@endsection
