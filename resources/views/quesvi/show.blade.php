@extends('layouts.public')
@section('title',$question->title)
@section('content')
@php
    $answerAdService = app(\App\Services\MarketplaceAdService::class);
    $answerAdOffset = max(0, ((int) $answers->currentPage() - 1) * (int) $answers->perPage());
    $answerAdInsertions = !$archived
        ? $answerAdService->feedInsertions('question_answers', $answerAdOffset, $answers->count())
        : [];
@endphp
<div class="q-page q-detail-page"><nav class="q-detail-breadcrumb" aria-label="Breadcrumb"><a class="q-detail-back" href="{{ url()->previous() }}"><i class="bi bi-arrow-left" aria-hidden="true"></i> Back to feed</a><span class="q-detail-crumbs"><a href="{{ app_url('') }}">Home</a><i class="bi bi-chevron-right" aria-hidden="true"></i>@if($question->topics->isNotEmpty())<a href="{{ app_url('topics/'.$question->topics->first()->slug) }}">{{ $question->topics->first()->name }}</a><i class="bi bi-chevron-right" aria-hidden="true"></i>@endif<span>Question</span></span></nav><div class="q-feed-layout"><section class="q-main">
@if((int) $question->answer_count > 5)<div class="dq-progress" data-progress aria-hidden="true"></div>@endif

@if(!$archived)<div class="q-detail-ad-slot q-detail-ad-slot--mobile"><x-marketplace-ad placement="question_detail" device="mobile" /></div>@endif
@include('quesvi._card', ['detail' => true])
@if(!$archived)<div class="q-detail-ad-slot q-detail-ad-slot--desktop"><x-marketplace-ad placement="question_detail" device="desktop" /></div>@endif
@if($archived)<div class="q-card q-archived-note"><i class="bi bi-archive" aria-hidden="true"></i><span><strong>Archived question.</strong> This thread was hidden from the feed but kept at its URL, so the title, body and answers are preserved. It returns 410 Gone to crawlers.</span></div>@endif
@if(trim((string)$question->body)!==trim($question->title))<div class="q-card"><h2 class="q-eyebrow">Context from the asker</h2><p class="q-question-description" style="white-space:pre-wrap">{!! app(\App\Services\MediaService::class)->sanitizeHtml($question->body) !!}</p></div>@endif
@if(count($question->attachments)>1 || ($question->attachments && ($question->featured['type']??null)!=='image'))<div class="q-card"><x-content-media :media-json="$question->media_json" /></div>@endif
@if($viewer && (int)$viewer->id===(int)$question->user_id && !$question->edited_once)<a class="q-button-secondary" href="{{ app_url('question_edit?id='.$question->id) }}">Edit question once</a>@endif
<div class="q-section-heading" id="latest"><h2>{{ $question->answer_count }} {{ $question->answer_count==1?'answer':'answers' }}</h2><form method="get" data-instant-answer-sort><select id="answer-sort" name="answer_sort" aria-label="Sort answers"><option value="newest" @selected($sort==='newest')>Newest</option><option value="oldest" @selected($sort==='oldest')>Oldest</option><option value="liked" @selected($sort==='liked')>Most liked</option></select></form></div>
@forelse($answers as $answer)<article id="answer-{{ $answer->id }}" class="q-card q-answer-card"><a class="q-author" @if(!empty($answer->user_id))href="{{ user_url($answer->username ?? null, (int) $answer->user_id) }}"@elseif(!empty($answer->imported_author_id))href="{{ user_url($answer->username) }}"@endif aria-label="View {{ $answer->username }}'s profile"> @if($answer->answer_profile_image ?? null)<img class="q-avatar q-avatar-photo" src="{{ app_media_url($answer->answer_profile_image) }}" alt="" loading="lazy" width="36" height="36">@else<span class="q-avatar" aria-hidden="true">{{ user_avatar_initials($answer->username) }}</span>@endif<span class="q-author-text"><x-user-identity :username="$answer->username" :user-id="$answer->user_id" :country-code="$answer->answer_country_code ?? null" /><a class="q-answer-permalink" href="#answer-{{ $answer->id }}" data-answer-url="{{ app_url('answers/'.$answer->id) }}" aria-label="Permalink to {{ $answer->username }}'s answer"><time class="q-meta" datetime="{{ date(DATE_ATOM, strtotime($answer->published_at)) }}">{{ datetime_label($answer->published_at) }}{{ $answer->edited_once?' · Edited':'' }}</time></a></span></a>
<div class="rich-content" @if($answer->imported_author_status ?? null) style="white-space:pre-wrap" @endif>{!! app(\App\Services\MediaService::class)->sanitizeHtml($answer->body) !!}</div><x-content-media :media-json="$answer->media_json" />
<div class="q-actions">@if($viewer)<form method="post" action="{{ app_url('answers/'.$answer->id.'/like') }}">@csrf<input type="hidden" name="active" value="{{ in_array($answer->id,$liked)?0:1 }}"><button class="q-action q-like-action" aria-pressed="{{ in_array($answer->id,$liked)?'true':'false' }}" aria-label="{{ in_array($answer->id,$liked)?'Unlike answer':'Like answer' }} by {{ $answer->username }}"><i class="bi {{ in_array($answer->id,$liked)?'bi-heart-fill':'bi-heart' }}" aria-hidden="true"></i><span>{{ $answer->like_count }}</span></button></form>@else<a class="q-action q-like-action" href="{{ app_url('answer/'.$question->id) }}" aria-label="Sign in to like answer by {{ $answer->username }}"><i class="bi bi-heart" aria-hidden="true"></i><span>{{ $answer->like_count }}</span></a>@endif<a class="q-action q-comment-count" href="{{ app_url('answers/'.$answer->id.'/comments') }}" aria-label="{{ $answer->comment_count }} {{ $answer->comment_count==1?'comment':'comments' }}" aria-expanded="false" data-open-answer-discussion><i class="bi bi-chat-square" aria-hidden="true"></i><span>{{ $answer->comment_count }}</span><span class="sr-only">{{ $answer->comment_count==1?'comment':'comments' }}</span></a>@if($viewer && (int)$viewer->id===(int)$answer->user_id && !$answer->edited_once)<a class="q-action" href="{{ app_url('answer_edit?id='.$answer->id) }}">Edit once</a>@endif @if($viewer)<a class="q-action q-report-action" href="{{ app_url('reports?target_type=answer&target_id='.$answer->id) }}" aria-label="Report answer" aria-haspopup="dialog" data-report-modal><i class="bi bi-exclamation-circle" aria-hidden="true"></i><span>Report</span></a>@endif</div><section class="q-answer-discussion" data-answer-discussion data-discussion-content role="status" data-comments-url="{{ app_url('answers/'.$answer->id.'/comments?fragment=1') }}" hidden></section></article>@php($answerAdInsertion = $answerAdInsertions[$loop->iteration] ?? [])@if($answerAdInsertion)<x-marketplace-ad placement="question_answers" :device="count($answerAdInsertion) > 1 ? 'both' : array_key_first($answerAdInsertion)" :rotation="$answerAdOffset + $loop->iteration" />@endif @empty<div class="q-card q-empty"><h3>A fresh perspective belongs here</h3><p>Share a helpful answer from your own knowledge or experience.</p></div>@endforelse
@php($primaryTopic = $question->topics->first())
@if((int) $question->answer_count > 1 && ($related ?? collect())->isNotEmpty())<div class="q-detail-read-next-group">@if(!$archived)<x-marketplace-ad placement="question_detail_sidebar" device="both" :rotation="1" />@endif<div class="q-card q-read-next"><h2>Read next</h2><ul class="q-related-list">@foreach($related->take(3) as $rel)<li><a href="{{ $rel->canonical ?? app_url('q/'.$rel->id) }}">{{ $rel->title }}</a><span class="q-meta">{{ number_format((int) $rel->answer_count) }} {{ (int) $rel->answer_count === 1 ? 'answer' : 'answers' }}</span></li>@endforeach</ul>@if($primaryTopic)<a class="q-meta q-related-more" href="{{ app_url('topics/'.$primaryTopic->slug) }}">More in {{ $primaryTopic->name }}</a>@endif</div></div>@endif
{{ $answers->links() }}
<div class="q-card q-answer-invite" id="answer-form"><h2>Add what you know</h2>@if($viewer && (int)$viewer->id===(int)$question->user_id)<p>You cannot answer your own question.</p>@else<p>Answer in full. Use replies to argue with an existing answer.</p><a class="q-button" href="{{ app_url('answer/'.$question->id) }}">Write your answer</a>@endif</div>
  </section><aside class="q-aside q-detail-aside">
    @if($question->topics->isNotEmpty())
        <div class="q-detail-side-ad-group q-detail-side-ad-group--topics">
            @if(!$archived)<x-marketplace-ad placement="question_detail_sidebar" device="both" :rotation="$question->id + 2" />@endif
            <section class="q-card q-detail-sidecard q-detail-topics"><h3>Related topics</h3><div class="q-topics">@foreach($question->topics as $topic)<a href="{{ app_url('topics/'.$topic->slug) }}" class="q-topic-chip">{{ $topic->name }}</a>@endforeach</div></section>
        </div>
    @endif
    @if($topicGuide ?? null)
        <div class="q-detail-side-ad-group q-detail-side-ad-group--guide">
            @if(!$archived)<x-marketplace-ad placement="question_detail_sidebar" device="both" :rotation="$question->id + 3" />@endif
            <section class="q-card q-detail-sidecard q-detail-guide"><h3>Guide</h3><a class="q-thread-guide-link" href="{{ app_url('guides/'.$topicGuide->slug) }}">{{ $topicGuide->title }}</a><p class="q-meta">A written overview of this topic, revised in place.</p></section>
        </div>
    @endif
    @if(($related ?? collect())->isNotEmpty())
        <div class="q-detail-side-ad-group q-detail-side-ad-group--related">
            @if(!$archived)<x-marketplace-ad placement="question_detail_sidebar" device="both" :rotation="$question->id + 4" />@endif
            <details class="q-card q-detail-sidecard q-related" open data-mobile-collapsed><summary><span>Related threads</span><i class="bi bi-chevron-down" aria-hidden="true"></i></summary><ul class="q-related-list">@foreach($related as $rel)<li><a href="{{ $rel->canonical ?? app_url('q/'.$rel->id) }}">{{ $rel->title }}</a><span class="q-meta">{{ number_format((int) $rel->answer_count) }} {{ (int) $rel->answer_count === 1 ? 'answer' : 'answers' }}</span></li>@endforeach</ul>@if($question->topics->isNotEmpty())<a class="q-meta q-related-more" href="{{ app_url('topics/'.$question->topics->first()->slug) }}">More in {{ $question->topics->first()->name }}</a>@endif</details>
            @if(!$archived)<x-marketplace-ad placement="question_detail_sidebar" device="both" :rotation="$question->id + 5" />@endif
        </div>
    @endif
    <div class="q-detail-side-ad-group q-detail-side-ad-group--guidance">
        @if(!$archived)<x-marketplace-ad placement="question_detail_sidebar" device="both" :rotation="$question->id + 6" />@endif
        <div class="q-card q-detail-sidecard q-detail-guidance"><h3>Keep the conversation useful</h3><p>Be kind, explain your reasoning, and share what you know.</p><p class="q-meta">Questions and answers are public and visible to everyone.</p></div>
        @if(!$archived)<x-marketplace-ad placement="question_detail_sidebar" device="both" :rotation="$question->id + 7" />@endif
    </div>
</aside></div>@if($viewer && !((int)$viewer->id===(int)$question->user_id))<a class="q-detail-mobile-compose" href="{{ app_url('answer/'.$question->id) }}"><i class="bi bi-person-circle" aria-hidden="true"></i><span>Write an answer...</span><b>Post</b></a>@endif</div>
@endsection
@push('scripts')<script src="{{ app_url('assets/js/discussion.js?v='.filemtime(public_path('assets/js/discussion.js'))) }}" defer></script>@endpush
