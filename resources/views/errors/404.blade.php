@extends('layouts.auth')
@section('title', 'Page Not Found')
@section('content')
<section class="auth-panel"><h1>Page not found</h1><p data-typing data-typing-phrases='["Nothing lives at this address.","The thread may have moved.","Check the URL and try again."]'>This page is unavailable.</p><a class="auth-btn" href="{{ auth()->check() ? app_url('dashboard') : app_url('login') }}">Return to {{ auth()->check() ? 'Dashboard' : 'Login' }}</a></section>
@endsection
