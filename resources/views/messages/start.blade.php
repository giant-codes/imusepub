@extends('layouts.public')
@section('title', 'New message')
@section('content')
<div class="q-page">
    <section class="q-hero">
        <p class="q-eyebrow">INBOX</p>
        <h1>Start a conversation</h1>
        <p>Write to a member — the Dark Quora team answers on their behalf, and moderators can review threads for safety.</p>
        <form method="post" action="{{ app_url('messages/start') }}">
            @csrf
            <label for="message-user">Choose a member</label>
            <select id="message-user" name="user_id" required>
                @foreach($users as $user)
                    <option value="{{ $user->id }}" @selected((int) $user->id === (int) ($selectedUserId ?? 0))>{{ '@'.$user->username }}{{ $user->country_code ? ' · '.\App\Support\CountryCatalog::name($user->country_code) : '' }}</option>
                @endforeach
            </select>
            <button class="q-button">Continue</button>
        </form>
    </section>
</div>
@endsection
