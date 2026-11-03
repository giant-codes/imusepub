@extends('layouts.app')
@section('title', 'Create Community')
@section('page-heading', 'Create Community')
@section('content')
<section class="dashboard-card"><h1>Create Community</h1><form class="auth-form" method="post" action="{{ app_url('communities/create') }}">@csrf<label for="name">Community name</label><input id="name" name="name" value="{{ old('name') }}" maxlength="120" required><label for="description">Description</label><textarea id="description" name="description" maxlength="10000">{{ old('description') }}</textarea><button class="auth-btn">Create Community</button></form></section>
@endsection
