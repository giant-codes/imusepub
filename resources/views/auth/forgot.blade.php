@extends('layouts.auth')
@section('title', 'Forgot Password')
@section('content')
<section class="auth-panel"><h1>Forgot your password?</h1><p class="auth-subtitle">Enter your email to request a reset link.</p>
<form class="auth-form" method="post" action="{{ app_url('forgot') }}">@csrf<label for="forgot-email">Email</label><input id="forgot-email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" required><button class="auth-btn" type="submit">Send Reset Link</button></form>
<p><a href="{{ app_url('login') }}">Back to login</a></p></section>
@endsection
