@extends('layouts.public')
@section('title', $guide->title)
@section('content')
<div class="q-page q-guide">
    <nav class="q-breadcrumb" aria-label="Breadcrumb"><ol>
        <li><a href="{{ app_url('') }}">Home</a></li>
        <li><a href="{{ app_url('guides') }}">Guides</a></li>
        @if($topic)<li><a href="{{ app_url('topics/'.$topic->slug) }}">{{ $topic->name }}</a></li>@endif
        <li aria-current="page">{{ $guide->title }}</li>
    </ol></nav>

    <div class="q-guide-layout">
        <article class="q-card q-guide-body">
            <p class="q-eyebrow">GUIDE</p>
            <h1>{{ $guide->title }}</h1>
            <p class="q-guide-meta q-meta">
                @if($author)Written by <a href="{{ user_url($author->username, (int) $author->id) }}">{{ $author->username }}</a> · @endif
                Published {{ \Illuminate\Support\Carbon::parse($guide->published_at)->format('j F Y') }}
                @if($guide->updated_at && $guide->updated_at !== $guide->published_at) · Updated {{ \Illuminate\Support\Carbon::parse($guide->updated_at)->format('j F Y') }}@endif
            </p>
            <div class="rich-content q-guide-content">{!! $body !!}</div>
        </article>
        <x-marketplace-ad placement="guide_end" />

        <aside class="q-guide-aside">
            @if($topic)
                <section class="q-card q-detail-sidecard">
                    <h3>Topic</h3>
                    <p><a href="{{ app_url('topics/'.$topic->slug) }}" class="q-topic-chip">{{ $topic->name }}</a></p>
                    <p class="q-meta">Everything tagged {{ $topic->name }}, which is where the arguments about this guide happen.</p>
                </section>
            @endif
            @if($topThreads->isNotEmpty())
                <section class="q-card q-detail-sidecard">
                    <h3>Top threads in this topic</h3>
                    <ol class="q-related-list">
                        @foreach($topThreads as $thread)
                            <li><a href="{{ $thread->canonical }}">{{ $thread->title }}</a></li>
                        @endforeach
                    </ol>
                </section>
            @endif
        </aside>
    </div>
</div>
@endsection
