@extends('layouts.auth')
@section('title', 'Access Unavailable')
@section('content')
<section class="auth-panel"><h1>This action is unavailable</h1><p>You do not have permission to change this content.</p><a class="auth-btn" href="{{ app_url('dashboard') }}">Return to Dashboard</a></section>
@endsection
