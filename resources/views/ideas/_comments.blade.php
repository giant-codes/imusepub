@forelse($comments as $item)
  <div class="idea-comment">
    <strong><x-user-identity :username="$item->username" :user-id="$item->user_id" :label="'@'.$item->username" /></strong>
    @if((int)$item->user_id === (int)$user->id && !$item->edited_once)<a class="idea-edit-link" href="{{ app_url('dashboard?section=idea-comment-edit&id='.$item->id) }}" aria-label="Edit comment"><i class="bi bi-pen"></i></a>@endif
    <p>{{ $item->comment_text }}</p>
  </div>
@empty<p class="auth-subtitle" data-empty-comments>No comments yet.</p>@endforelse
