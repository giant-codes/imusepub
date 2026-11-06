@if($feedNotice)<p class="member-feed-notice" role="status">{{ $feedNotice }}</p>@endif
<section class="member-question-grid" aria-label="Latest questions in the archive">
  @forelse($questions as $question)
    @include('quesvi._card', ['dashboardCard' => true])
    @php($memberFeedAdInsertion = $memberFeedAdInsertions[$loop->iteration] ?? [])
    @if($memberFeedAdInsertion)<x-marketplace-ad placement="member_feed" :device="count($memberFeedAdInsertion) > 1 ? 'both' : array_key_first($memberFeedAdInsertion)" :rotation="$memberFeedAdOffset + $loop->iteration" />@endif
  @empty
    <div class="member-empty-feed"><i class="bi bi-chat-square-text" aria-hidden="true"></i><h2>{{ $dashboardTab === 'following' ? 'Nothing from your follows yet' : 'No threads here yet' }}</h2><p>{{ $dashboardTab === 'following' ? 'Follow a question or a member and their threads land here.' : 'Ask what you are stuck on, or pick a topic and start reading.' }}</p><a class="q-button" href="{{ app_url($dashboardTab === 'following' ? 'topics' : 'ask') }}">{{ $dashboardTab === 'following' ? 'Browse topics' : 'Ask a question' }}</a></div>
  @endforelse
</section>
<div class="member-feed-pagination">{{ $questions->links() }}</div>
