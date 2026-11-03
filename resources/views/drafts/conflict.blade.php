@extends('layouts.app')
@section('title','Draft conflict')
@section('content')
<section class="q-composer"><h1>Keep both versions safe</h1><p role="alert">{{ $message }}</p><p>Your submitted text is preserved below. Compare it with the saved version before making another change.</p>@if(array_key_exists('title',$submitted))<label for="conflict-title">Your submitted question</label><textarea id="conflict-title" rows="3" readonly>{{ $submitted['title'] }}</textarea>@endif @if(array_key_exists('content',$submitted))<label for="conflict-answer">Your submitted answer</label><textarea id="conflict-answer" rows="8" readonly>{{ $submitted['content'] }}</textarea>@endif<a class="q-button q-button-primary" href="{{ $draftUrl }}" target="_blank" rel="noopener">Open saved draft in a new tab</a></section>
@endsection
