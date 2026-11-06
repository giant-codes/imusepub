@extends('layouts.public')
@section('title', $heading)
@section('content')
@php
    $landing = request()->routeIs('root') && !$member && !$topic && !request('q');
    // Curated, high-interest topics first (see App\Support\TopicIcons), each with its
    // own icon, so the rails stop reading like an alphabetical dump of "3ds, accounts...".
    $railTopics = $topics->take(\App\Support\TopicIcons::RAIL_LIMIT);
    $trendTopics = $topics->slice(\App\Support\TopicIcons::RAIL_LIMIT, 4);
    $heroTopics = $topics->take(5);
    $phoneTopics = $topics->take(4);

    // Landing-only atmosphere: reuse the footer's cached counters (no extra query),
    // a short-lived "readers online" pulse, and the newest titles for the ticker.
    $heroStats = null;
    $heroOnline = 0;
    $heroTicker = collect();
    $tickerWindow = 'recent';
    if ($landing) {
        // Own cache key: the footer's 'pages.footer.stats' entry has a wider shape.
        $heroStats = \Illuminate\Support\Facades\Cache::remember('feed.hero.stats', now()->addHours(6), fn () => [
            'threads' => (int) \Illuminate\Support\Facades\DB::table('questions')->whereNotNull('published_at')->whereNull('hidden_at')->count(),
        ]);
        $heroOnline = \Illuminate\Support\Facades\Cache::remember('readers.online', now()->addSeconds(60), fn () => (int) \Illuminate\Support\Facades\DB::table('user_sessions')->where('last_active', '>', now()->subMinutes(5))->count());
        // Threads that actually moved recently, led by the priority topics. The view slices a
        // rotating window out of the pool so two page loads do not show the same strip.
        $ticker = app(\App\Services\CommunityActivityFeed::class)->activeThreads();
        $heroTicker = $ticker['threads'];
        $tickerWindow = $ticker['windowLabel'];
    }

    // Rotating search placeholder and the dead-end heading, kept in sync with the
    // rendered fallback so the first frame never jumps.
    $searchPhrases = $landing
        ? ['Search dark web, privacy, and security…', 'Search a BIN, a bank or a shop…', 'Search OPSEC and tooling threads…', 'Search cashout and bank-log notes…']
        : ['Search questions and answers…', 'Search a topic, a member or a shop…', 'Search methods and field notes…'];
    $emptyHeading = request('q') ? 'Nothing matches that search' : 'No discussions yet';

    $adService = app(\App\Services\MarketplaceAdService::class);
    $adPlacement = null;
    if (! $member) {
        if ($landing) {
            $adPlacement = 'homepage_feed';
        } elseif ($topic) {
            $adPlacement = 'topic_feed';
        } elseif (trim((string) request('q')) !== '') {
            $adPlacement = 'search_feed';
        }
    }
    $adOffset = max(0, ((int) $questions->currentPage() - 1) * (int) $questions->perPage());
    $adPositionOffset = $landing ? 0 : $adOffset;
    $adInsertions = $adPlacement ? $adService->feedInsertions($adPlacement, $adPositionOffset, $questions->count()) : [];

    // Threads with no answer in four months — turns the home page into a work queue
    // instead of a list. Matches the "Quiet" feed filter.
    $needsAnswer = collect();
    if ($landing) {
        $needsAnswer = \Illuminate\Support\Facades\Cache::remember('feed.needs-answer', now()->addMinutes(5), fn () => \Illuminate\Support\Facades\DB::table('questions as q')->whereNotNull('q.published_at')->whereNull('q.hidden_at')->whereExists(fn ($s) => $s->selectRaw('1')->from('answers as a')->whereColumn('a.question_id', 'q.id'))->whereNotExists(fn ($s) => $s->selectRaw('1')->from('answers as a')->whereColumn('a.question_id', 'q.id')->where('a.published_at', '>', now()->subDays(120)))->orderByDesc('q.id')->limit(3)->get(['q.id', 'q.title', 'q.slug']));
    }
@endphp
<div class="q-page q-feed-page {{ $landing ? 'q-landing' : '' }} {{ $topic ? 'q-topic-hub' : '' }}">
 <section class="q-hero {{ $landing ? 'q-hero-landing' : 'q-hero-compact' }}">
  @if($landing)<div class="q-hero-art" aria-hidden="true"><picture><source type="image/webp" srcset="{{ app_url('assets/img/dark-quora-hero-1024.webp') }} 1x, {{ app_url('assets/img/dark-quora-hero-2048.webp') }} 2x"><img src="{{ app_url('assets/img/dark-quora-hero.png') }}" alt="" width="1983" height="793" fetchpriority="high" loading="eager" decoding="async"></picture><canvas class="q-hero-matrix" data-hero-matrix></canvas></div>@endif
  <div class="q-hero-copy">@if($landing)<p class="q-eyebrow q-landing-eyebrow">DARK WEB · PRIVACY · CYBERSECURITY</p>@else<p class="q-eyebrow">THE ARCHIVE</p>@endif
  <h1>@if($landing)Dark web research.<br><em data-typing data-typing-delay="150" data-typing-phrases='["Security with context.","Privacy that holds up.","Fraud, explained plainly.","Answers that survive the update."]'>Security with context.</em>@else{{ $heading }}@endif</h1>@unless($topic)<p>{{ $landing ? 'A public archive for dark-web literacy, online privacy, cybersecurity, and fraud prevention.' : 'Community discussions, research notes, and practical context on digital security.' }}</p>@endunless
  @if($landing)@php
    // One value, reused, so the visible text, the aria-label and the typed phrase cannot
    // disagree — two calls could straddle a minute boundary and the typewriter would then type
    // a different number than the no-JS fallback.
    $bootReaders = \App\Support\ReaderPulse::display($heroOnline);
    $bootTime = now()->format('H:i:s');
    $bootThreadCount = number_format((int) ($heroStats['threads'] ?? 0));
    $bootReaderCount = number_format($bootReaders);
    $bootLine = $bootTime.' · link established ·' . "\n" . $bootThreadCount.' threads indexed ·' . "\n" . $bootReaderCount.' reading now · no paywall';
    $bootLabel = preg_replace('/\s+/', ' ', $bootLine);
    $bootTitle = 'up '.\App\Support\ReaderPulse::uptime().' · '.(int) $heroOnline.' members active · last answer '.\App\Support\ReaderPulse::lastAnswer();
@endphp<p class="dq-terminal" title="{{ $bootTitle }}"><span class="dq-terminal-prompt" aria-hidden="true">archive:~$</span><span class="dq-terminal-body" aria-label="{{ $bootLabel }}" data-typing data-typing-delay="780" data-typing-phrases='{!! json_encode([$bootLine], JSON_UNESCAPED_UNICODE) !!}'><span class="dq-clock">{{ $bootTime }}</span> · link established ·{{ "\n" }}{{ $bootThreadCount }} threads indexed ·{{ "\n" }}<span class="dq-pulse">{{ $bootReaderCount }}</span> reading now · no paywall</span></p>@endif
  @unless($topic)<form method="get" action="{{ app_url('search') }}" class="q-search" role="search"><label class="sr-only" for="question-search">Search questions</label><i class="bi bi-search" aria-hidden="true"></i><input id="question-search" name="q" value="{{ is_string(request('q')) ? request('q') : '' }}" maxlength="100" data-typing data-typing-mode="placeholder" data-typing-delay="1350" data-typing-phrases='{!! json_encode($searchPhrases, JSON_UNESCAPED_UNICODE) !!}' placeholder="{{ $landing ? 'Search dark web, privacy, and security…' : 'Search questions and answers…' }}" type="search"><button class="q-button" type="submit" aria-label="Search questions"><i class="bi bi-arrow-right" aria-hidden="true"></i></button></form>@endunless
  @unless($topic)<div class="q-topics q-hero-topics q-hero-topics-desktop"><a class="q-topic-chip" href="{{ app_url('topics') }}"><i class="bi bi-grid" aria-hidden="true"></i>All topics</a>@foreach($heroTopics as $t)<a class="q-topic-chip" href="{{ app_url('topics/'.$t->slug) }}"><i class="{{ \App\Support\TopicIcons::for($t->icon ?? null, $t->slug) }}" aria-hidden="true"></i>{{ $t->name }}</a>@endforeach</div>@endunless
  @if($landing)<div class="q-topics q-hero-topics q-hero-topics-phone"><a class="q-topic-chip" href="{{ app_url('topics') }}"><i class="bi bi-grid" aria-hidden="true"></i>All topics</a>@foreach($phoneTopics as $t)<a class="q-topic-chip" href="{{ app_url('topics/'.$t->slug) }}"><i class="{{ \App\Support\TopicIcons::for($t->icon ?? null, $t->slug) }}" aria-hidden="true"></i>{{ $t->name }}</a>@endforeach</div>@endif
  </div>
 </section>
 @if($landing)<div class="q-card q-ask-panel q-ask-panel-mobile"><h2>Ask the community</h2><p>Raise a question about privacy, cybersecurity, or online safety. Avoid sharing personal or financial information.</p><a class="q-ask-prompt" href="{{ app_url('ask') }}" aria-label="Start writing a question"><span data-typing data-typing-mode="text" data-typing-delay="1350" data-typing-phrases='["What would you like to understand?"]'>What would you like to understand?</span></a><a class="q-button q-ask-link" href="{{ app_url('ask') }}"><i class="bi bi-plus-lg" aria-hidden="true"></i><span class="q-ask-desktop">Ask a question</span><span class="q-ask-mobile">Ask</span></a></div>@endif
 <div class="q-discovery-layout">
  @unless($topic)<div class="q-left-column">
   <aside class="q-left-rail q-card"><nav aria-label="Explore Dark Quora"><a class="{{ $landing ? 'active' : '' }}" href="{{ app_url() }}"><i class="bi bi-house" aria-hidden="true"></i>Home</a><a href="{{ app_url('topics') }}"><i class="bi bi-compass" aria-hidden="true"></i>All topics</a></nav><hr><h3>Explore topics</h3><nav aria-label="Topics">@foreach($railTopics as $t)<a href="{{ app_url('topics/'.$t->slug) }}"><i class="{{ \App\Support\TopicIcons::for($t->icon ?? null, $t->slug) }}" aria-hidden="true"></i>{{ $t->name }}</a>@endforeach<a class="q-rail-more" href="{{ app_url('topics') }}"><i class="bi bi-plus-circle" aria-hidden="true"></i>More topics</a></nav></aside>
   <div class="q-card q-ask-panel"><h2>Ask the community</h2><p>Raise a question about privacy, cybersecurity, or online safety. Avoid sharing personal or financial information.</p><a class="q-ask-prompt" href="{{ app_url('ask') }}" aria-label="Start writing a question"><span data-typing data-typing-mode="text" data-typing-delay="1350" data-typing-phrases='["What would you like to understand?"]'>What would you like to understand?</span></a><a class="q-image-prompt" href="{{ app_url('ask') }}"><i class="bi bi-image" aria-hidden="true"></i>Attach an image</a><a class="q-button q-ask-link" href="{{ app_url('ask') }}"><i class="bi bi-plus-lg" aria-hidden="true"></i><span class="q-ask-desktop">Ask a question</span><span class="q-ask-mobile">Ask</span></a></div>
   @if($landing && $needsAnswer->isNotEmpty())<div class="q-card q-topic-panel q-rail-unanswered"><h3>Quiet threads</h3><nav aria-label="Threads needing a recent answer">@foreach($needsAnswer as $open)<a href="{{ app_url($open->slug ?: 'q/'.$open->id) }}"><i class="bi bi-clock-history" aria-hidden="true"></i><span>{{ \Illuminate\Support\Str::limit($open->title, 44) }}</span></a>@endforeach</nav><a class="q-meta q-related-more" href="{{ app_url('?sort=unanswered') }}">No answer in 4 months</a></div>@endif
   <div class="q-card q-topic-panel"><h3>Trending topics</h3><nav aria-label="Trending topics">@foreach($trendTopics as $t)<a href="{{ app_url('topics/'.$t->slug) }}"><span class="q-topic-icon"><i class="{{ \App\Support\TopicIcons::for($t->icon ?? null, $t->slug) }}" aria-hidden="true"></i></span><span>{{ $t->name }}<small>{{ $t->question_count ?? '' }}{{ ($t->question_count ?? 0) ? ' questions' : 'Explore questions' }}</small></span><i class="bi bi-chevron-right" aria-hidden="true"></i></a>@endforeach</nav></div>
   <a class="q-card q-discovery-note" href="{{ app_url('topics') }}"><i class="bi bi-file-earmark-text" aria-hidden="true"></i><span><strong>How to contribute</strong><small>Use reliable sources, add context, and protect personal data.</small></span><i class="bi bi-chevron-right" aria-hidden="true"></i></a>
   @if($viewer)<div class="q-card q-left-corner"><h3>Your corner</h3><a href="{{ app_url('drafts') }}">Drafts</a> · <a href="{{ app_url('dashboard') }}">Dashboard</a></div>@endif
  </div>@endunless
  <section class="q-main" aria-label="Questions">
   @if($landing && $heroTicker->isNotEmpty())@php
    $tickerSize = max(4, (int) config('quesvi.ticker.size', 12));
    $tickerOffset = $heroTicker->count() > $tickerSize ? (intdiv(now()->timestamp, max(5, (int) config('quesvi.ticker.rotation_seconds', 40))) % ($heroTicker->count() - $tickerSize + 1)) : 0;
    $tickerItems = $heroTicker->slice($tickerOffset, $tickerSize)->values();
    $tickerSeconds = max(18, (int) round($tickerItems->count() * (float) config('quesvi.ticker.seconds_per_item', 3.4)));
   @endphp<div class="dq-ticker" style="--dq-ticker-duration: {{ $tickerSeconds }}s" title="Threads with movement in the {{ $tickerWindow }}" aria-label="Threads with movement in the {{ $tickerWindow }}"><span class="dq-ticker-label"><i class="bi bi-broadcast" aria-hidden="true"></i>live</span><span class="dq-ticker-viewport"><span class="dq-ticker-track">@foreach([0, 1] as $tickerPass)<span class="dq-ticker-set"@if($tickerPass) aria-hidden="true"@endif>@foreach($tickerItems as $t)<a href="{{ app_url(($t['slug'] !== '' ? $t['slug'] : 'q/'.$t['id']).'#latest') }}">{{ $t['title'] }}<span class="dq-ticker-topic">{{ $t['topic'] ?? 'thread' }}</span><time datetime="{{ $t['datetime'] }}">{{ $t['time'] }}</time></a>@endforeach</span>@endforeach</span></span></div>@endif
   @unless($topic)@include('quesvi._feed-heading')@endunless
   @if($notice)<p class="q-status">{{ $notice }}</p>@endif
   @if($member)<p class="q-meta">Member view · All published questions are public. <a href="{{ app_url('questions?filter=followed') }}">Questions you follow</a></p>@endif
   @if($topic)@include('quesvi._feed-heading')@endif
   @if($topic)<div class="q-hub-leading">@endif
   @if($hubGuide ?? null)<a class="q-card q-hub-guide" href="{{ app_url('guides/'.$hubGuide->slug) }}"><span><strong>{{ $hubGuide->title }}</strong><span class="q-meta">Guide · updated {{ \Illuminate\Support\Carbon::parse($hubGuide->updated_at ?? $hubGuide->title)->diffForHumans() }}</span></span><span class="q-button-secondary">Read the guide</span></a>@endif
   @if($topic)</div>@endif
   <div class="q-question-grid" data-feed-compact="{{ ($compactDevice ?? null) === true ? '1' : '0' }}" @if(($infinite ?? $landing) && $feedSeed)data-feed-infinite data-feed-seed="{{ $feedSeed }}" data-feed-page="{{ $questions->currentPage() }}" data-feed-offset="{{ $adOffset }}" data-feed-last-page="{{ $questions->lastPage() }}" data-feed-url="{{ $feedUrl ?? app_url() }}"@endif>@forelse($questions as $question)@include('quesvi._card')@php($insertion = $adInsertions[$loop->iteration] ?? [])@if($adPlacement && $insertion)<x-marketplace-ad :placement="$adPlacement" :device="count($insertion) > 1 ? 'both' : array_key_first($insertion)" :rotation="$adOffset + $loop->iteration" />@endif @empty<div class="q-card q-empty"><span class="q-empty-icon" aria-hidden="true"><i class="bi bi-chat-quote"></i></span><h2 data-typing data-typing-delay="420" data-typing-phrases='["{{ $emptyHeading }}"]'>{{ request('q') ? 'Nothing matches that search' : 'No discussions yet' }}</h2><p>{{ request('q') ? 'Try another search term or browse the topics.' : 'Start a public discussion with a clear question and reliable context.' }}</p>@if(request('q'))<div class="q-empty-chips">@foreach($railTopics->take(6) as $t)<a class="q-topic-chip" href="{{ app_url('topics/'.$t->slug) }}"><i class="{{ \App\Support\TopicIcons::for($t->icon ?? null, $t->slug) }}" aria-hidden="true"></i>{{ $t->name }}</a>@endforeach</div>@endif<div class="q-empty-actions"><a class="q-button" href="{{ app_url('ask') }}">Ask a question</a><a class="q-button q-button-secondary" href="{{ app_url('topics') }}">Explore topics</a></div></div>@endforelse</div>
   {{ $questions->links() }}
  </section>
 </div>
</div>
@endsection
