@extends('layouts.app')
@section('title', 'Trading Ideas')
@section('page-heading', 'Trading Ideas')
@section('content')
<section class="dashboard-card">
  <div class="share-card-header"><img class="share-avatar" src="{{ app_media_url($user->profile_image) ?: app_url('images/profile.png') }}" alt=""><div class="share-card-text"><h3>Share your trading idea</h3><p class="card-subtitle">Share your analysis and learn from other traders.</p></div></div>
  <button type="button" class="auth-btn auth-btn--ghost" data-toggle-target="idea-composer" aria-controls="idea-composer" aria-expanded="{{ old('title') ? 'true' : 'false' }}">Post an idea</button>
  <form id="idea-composer" class="idea-form" action="{{ app_url('trading_ideas_post') }}" method="post" enctype="multipart/form-data" @if(!old('title')) hidden @endif>
    @csrf
    <label class="auth-label" for="idea-title">Title</label><input id="idea-title" name="title" required maxlength="180" value="{{ old('title') }}" placeholder="What is your trading idea?">
    <label class="auth-label" for="idea-content">Description</label><textarea id="idea-content" name="content" required maxlength="15000" rows="6" placeholder="Explain your setup and analysis...">{{ old('content') }}</textarea>
    <label class="auth-label" for="idea-media">Images or videos (optional)</label><input id="idea-media" name="media[]" type="file" multiple accept="image/jpeg,image/png,image/gif,image/webp,video/mp4,video/webm,video/ogg">
    <p class="auth-subtitle">Up to 8 attachments. Images up to 10 MB; videos up to 50 MB.</p>
    <button class="auth-btn" type="submit">Post Idea</button>
  </form>
</section>
<section class="dashboard-card">
  <div class="idea-filters"><a class="auth-btn {{ $filter === 'recent' ? 'auth-btn--ghost' : '' }}" href="{{ app_url('dashboard?section=ideas&filter=recent') }}">Most Recent</a><a class="auth-btn {{ $filter === 'liked' ? 'auth-btn--ghost' : '' }}" href="{{ app_url('dashboard?section=ideas&filter=liked') }}">Most Liked</a></div>
  <div class="ideas-grid" id="ideas-list">@include('ideas._cards')</div>
  @if($ideas->hasMorePages())<div class="feed-more-wrap"><a class="auth-btn auth-btn--ghost" id="ideas-more" href="{{ $ideas->nextPageUrl() }}" data-page="{{ $ideas->currentPage() + 1 }}" data-next-url="{{ app_url('trading_ideas_feed?filter='.$filter.'&page='.($ideas->currentPage() + 1)) }}">Load more ideas</a></div>@endif
  <x-pagination :paginator="$ideas" label="Trading ideas pages" />
  <p class="auth-error" id="ideas-error" role="alert" hidden></p>
</section>
@include('ideas._scripts')
@endsection
