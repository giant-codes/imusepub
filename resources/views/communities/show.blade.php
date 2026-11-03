@extends('layouts.app')
@section('title', $community->name)
@section('page-heading', $community->name)
@section('content')
<section class="dashboard-card"><h1>{{ $community->name }}</h1><p>{{ $community->description ?: 'No description yet.' }}</p><p>{{ $memberCount }} members · Created {{ \Illuminate\Support\Carbon::parse($community->created_at)->format('M j, Y') }}</p>
@if ($role === 'owner')<p>You own this community.</p>@else<form method="post" action="{{ app_url($role ? 'communities/leave' : 'communities/join') }}">@csrf<input type="hidden" name="community_id" value="{{ $community->id }}"><button class="auth-btn">{{ $role ? 'Leave Community' : 'Join Community' }}</button></form>@endif</section>
<section class="dashboard-card"><h2>Moderators</h2>@forelse($moderators as $moderator)<p>{{ ucfirst($moderator->role) }}: <a href="{{ user_url($moderator->username ?? null, (int) $moderator->user_id) }}"><x-user-identity :username="$moderator->username" :user-id="$moderator->user_id" /></a></p>@empty<p>No moderators assigned yet.</p>@endforelse</section>
<section class="dashboard-card"><h2>Discussions</h2><p>Share trade ideas and join discussions in Trading Ideas.</p><a class="auth-btn auth-btn--ghost" href="{{ app_url('dashboard?section=ideas') }}">Open Trading Ideas</a></section>
@endsection
