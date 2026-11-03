@extends('layouts.app')
@section('title','Private preview')
@section('content')
<section class="q-composer"><h1>Private preview</h1><p class="q-muted">This preview is visible only to you. When published, your displayed name and content will be public.</p>
<article class="q-glass q-card">@if($draft->kind==='question')<h2 class="q-question-title">{{ trim((string)$payload['title'])!==''?$payload['title']:'Untitled question' }}</h2>@else<h2 class="q-question-title">{{ $question->title }}</h2><div class="q-answer-body">{!! app(\App\Services\MediaService::class)->sanitizeHtml($payload['content']) !!}</div>@endif<x-content-media :items="$items" /></article>
<div class="q-composer-actions"><a class="q-button q-button-secondary" href="{{ app_url('drafts/'.$draft->id) }}">Continue editing</a><form method="post" action="{{ app_url('drafts/'.$draft->id.'/publish') }}">@csrf<input type="hidden" name="operation_key" value="{{ (string)\Illuminate\Support\Str::uuid() }}"><input type="hidden" name="version" value="{{ $draft->version }}"><button class="q-button q-button-primary" type="submit">Publish {{ $draft->kind }} publicly</button></form></div></section>
@endsection
