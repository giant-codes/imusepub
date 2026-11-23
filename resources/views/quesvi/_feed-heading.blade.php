<div class="q-feed-heading">
    @unless($topic)<h2>{{ $landing ? 'Explore the archive' : $heading }}</h2>@endunless
    <nav class="q-tabs" aria-label="Question feeds">
        <a href="{{ $viewer ? app_url('dashboard?tab=for-you') : app_url('login') }}">For you @unless($viewer)<i class="bi bi-lock" aria-hidden="true"></i>@endunless</a>
        @foreach(['popular'=>'Popular','new'=>'Latest Questions','unanswered'=>'Needs Answers'] as $key=>$label)
            <a @if($sort===$key)aria-current="page"@endif href="{{ url()->current().'?'.http_build_query(['sort'=>$key]) }}">{{ $label }}</a>
        @endforeach
    </nav>
    @if($topic && ($topThreads ?? collect())->isNotEmpty())
        <details class="q-card q-hub-top"{{ ($blockOpen ?? false) ? ' open' : '' }}>
            <summary>Top {{ $topThreads->count() }} threads in {{ $heading }}</summary>
            <ol class="q-hub-top-list">
                @foreach($topThreads as $thread)
                    <li><a href="{{ $thread->canonical }}">{{ $thread->title }}</a><span class="q-meta">{{ number_format((int) $thread->answer_count) }} {{ (int) $thread->answer_count === 1 ? 'answer' : 'answers' }}</span></li>
                @endforeach
            </ol>
        </details>
    @endif
</div>
