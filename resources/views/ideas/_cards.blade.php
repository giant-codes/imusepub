@forelse($ideas as $card)
  <article class="idea-card" data-idea-id="{{ $card->id }}">
    <x-content-media :media-json="$card->media_json" />
    <header class="idea-header"><div class="idea-avatar">{{ user_avatar_initials($card->username) }}</div><div><div class="idea-meta"><span class="idea-meta-user"><x-user-identity :username="$card->username" :user-id="$card->user_id" :label="'@'.$card->username" /></span><span class="idea-meta-followers">{{ $card->follower_count }} followers</span></div><span class="idea-date">{{ \Illuminate\Support\Carbon::parse($card->created_at)->format('M j, Y') }}</span></div></header>
    <h3><a href="{{ app_url('dashboard?section=idea&id='.$card->id) }}">{{ $card->title }}</a>
      @if((int)$card->user_id === (int)$user->id && !$card->edited_once)<a class="idea-edit-link" href="{{ app_url('dashboard?section=idea-edit&id='.$card->id) }}" aria-label="Edit idea"><i class="bi bi-pen"></i></a>@endif
    </h3>
    <p>{{ \Illuminate\Support\Str::limit(html_entity_decode(strip_tags(app(\App\Services\MediaService::class)->sanitizeHtml($card->content)), ENT_QUOTES | ENT_HTML5, 'UTF-8'), 220) }}</p>
    <div class="idea-actions">
      <form method="post" action="{{ app_url('trading_ideas_like') }}" data-idea-like>
        @csrf<input type="hidden" name="idea_id" value="{{ $card->id }}"><button class="auth-btn auth-btn--ghost {{ $card->user_liked ? 'is-active' : '' }}" type="submit" aria-label="Like this trading idea" aria-pressed="{{ $card->user_liked ? 'true' : 'false' }}"><i class="bi bi-hand-thumbs-up" aria-hidden="true"></i><span>Like</span><span data-like-count>{{ $card->like_count }}</span></button>
      </form>
      <a class="auth-link" href="{{ app_url('dashboard?section=idea&id='.$card->id) }}#idea-comments">{{ $card->comment_count }} comments</a>
      <a class="auth-link" href="{{ app_url('dashboard?section=idea&id='.$card->id) }}">Read more</a>
    </div>
  </article>
@empty<p class="auth-subtitle">No trading ideas yet. Share the first one.</p>@endforelse
