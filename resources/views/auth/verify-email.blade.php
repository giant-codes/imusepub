@extends('layouts.auth')
@section('title', 'Verify Email')
@section('content')
<section class="auth-panel"><h1>Verify your email</h1><p class="auth-subtitle">Please confirm {{ auth()->user()->email }} to access your dashboard.</p>
<form class="auth-form" method="post" action="{{ app_url('resend-verification') }}">@csrf<button class="auth-btn" type="submit">Resend Verification Email</button></form>
@if(app()->isLocal() && config('mail.default') === 'log' && session('local_verification_user_id') === auth()->id() && session('local_verification_url'))
<p class="auth-subtitle">Your verification link is ready for this local site.</p><a class="auth-btn auth-btn--ghost" href="{{ session('local_verification_url') }}">Verify My Email</a>
@endif
<form method="post" action="{{ app_url('logout') }}">@csrf<button class="auth-btn auth-btn--ghost" type="submit">Log Out</button></form></section>
@endsection
