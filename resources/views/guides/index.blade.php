@extends('layouts.public')
@section('title', 'Guides')
@section('content')
<div class="q-page q-static q-guides">
    <nav class="q-breadcrumb" aria-label="Breadcrumb"><ol><li><a href="{{ app_url('') }}">Home</a></li><li aria-current="page">Guides</li></ol></nav>
    <article class="q-card q-static-body">
        <p class="q-eyebrow">GUIDES</p>
        <h1>Guides</h1>
        <p class="q-static-lede">Long-form editorial pages with named authors, publication dates, and revision history. Review sources and dates carefully; archived material may be incomplete or outdated.</p>

        @forelse($guides as $guide)
            <section class="q-guide-item">
                <h2><a href="{{ app_url('guides/'.$guide->slug) }}">{{ $guide->title }}</a></h2>
                <p class="q-meta">
                    @if($guide->topic)<a href="{{ app_url('topics/'.$guide->topic->slug) }}" class="q-topic-chip">{{ $guide->topic->name }}</a> · @endif
                    Published {{ \Illuminate\Support\Carbon::parse($guide->published_at)->format('j F Y') }}
                </p>
            </section>
        @empty
            <div class="q-card q-empty"><h3>No guides published yet</h3><p>Guides are being written for the busiest topics first.</p></div>
        @endforelse

        <h2>How these differ from threads</h2>
        <p>A thread is a member conversation; a guide is an edited document with its own publication and revision dates. Neither format guarantees that claims are accurate, safe, or current. Consult the <a href="{{ app_url('editorial-policy') }}">editorial policy</a> for sourcing and archive details.</p>
    </article>
</div>
@endsection
